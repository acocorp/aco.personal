<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Actions\Sessions\Record;
use App\Actions\Training\Finish;
use App\Actions\Training\Start;
use App\Data\Sequence;
use App\Enums\Feeling;
use App\Enums\SessionStatus;
use App\Enums\Weekday;
use App\Models\Client;
use App\Models\SessionSet;
use App\Models\Training;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    fakeAcoApi();
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
    $this->client = Client::factory()->assignedTo($this->trainer)->create(['name' => 'João Silva']);
    $this->phase = app(Create::class)->handle($this->client, ['name' => 'Hipertrofia', 'startsOn' => '2026-09-22', 'validity' => 'days', 'days' => 56]);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function gymItem(Workout $workout, string $ref, string $name, array $attributes = []): WorkoutItem
{
    return $workout->items()->create([
        'exercise_key' => 'api:'.$ref,
        'snapshot' => ['source' => 'api', 'ref' => $ref, 'name' => $name],
        'sets' => 3,
        'reps' => '10',
        'position' => $workout->items()->count(),
        ...$attributes,
    ]);
}

function gymWorkout(string $name = 'Costas e bíceps', array $weekdays = [Weekday::Monday]): Workout
{
    $workout = app(AddWorkout::class)->handle(test()->phase, $name, $weekdays);
    gymItem($workout, 'lat-pulldown', 'Puxada frontal', ['sets' => 2, 'reps' => '10-12', 'load' => '45 kg', 'rest_seconds' => 60]);
    gymItem($workout, 'seated-row', 'Remada baixa', ['sets' => 2, 'reps' => '12', 'load' => '35', 'linked' => true, 'rest_seconds' => 30]);
    gymItem($workout, 'barbell-curl', 'Rosca direta', ['sets' => 2, 'reps' => '12', 'rest_seconds' => 90]);
    gymItem($workout, 'plank', 'Prancha', ['sets' => 2, 'reps' => null, 'measure' => 'time', 'seconds' => 45, 'rest_seconds' => 30]);

    return $workout;
}

function gymSignIn(Client $client): void
{
    Auth::logout();
    Auth::guard('client')->login($client);
}

function gymLog(Training $training): Sequence
{
    $training->refresh();

    return Sequence::of($training->workout->items()->get(), $training->log, $training->current);
}

describe('the sequence', function () {
    it('goes through the exercises in order, resting after each set', function () {
        $workout = gymWorkout();
        $training = app(Start::class)->handle($this->client, $workout);
        $sequence = gymLog($training);

        expect($sequence->next()->exercise()->name)->toBe('Puxada frontal')
            ->and($sequence->rest())->toBe(60)
            ->and($sequence->counts())->toBe([0, 8]);
    });

    it('alternates a superset and rests only after the last exercise of the round', function () {
        $workout = gymWorkout();
        $items = $workout->items()->get();
        $training = app(Start::class)->handle($this->client, $workout);
        $log = $training->log;
        $log[$items[0]->id]['sets'][0]['done'] = true;
        $log[$items[0]->id]['sets'][1]['done'] = true;

        $sequence = Sequence::of($items, $log);
        expect($sequence->next()->exercise()->name)->toBe('Remada baixa')
            ->and($sequence->rest())->toBeNull();

        $sequence = Sequence::of($items, $sequence->tick());
        expect($sequence->next()->exercise()->name)->toBe('Rosca direta')
            ->and($sequence->rest())->toBe(90);

        $sequence = Sequence::of($items, $sequence->tick());
        expect($sequence->next()->exercise()->name)->toBe('Remada baixa');
    });

    it('does not rest after the last set of the workout, and skipping wraps around', function () {
        $workout = gymWorkout();
        $items = $workout->items()->get();
        $log = app(Start::class)->fill($this->client, $workout);

        foreach ($items->take(3) as $item) {
            $log[$item->id]['sets'] = array_map(fn (array $set) => [...$set, 'done' => true], $log[$item->id]['sets']);
        }
        $log[$items[3]->id]['sets'][0]['done'] = true;

        expect(Sequence::of($items, $log)->rest())->toBeNull()
            ->and(Sequence::of($items, $log, $items[3]->id)->following())->toBeNull();

        $fresh = app(Start::class)->fill($this->client, $workout);
        expect(Sequence::of($items, $fresh, $items[3]->id)->following()->items[0]->exercise()->name)->toBe('Puxada frontal');
    });

    it('fills the sets with the prescription, and the load from the last time', function () {
        $workout = gymWorkout();
        $items = $workout->items()->get();
        app(Record::class)->handle($this->trainer, $this->client, $workout, [
            'performedOn' => '2026-09-21',
            'status' => 'done',
            'items' => [['workoutItemId' => $items[0]->id, 'exerciseKey' => 'api:lat-pulldown', 'exerciseName' => 'Puxada frontal', 'done' => true, 'sets' => 2, 'reps' => '10', 'loadKg' => 47.5]],
        ]);

        $log = app(Start::class)->fill($this->client, $workout);

        expect($log[$items[0]->id]['sets'])->toHaveCount(2)
            ->and($log[$items[0]->id]['sets'][0])->toBe(['kg' => '47.5', 'reps' => '10', 'done' => false])
            ->and($log[$items[0]->id]['kg'])->toBe('47.5')
            ->and($log[$items[1]->id]['sets'][0]['kg'])->toBe('35')
            ->and($log[$items[2]->id]['sets'][0]['kg'])->toBeNull()
            ->and($log[$items[3]->id]['sets'][0]['reps'])->toBe('45');
    });
});

describe('starting', function () {
    it('starts today\'s workout from the home and keeps it until it ends', function () {
        $workout = gymWorkout();
        gymSignIn($this->client);

        Livewire::test('pages::client.home')
            ->assertSeeHtml('data-test="client-start"')
            ->assertSee('Start workout A')
            ->call('start', $workout->id)
            ->assertRedirect(route('client.training'));

        $training = Training::sole();
        expect($training->client_id)->toBe($this->client->id)
            ->and($training->workout_id)->toBe($workout->id);

        Livewire::test('pages::client.home')
            ->assertSee('Continue workout A')
            ->assertSee('In progress');

        $log = $training->log;
        $log[array_key_first($log)]['sets'][0]['done'] = true;
        $training->update(['log' => $log]);

        Livewire::test('pages::client.workout', ['label' => 'A'])->call('start', $workout->id);
        expect($training->fresh()->log)->toBe($log);
    });

    it('starts another workout of the phase from its page, throwing the one in progress away', function () {
        $first = gymWorkout();
        $second = gymWorkout('Pernas', [Weekday::Tuesday]);
        app(Start::class)->handle($this->client, $first);
        gymSignIn($this->client);

        Livewire::test('pages::client.workout', ['label' => 'B'])
            ->assertSeeHtml('wire:aco-confirm')
            ->call('start', $second->id)
            ->assertRedirect(route('client.training'));

        expect(Training::sole()->workout_id)->toBe($second->id);
    });

    it('starts only workouts of the client\'s current phase', function () {
        $other = Client::factory()->assignedTo($this->trainer)->create();
        $phase = app(Create::class)->handle($other, ['name' => 'Outra', 'startsOn' => '2026-09-22', 'validity' => 'days', 'days' => 30]);
        $foreign = app(AddWorkout::class)->handle($phase, 'Da outra');
        gymWorkout();
        gymSignIn($this->client);

        Livewire::test('pages::client.home')->call('start', $foreign->id)->assertNotFound();
        expect(Training::count())->toBe(0);
    });

    it('sends the client home when there is no workout in progress', function () {
        gymSignIn($this->client);

        $this->get(route('client.training'))->assertRedirect(route('client.home'));
    });
});

describe('training', function () {
    beforeEach(function () {
        $this->workout = gymWorkout();
        $this->items = $this->workout->items()->get();
        $this->training = app(Start::class)->handle($this->client, $this->workout);
        gymSignIn($this->client);
    });

    it('opens on the first exercise, with the last time and the rest it will start', function () {
        Livewire::test('pages::client.training')
            ->assertSeeHtml('data-test="training-current"')
            ->assertSee('Puxada frontal')
            ->assertSee('Set 1 done')
            ->assertSeeHtml('seconds: 60')
            ->assertSee('Remada baixa + Rosca direta');
    });

    it('marks sets with the typed load, moves on when the exercise ends, and takes a set back', function () {
        $page = Livewire::test('pages::client.training')
            ->set("log.{$this->items[0]->id}.sets.0.kg", '50')
            ->call('done');

        expect(gymLog($this->training)->sets($this->items[0])[0])->toEqual(['kg' => '50', 'reps' => '10', 'done' => true]);

        $log = app(Start::class)->fill($this->client, $this->workout);
        $curl = $this->items[2]->id;
        $log[$curl]['sets'][0]['kg'] = '12';
        $log[$this->items[0]->id]['sets'] = array_map(fn (array $set) => [...$set, 'done' => true], $log[$this->items[0]->id]['sets']);
        $log[$this->items[1]->id]['sets'][0]['done'] = true;
        expect(Sequence::of($this->items, $log)->tick()[$curl]['sets'][1]['kg'])->toBe('12');

        $pulldown = $this->items[0]->id;
        $log = app(Start::class)->fill($this->client, $this->workout);
        $log[$pulldown]['sets'][0]['kg'] = '50';
        $log[$pulldown]['sets'][1]['kg'] = '55';
        expect(Sequence::of($this->items, $log)->tick()[$pulldown]['sets'][1]['kg'])->toBe('55');

        $page->call('done')->assertSee('A1 done');

        $sequence = gymLog($this->training);
        expect($sequence->next()->exercise()->name)->toBe('Remada baixa');

        $page->call('undo', $this->items[0]->id, 1)->assertSee('Set 2 done');
        expect(gymLog($this->training)->done($this->items[0]))->toBe(1);
    });

    it('refuses a load that is not a number of kilograms', function () {
        Livewire::test('pages::client.training')
            ->set("log.{$this->items[0]->id}.sets.0.kg", 'pesado')
            ->call('done')
            ->assertHasErrors("log.{$this->items[0]->id}.sets.0.kg");

        expect(gymLog($this->training)->done($this->items[0]))->toBe(0);
    });

    it('keeps how each exercise felt, with a note for the trainer', function () {
        Livewire::test('pages::client.training')
            ->set("log.{$this->items[0]->id}.feeling", 'heavy')
            ->set("log.{$this->items[0]->id}.note", 'Ombro pegou')
            ->call('feel')
            ->assertHasNoErrors()
            ->assertSee('Heavy');

        expect($this->training->fresh()->log[$this->items[0]->id])->toMatchArray(['feeling' => 'heavy', 'note' => 'Ombro pegou']);
    });

    it('skips an exercise and opens any other one', function () {
        Livewire::test('pages::client.training')
            ->call('skip')
            ->assertSee('A1 done')
            ->call('open', $this->items[3]->id)
            ->assertSee('Start 45s');

        expect($this->training->fresh()->current)->toBe($this->items[3]->id);
    });

    it('starts over, clearing every set', function () {
        $page = Livewire::test('pages::client.training')->call('done')->call('done');
        Carbon::setTestNow('2026-09-28 10:20');

        $page->call('restart')->assertSet('focus', null);

        $training = $this->training->fresh();
        expect(gymLog($training)->counts())->toBe([0, 8])
            ->and($training->started_at->format('H:i'))->toBe('10:20');
    });

    it('cancels without logging anything', function () {
        Livewire::test('pages::client.training')
            ->call('done')
            ->call('cancel')
            ->assertRedirect(route('client.home'));

        expect(Training::count())->toBe(0)
            ->and(WorkoutSession::count())->toBe(0);
    });

    it('logs the workout with every set, how it felt and how long it took', function () {
        $page = Livewire::test('pages::client.training')
            ->set("log.{$this->items[0]->id}.sets.0.kg", '50')
            ->call('done')
            ->set("log.{$this->items[0]->id}.sets.1.kg", '52,5')
            ->set("log.{$this->items[0]->id}.sets.1.reps", '9')
            ->set("log.{$this->items[0]->id}.feeling", 'pain')
            ->set("log.{$this->items[0]->id}.note", 'Ombro pegou')
            ->call('done');

        Carbon::setTestNow('2026-09-28 10:42');

        $page->call('review')
            ->assertSet('finishing', true)
            ->assertSee('What you did')
            ->assertSee('partial workout')
            ->set('difficulty', 4)
            ->set('feedback', 'Bom treino')
            ->call('save')
            ->assertRedirect(route('client.home'));

        $session = WorkoutSession::sole();
        expect($session->by_client)->toBeTrue()
            ->and($session->logged_by)->toBeNull()
            ->and($session->workout_id)->toBe($this->workout->id)
            ->and($session->status)->toBe(SessionStatus::Partial)
            ->and($session->duration)->toBe(42 * 60)
            ->and($session->difficulty->value)->toBe(4)
            ->and($session->feedback)->toBe('Bom treino')
            ->and(Training::count())->toBe(0);

        $pulldown = $session->items()->where('workout_item_id', $this->items[0]->id)->sole();
        expect($pulldown->done)->toBeTrue()
            ->and($pulldown->sets_done)->toBe(2)
            ->and($pulldown->reps_done)->toBe('10-9')
            ->and((float) $pulldown->load_kg)->toBe(52.5)
            ->and($pulldown->feeling)->toBe(Feeling::Pain)
            ->and($pulldown->note)->toBe('Ombro pegou')
            ->and($pulldown->sets->map->summary()->all())->toBe(['50 kg × 10', '52.5 kg × 9']);

        expect($session->items()->where('workout_item_id', $this->items[1]->id)->sole()->done)->toBeFalse()
            ->and(SessionSet::count())->toBe(2);
    });

    it('logs timed sets in seconds', function () {
        $page = Livewire::test('pages::client.training')->call('open', $this->items[3]->id)->call('done')->call('done');
        $page->call('review')->call('save');

        $plank = WorkoutSession::sole()->items()->where('workout_item_id', $this->items[3]->id)->sole();
        expect($plank->reps_done)->toBe('45s')
            ->and($plank->sets->pluck('seconds')->all())->toBe([45, 45])
            ->and($plank->sets->pluck('reps')->all())->toBe([null, null]);
    });

    it('shows the trainer what the client logged on the app', function () {
        Livewire::test('pages::client.training')
            ->set("log.{$this->items[0]->id}.feeling", 'heavy')
            ->set("log.{$this->items[0]->id}.note", 'Ombro pegou')
            ->call('done')
            ->call('review')
            ->call('save');

        Auth::guard('client')->logout();
        $this->actingAs($this->trainer);

        Livewire::test('pages::clients.session-drawer', ['client' => $this->client])
            ->call('open', WorkoutSession::sole()->ulid)
            ->assertSee('João Silva, on the app')
            ->assertSee('Heavy')
            ->assertSee('Ombro pegou')
            ->assertSee('45 kg × 10');
    });
});

describe('the workout page', function () {
    it('shows what was logged today, set by set, instead of starting it again', function () {
        $workout = gymWorkout();
        $items = $workout->items()->get();
        app(Start::class)->handle($this->client, $workout);
        gymSignIn($this->client);

        Livewire::test('pages::client.training')
            ->set("log.{$items[0]->id}.sets.0.kg", '50')
            ->call('done')
            ->set("log.{$items[0]->id}.sets.1.reps", '8')
            ->set("log.{$items[0]->id}.feeling", 'heavy')
            ->set("log.{$items[0]->id}.note", 'Ombro pegou')
            ->call('done')
            ->call('review')
            ->set('difficulty', 4)
            ->set('feedback', 'Puxado hoje')
            ->call('save');

        Livewire::test('pages::client.workout', ['label' => 'A'])
            ->assertSeeHtml('data-test="workout-recap"')
            ->assertSee('50 kg × 10 · 50 kg × 8')
            ->assertSeeHtml('data-test="superset"')
            ->assertSeeInOrder(['Puxada frontal', 'A1', 'Remada baixa', 'A2', 'Rosca direta', 'Prancha'])
            ->assertSee('Heavy')
            ->assertSee('Ombro pegou')
            ->assertSee('Puxado hoje')
            ->assertSee('partial workout')
            ->assertSee('Not done')
            ->assertDontSeeHtml('data-test="client-start"')
            ->assertDontSeeHtml('data-test="exercise-list"');

        Carbon::setTestNow('2026-09-29 10:00');

        Livewire::test('pages::client.workout', ['label' => 'A'])
            ->assertDontSeeHtml('data-test="workout-recap"')
            ->assertSeeHtml('data-test="client-start"');
    });
});

describe('the home', function () {
    it('stops offering today\'s workout once it is logged, and still opens it from its page', function () {
        $workout = gymWorkout();
        $training = app(Start::class)->handle($this->client, $workout);
        $training->update(['log' => gymLog($training)->tick()]);
        app(Finish::class)->handle($training->fresh());
        gymSignIn($this->client);

        Livewire::test('pages::client.home')
            ->assertSee('Done today')
            ->assertSeeHtml('data-test="client-today-done"')
            ->assertDontSeeHtml('data-test="client-start"')
            ->assertDontSeeHtml('data-test="client-continue"');

        Livewire::test('pages::client.workout', ['label' => 'A'])
            ->assertSeeHtml('data-test="workout-recap"')
            ->assertDontSeeHtml('data-test="client-start"');
    });

    it('counts the week against the plan and the weeks in a row', function () {
        $workout = gymWorkout('Costas', [Weekday::Monday, Weekday::Thursday]);
        foreach (['2026-09-14', '2026-09-21', '2026-09-28'] as $day) {
            $this->client->sessions()->create(['workout_id' => $workout->id, 'workout_label' => 'Costas', 'performed_on' => $day, 'status' => 'done']);
        }
        gymSignIn($this->client);

        Livewire::test('pages::client.home')
            ->assertSee('1/2')
            ->assertSee('3 weeks in a row');
    });
});
