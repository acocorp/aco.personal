<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\ProgramTemplates\ApplyProgramTemplate;
use App\Actions\Sharing\ShareResource;
use App\Enums\TeamRole;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Ana Personal']));
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'João Silva']);

    $this->template = ProgramTemplate::factory()->by($this->owner)->create(['name' => 'Hipertrofia · Iniciante', 'duration_weeks' => 8]);
    $catalog = app(ExerciseCatalog::class);
    $this->workoutA = app(AddWorkout::class)->handle($this->template, 'Costas + Pernas');
    app(AddWorkoutItem::class)->handle($this->workoutA, $catalog->find('api:lat-pulldown'));
    app(AddWorkoutItem::class)->handle($this->workoutA, $catalog->find('api:leg-extensions'));
    app(AddWorkoutItem::class)->handle($this->workoutA, $catalog->find('api:barbell-squat'));
    $this->workoutB = app(AddWorkout::class)->handle($this->template, 'Pernas');

    // A phase from the template, so there is student data around that must never leak.
    app(ApplyProgramTemplate::class)->handle($this->template, $this->student, now()->toDateString(), now()->addDays(55)->toDateString());
});

function shareTemplateAs(ProgramTemplate $template): ShareLink
{
    Livewire::test('pages::templates.share-link', ['template' => $template])
        ->assertSeeHtml('data-test="share-none"')
        ->call('open')
        ->call('share')
        ->assertSeeHtml('data-test="share-url"');

    return $template->shareLinks()->sole();
}

function tokenOf(ShareLink $link): string
{
    return $link->token;
}

describe('creating a link', function () {
    it('issues a random token, stored as a hash, never an id in the URL', function () {
        $link = shareTemplateAs($this->template);
        $token = tokenOf($link);
        $raw = DB::table('share_links')->where('id', $link->id)->first();

        expect($token)->toMatch('/^[A-Za-z0-9_-]{43}$/')
            ->and($raw->token_hash)->toBe(hash('sha256', $token))
            ->and($raw->token)->not->toContain($token)
            ->and($link->url())->toBe(url('c/'.$token))
            // The path is the token alone: no id, ulid, team or student in it.
            ->and(parse_url($link->url(), PHP_URL_PATH))->toBe('/c/'.$token);
    });

    it('keeps one active link: sharing again returns it', function () {
        $first = app(ShareResource::class)->handle($this->template, $this->owner);
        $again = app(ShareResource::class)->handle($this->template, $this->owner);

        expect($again->id)->toBe($first->id)
            ->and(ShareLink::count())->toBe(1);
    });

    it('never shares a student’s workout', function () {
        $phase = app(CreateProgram::class)->handle($this->student, ['name' => 'Fase', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
        $phaseWorkout = app(AddWorkout::class)->handle($phase, 'Do aluno');

        expect(fn () => app(ShareResource::class)->handle($phaseWorkout, $this->owner))->toThrow(InvalidArgumentException::class);

        Livewire::test('pages::templates.share-link', ['workout' => $phaseWorkout])->assertNotFound();
    });

    it('is only for who can edit the template', function () {
        $member = User::factory()->create();
        $this->owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
        $member->switchTeam($this->owner->currentTeam);

        $this->actingAs($member->fresh());

        Livewire::test('pages::templates.share-link', ['template' => $this->template])
            ->assertDontSeeHtml('data-test="share-open"')
            ->call('share')
            ->assertForbidden();

        expect(ShareLink::count())->toBe(0);
    });
});

describe('the public schedule page', function () {
    it('opens without login and shows only the template', function () {
        $token = tokenOf(shareTemplateAs($this->template));
        Auth::logout();

        $this->get('/c/'.$token)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertSee('8 weeks')
            ->assertSee('2 workouts')
            ->assertSeeInOrder(['A', 'Costas + Pernas', 'B', 'Pernas'])
            ->assertSee('/c/'.$token.'/A', false)
            ->assertSeeHtml('data-test="workout-focus"')
            ->assertDontSee('João Silva')
            ->assertDontSee('Ana Personal')
            ->assertDontSee($this->owner->currentTeam->name)
            ->assertDontSeeHtml('wire:id');
    });

    it('opens each workout with its exercises and activation map', function () {
        $token = tokenOf(shareTemplateAs($this->template));
        Auth::logout();

        $this->get('/c/'.$token.'/A')
            ->assertOk()
            ->assertSee('Workout A')
            ->assertSee('Costas + Pernas')
            ->assertSeeInOrder(['Puxar para baixo', 'Extensões de pernas', 'Agachamento com barra'])
            ->assertSee('3 × 10')
            ->assertSeeHtml('data-test="activation-map"')
            ->assertSeeHtml('--m-quads:var(--am-2)')
            ->assertSeeHtml('--m-lats:var(--am-1)')
            ->assertSeeHtml('--m-lowerback:var(--am-secondary)')
            ->assertDontSee('João Silva');

        $this->get('/c/'.$token.'/B')->assertOk()->assertSee('This workout has no exercises yet.');
        $this->get('/c/'.$token.'/C')->assertNotFound();
    });

    it('opens for a day and then stops, with no button to turn it off', function () {
        $link = shareTemplateAs($this->template);
        $old = tokenOf($link);

        expect($link->expires_at->toDateTimeString())->toBe(now()->addHours(24)->toDateTimeString());

        Livewire::test('pages::templates.share-link', ['template' => $this->template])
            ->assertSeeHtml('data-test="share-expires"')
            ->assertSee('Opens until')
            ->assertDontSeeHtml('data-test="share-stop"');

        $this->travel(23)->hours();
        Auth::logout();
        $this->get('/c/'.$old)->assertOk();

        $this->travel(2)->hours();
        $this->get('/c/'.$old)->assertNotFound();
        $this->get('/c/'.$old.'/A')->assertNotFound();

        $this->actingAs($this->owner);
        Livewire::test('pages::templates.share-link', ['template' => $this->template])
            ->assertSeeHtml('data-test="share-expired"')
            ->call('share')
            ->assertSeeHtml('data-test="share-url"');

        $new = tokenOf($this->template->shareLinks()->active()->sole());
        Auth::logout();

        expect($new)->not->toBe($old);

        $this->get('/c/'.$old)->assertNotFound();
        $this->get('/c/'.$new)->assertOk();
    });

    it('answers 404 to unknown, malformed and wrong-kind tokens', function () {
        $workoutToken = tokenOf(app(ShareResource::class)->handle($this->workoutA, $this->owner));
        Auth::logout();

        $this->get('/c/'.ShareLink::newToken())->assertNotFound();
        $this->get('/c/'.$this->template->id)->assertNotFound();
        $this->get('/c/'.$this->template->ulid)->assertNotFound();
        $this->get('/c/'.$workoutToken)->assertNotFound();
    });

    it('dies with the template', function () {
        $token = tokenOf(shareTemplateAs($this->template));
        $workoutToken = tokenOf(app(ShareResource::class)->handle($this->workoutA, $this->owner));

        Livewire::test('pages::templates.show', ['template' => $this->template])->call('delete');
        Auth::logout();

        expect(ShareLink::withoutGlobalScopes()->count())->toBe(0);

        $this->get('/c/'.$token)->assertNotFound();
        $this->get('/t/'.$workoutToken)->assertNotFound();
    });
});

describe('the public workout page', function () {
    it('shares one workout of the template, without login', function () {
        Livewire::test('pages::templates.share-link', ['workout' => $this->workoutA])
            ->call('open')
            ->call('share')
            ->assertSeeHtml('data-test="share-url"');

        $link = $this->workoutA->shareLinks()->sole();
        Auth::logout();

        expect($link->url())->toBe(url('t/'.$link->token));

        $this->get('/t/'.$link->token)
            ->assertOk()
            ->assertSee('Workout A')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertSee('Puxar para baixo')
            ->assertSeeHtml('data-test="activation-map"')
            ->assertDontSeeHtml('data-test="shared-back"')
            ->assertDontSee('João Silva');

        $this->get('/c/'.$link->token)->assertNotFound();
    });

    it('stops opening after a day, and when the workout is deleted', function () {
        $link = app(ShareResource::class)->handle($this->workoutA, $this->owner);
        $second = app(ShareResource::class)->handle($this->workoutB, $this->owner);
        Livewire::test('pages::templates.show', ['template' => $this->template])->call('deleteWorkout', $this->workoutB->id);
        Auth::logout();

        $this->get('/t/'.$link->token)->assertOk();
        $this->get('/t/'.$second->token)->assertNotFound();

        $this->travel(25)->hours();

        $this->get('/t/'.$link->token)->assertNotFound();
    });

    it('never reaches a student workout even with a forged link row', function () {
        $phaseWorkout = Workout::query()->whereNotNull('program_id')->first();
        $token = ShareLink::newToken();
        ShareLink::forceCreate([
            'team_id' => $this->owner->current_team_id,
            'token_hash' => ShareLink::hashToken($token),
            'token' => $token,
            'expires_at' => now()->addDay(),
            'shareable_type' => 'workout',
            'shareable_id' => $phaseWorkout->id,
        ]);
        Auth::logout();

        $this->get('/t/'.$token)->assertNotFound();
    });
});
