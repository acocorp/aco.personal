<?php

use App\Actions\Appointments\Schedule;
use App\Actions\Clients\AddNote;
use App\Actions\Clients\RecordHealthConsent;
use App\Actions\ProfileTemplates\Apply;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Actions\Sessions\Record;
use App\Data\AttentionItem;
use App\Data\RecentItem;
use App\Enums\AppointmentStatus;
use App\Enums\AttentionLevel;
use App\Enums\ClientStatus;
use App\Enums\RestrictionSeverity;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Client;
use App\Models\ProfileTemplate;
use App\Models\Program;
use App\Models\User;
use App\Models\Workout;
use App\Services\ClientContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    $this->actingAs($this->owner = User::factory()->create());
    $this->client = Client::factory()->assignedTo($this->owner)->create(['name' => 'Maria', 'created_at' => now()->subDays(60)]);
});

afterEach(fn () => Carbon::setTestNow());

function followUpPhase(Client $client, string $startsOn = '2026-09-22', int $days = 30, string $name = 'Hipertrofia'): Program
{
    return app(Create::class)->handle($client, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

function followUpWorkout(Program $program, string $name, array $weekdays = [], bool $empty = false): Workout
{
    $workout = app(AddWorkout::class)->handle($program, $name, $weekdays);

    if (! $empty) {
        $workout->items()->create(['exercise_key' => 'api:squat', 'snapshot' => ['key' => 'api:squat', 'name' => 'Agachamento'], 'sets' => 3, 'reps' => '10']);
    }

    return $workout;
}

function followUpContext(Client $client, User $viewer): ClientContext
{
    return ClientContext::for($client->fresh(), $viewer);
}

/**
 * @return list<string>
 */
function followUpKinds(Client $client, User $viewer): array
{
    return followUpContext($client, $viewer)->attention()->map(fn (AttentionItem $item) => $item->kind)->all();
}

describe('header and tabs', function () {
    it('shows who the client is, without an "active" badge', function () {
        $this->client->update(['phone' => '(11) 99999-8888']);
        app(Apply::class)->handle($this->client, ProfileTemplate::where('name', 'Iniciante')->firstOrFail());

        $this->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
            ->assertOk()
            ->assertSee('Iniciante')
            ->assertSee('WhatsApp')
            ->assertDontSee('With '.$this->owner->name)
            ->assertDontSeeHtml('data-test="client-status"')
            ->assertSeeInOrder(['data-test="tab-acompanhamento"', 'data-test="tab-fases"', 'data-test="tab-historico"', 'data-test="tab-evolucao"', 'data-test="tab-dados"'], false);
    });

    it('marks an inactive client and names the personal in a team with others', function () {
        $member = User::factory()->create();
        $this->owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
        $this->client->update(['status' => ClientStatus::Inactive]);

        $this->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
            ->assertOk()
            ->assertSeeHtml('data-test="client-status"')
            ->assertSee('With '.$this->owner->name);
    });

    it('logs today\'s session from the header', function () {
        $today = app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-28 18:00'), 60)->first();

        $this->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
            ->assertOk()
            ->assertSee('agenda='.$today->ulid, false);
    });

    it('counts only the actions on the tab', function () {
        followUpPhase($this->client, '2026-08-01', 30);
        app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-21 07:00'), 60, weeks: 2);

        expect(followUpContext($this->client, $this->owner)->actionCount())->toBe(3);

        $this->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
            ->assertSeeHtml('data-test="tab-acompanhamento-count"');
    });
});

describe('what needs you', function () {
    it('does not exist when nothing needs the personal', function () {
        $phase = followUpPhase($this->client);
        followUpWorkout($phase, 'Superiores', [Weekday::Monday]);
        app(Record::class)->handle($this->owner, $this->client, null, ['performedOn' => '2026-09-27', 'status' => 'done', 'items' => []]);

        expect(followUpKinds($this->client, $this->owner))->toBe([]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertDontSeeHtml('data-test="needs-you"')
            ->assertDontSee('What needs you');
    });

    it('lists actions first, in order, then attention', function () {
        app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-21 07:00'), 60);
        followUpPhase($this->client, '2026-08-01', 30);
        $current = followUpPhase($this->client, '2026-10-01', 30, 'Força');
        followUpWorkout($current, 'Pernas', empty: true);

        expect(followUpKinds($this->client, $this->owner))->toBe([
            AttentionItem::ATTENDANCE,
            AttentionItem::WORKOUT_EMPTY_UPCOMING,
        ]);
    });

    it('asks to renew an expired phase and renews it in place', function () {
        $phase = followUpPhase($this->client, '2026-08-01', 30);
        followUpWorkout($phase, 'Superiores');

        expect(followUpKinds($this->client, $this->owner))->toBe([AttentionItem::PHASE_EXPIRED]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('Phase Hipertrofia ended 29 days ago')
            ->call('renew', $phase->ulid)
            ->assertDispatched('aco-tab-count', tab: 'acompanhamento', count: 0)
            ->assertDontSee('ended 29 days ago');

        expect($this->client->programs()->count())->toBe(2);
    });

    it('shows a phase ending soon as attention, not counted', function () {
        followUpWorkout(followUpPhase($this->client, '2026-09-01', 30), 'Superiores');

        $context = followUpContext($this->client, $this->owner);

        expect($context->attention()->first()->kind)->toBe(AttentionItem::PHASE_EXPIRING)
            ->and($context->attention()->first()->level)->toBe(AttentionLevel::Attention)
            ->and($context->actionCount())->toBe(0);
    });

    it('flags empty workouts of a running phase as actions and of a future one as attention', function () {
        followUpWorkout(followUpPhase($this->client), 'Pernas', empty: true);

        expect(followUpKinds($this->client, $this->owner))->toBe([AttentionItem::WORKOUT_EMPTY]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('Pernas has no exercises yet')
            ->assertSee('Complete workout');
    });

    it('asks for a phase for older clients and gives first steps to new ones', function () {
        expect(followUpKinds($this->client, $this->owner))->toBe([AttentionItem::WITHOUT_PHASE]);

        $new = Client::factory()->assignedTo($this->owner)->create(['consent_at' => null]);

        expect(followUpKinds($new, $this->owner))->toBe([AttentionItem::FIRST_STEPS]);

        Livewire::test('pages::clients.follow-up', ['client' => $new])
            ->assertSee('First steps')
            ->assertSeeHtml('data-test="first-step-phase"')
            ->assertSeeHtml('data-test="first-step-session"')
            ->assertDontSeeHtml('data-test="first-step-health"')
            ->assertDontSee('No training phase');
    });

    it('does not turn a missing consent into an alert outside the first steps', function () {
        $phase = followUpPhase($this->client);
        followUpWorkout($phase, 'Superiores');
        $this->client->update(['consent_at' => null]);

        expect(followUpKinds($this->client, $this->owner))->toBe([]);

        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->assertSeeHtml('data-test="memory-consent"');
    });

    it('points out a long absence', function () {
        followUpWorkout(followUpPhase($this->client), 'Superiores');
        app(Record::class)->handle($this->owner, $this->client, null, ['performedOn' => '2026-09-12', 'status' => 'done', 'items' => []]);

        expect(followUpKinds($this->client, $this->owner))->toBe([AttentionItem::ABSENT]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])->assertSee('16 days without training');
    });

    it('keeps only the attendance to record for an inactive client', function () {
        app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-21 07:00'), 60);
        $this->client->update(['status' => ClientStatus::Inactive]);

        expect(followUpKinds($this->client, $this->owner))->toBe([AttentionItem::ATTENDANCE]);
    });

    it('marks attendance in place, with an undo', function () {
        followUpWorkout(followUpPhase($this->client), 'Superiores');
        $appointment = app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-27 07:00'), 60)->first();

        $component = Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('Session yesterday without attendance')
            ->call('markAttendance', $appointment->ulid, 'done')
            ->assertSee('Attendance marked')
            ->assertSeeHtml('data-test="attendance-undo"')
            ->assertDispatched('aco-attention-resolved');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done);

        $component->call('undo', $appointment->ulid)->assertSee('Session yesterday without attendance');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);

        $component->call('markAttendance', $appointment->ulid, 'missed')->call('dismiss', $appointment->ulid)
            ->assertDontSee('Absence marked')
            ->assertDontSeeHtml('data-test="needs-you"');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Missed);
    });

    it('groups several sessions without attendance, each with its own actions', function () {
        followUpWorkout(followUpPhase($this->client), 'Superiores');
        app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-07 07:00'), 60, weeks: 3);

        expect(followUpContext($this->client, $this->owner)->actionCount())->toBe(3);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('3 sessions without attendance')
            ->assertSeeHtml('data-test="attendance-sessions"');
    });

    it('refuses to mark a session of another client', function () {
        $other = Client::factory()->assignedTo($this->owner)->create();
        $appointment = app(Schedule::class)->handle($other, Carbon::parse('2026-09-27 07:00'), 60)->first();

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->call('markAttendance', $appointment->ulid, 'done')
            ->assertNotFound();
    });
});

describe('now', function () {
    it('suggests the next workout with when it was last done', function () {
        $phase = followUpPhase($this->client);
        $monday = followUpWorkout($phase, 'Costas + Bíceps', [Weekday::Monday]);
        followUpWorkout($phase, 'Pernas', [Weekday::Wednesday]);
        app(Record::class)->handle($this->owner, $this->client, $monday, ['performedOn' => '2026-09-22', 'status' => 'done', 'difficulty' => 4, 'items' => []]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('Costas + Bíceps')
            ->assertSee('planned for today')
            ->assertSee('Last done: tuesday')
            ->assertSee('effort 4/5')
            ->assertSee('treino='.$monday->id, false)
            ->assertSee('Hipertrofia')
            ->assertSee('day 7 of 30');
    });

    it('ties the next workout to today\'s session', function () {
        $phase = followUpPhase($this->client);
        followUpWorkout($phase, 'Pernas', [Weekday::Wednesday]);
        $today = app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-28 18:00'), 60)->first();

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('today, 18:00 (session)')
            ->assertSee('Not done yet')
            ->assertSee('agenda='.$today->ulid, false)
            ->assertSee('No other session scheduled.');
    });

    it('says when there is no phase, without suggesting a free workout', function () {
        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSeeHtml('data-test="now-no-phase"')
            ->assertDontSeeHtml('data-test="next-workout"')
            ->assertSee('No session scheduled.');
    });
});

describe('rhythm', function () {
    it('reads the last 30 days as four numbers', function () {
        followUpWorkout(followUpPhase($this->client), 'Superiores');
        app(Record::class)->handle($this->owner, $this->client, null, ['performedOn' => '2026-09-26', 'status' => 'done', 'difficulty' => 4, 'items' => []]);
        app(Record::class)->handle($this->owner, $this->client, null, ['performedOn' => '2026-09-20', 'status' => 'done', 'difficulty' => 3, 'items' => []]);

        expect(followUpContext($this->client, $this->owner)->rhythm())->toMatchArray(['workouts' => 2, 'attended' => 0, 'missed' => 0, 'effort' => 3.5]);

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSeeHtml('data-test="rhythm-stats"')
            ->assertSeeInOrder(['Workouts', '2', 'Attendance', '—', 'No sessions', 'Last workout', '2 days ago', 'Average effort', '3.5/5']);
    });

    it('says when nothing was logged yet', function () {
        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('No workouts logged yet.')
            ->assertDontSeeHtml('data-test="rhythm-stats"');
    });
});

describe('recent', function () {
    it('shows a workout logged in a session once, without the log event', function () {
        $appointment = app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-27 07:00'), 60)->first();
        app(Record::class)->handle($this->owner, $this->client, null, ['performedOn' => '2026-09-27', 'status' => 'done', 'difficulty' => 4, 'feedback' => 'Sentiu bastante o posterior', 'items' => []], $appointment);

        $recent = followUpContext($this->client, $this->owner)->recent();

        $workout = $recent->firstWhere('kind', RecentItem::SESSION);

        expect($recent->where('kind', RecentItem::SESSION))->toHaveCount(1)
            ->and($recent->where('kind', RecentItem::APPOINTMENT))->toHaveCount(0)
            ->and($workout->context)->toContain('session at 07:00')
            ->and($workout->quote)->toBe('Sentiu bastante o posterior');

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])
            ->assertSee('Sentiu bastante o posterior')
            ->assertDontSee('Workout logged:');
    });

    it('keeps restriction notes out and caps the list', function () {
        $this->client->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => RestrictionSeverity::Avoid, 'note' => 'Hérnia L4-L5']);
        activity()->performedOn($this->client)->causedBy($this->owner)->event('restriction_added')->withProperties(['target_name' => 'Lombar', 'severity' => 'avoid'])->log('restriction_added');

        foreach (range(1, 6) as $day) {
            app(AddNote::class)->handle($this->owner, $this->client, "Nota {$day}");
        }

        $recent = followUpContext($this->client, $this->owner)->recent();

        expect($recent)->toHaveCount(5)
            ->and($recent->pluck('quote')->filter()->implode(' '))->not->toContain('Hérnia');

        Livewire::test('pages::clients.follow-up', ['client' => $this->client])->assertDontSee('Hérnia L4-L5');
    });

    it('fills with the sign-up for a new client', function () {
        $new = Client::factory()->assignedTo($this->owner)->create();

        expect(followUpContext($new, $this->owner)->recent()->pluck('title')->all())->toContain('Client registered');
    });
});

describe('what I need to know', function () {
    it('shows goal, profile, restrictions and the latest notes as text', function () {
        $this->client->update(['goal' => 'Voltar a correr em março']);
        app(Apply::class)->handle($this->client, ProfileTemplate::where('name', 'Iniciante')->firstOrFail());
        $this->client->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'joelho', 'target_name' => 'Joelho', 'severity' => RestrictionSeverity::Caution, 'note' => 'Liberado para carga leve']);
        foreach (['Primeira', 'Segunda', 'Terceira', 'Quarta'] as $body) {
            app(AddNote::class)->handle($this->owner, $this->client, $body);
            Carbon::setTestNow(now()->addMinute());
        }

        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->assertSee('Voltar a correr em março')
            ->assertSee('Iniciante')
            ->assertSee('Joelho')
            ->assertSee('Caution')
            ->assertSee('Quarta')
            ->assertDontSee('“Primeira”', false)
            ->assertDontSeeHtml('data-test="memory-consent"');
    });

    it('invites to fill what is missing', function () {
        $this->client->update(['goal' => null]);

        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->assertSee('No goal recorded')
            ->assertSee('No profile')
            ->assertSee('No restrictions recorded.')
            ->assertSee('No notes yet.');
    });

    it('adds a note in place', function () {
        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->set('body', 'Prefere treinar pela manhã.')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertDispatched('client-history-changed')
            ->assertSee('Prefere treinar pela manhã.');

        expect($this->client->notes()->firstOrFail()->author_id)->toBe($this->owner->id);
    });

    it('says when there is no consent, without offering the personal to record it', function () {
        $this->client->update(['consent_at' => null]);

        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->assertSee('No consent for health information')
            ->assertDontSee('health-consent');

        app(RecordHealthConsent::class)->handle($this->owner, $this->client);

        Livewire::test('pages::clients.memory', ['client' => $this->client->fresh()])
            ->assertDontSeeHtml('data-test="memory-consent"');
    });

    it('keeps the follow-up of a colleague\'s client closed', function () {
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);

        $this->actingAs($colleague->fresh())
            ->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
            ->assertForbidden();

        Livewire::actingAs($colleague->fresh())
            ->test('pages::clients.memory', ['client' => $this->client])
            ->assertForbidden();

        Livewire::actingAs($colleague->fresh())
            ->test('pages::clients.follow-up', ['client' => $this->client])
            ->assertForbidden();
    });
});
