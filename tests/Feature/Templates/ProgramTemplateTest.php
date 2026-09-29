<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\ProgramTemplates\ApplyProgramTemplate;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Ana Personal']));
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'João Silva']);
});

/**
 * A member of the owner's current team, switched into it.
 */
function templateTeamMember(User $owner, TeamRole $role = TeamRole::Member): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => $role->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

/**
 * "Hipertrofia · Iniciante" with A (lat pulldown, leg extensions) and B (squat).
 */
function hypertrophyTemplate(User $author): ProgramTemplate
{
    $template = ProgramTemplate::factory()->by($author)->create([
        'name' => 'Hipertrofia · Iniciante',
        'description' => 'Construção de base.',
        'tags' => ['hipertrofia', 'iniciante'],
    ]);

    $catalog = app(ExerciseCatalog::class);
    $a = app(AddWorkout::class)->handle($template, 'Costas + Pernas');
    app(AddWorkoutItem::class)->handle($a, $catalog->find('api:lat-pulldown'));
    app(AddWorkoutItem::class)->handle($a, $catalog->find('api:leg-extensions'));
    $b = app(AddWorkout::class)->handle($template, 'Pernas', Weekday::Wednesday);
    app(AddWorkoutItem::class)->handle($b, $catalog->find('api:barbell-squat'));

    return $template;
}

function templatePage(ProgramTemplate $template)
{
    return Livewire::test('pages::templates.show', ['template' => $template]);
}

function templateWorkoutPage(Workout $workout)
{
    return Livewire::test('pages::templates.workout', ['template' => $workout->template, 'workout' => $workout]);
}

describe('library', function () {
    it('is in the sidebar and starts empty', function () {
        $this->get(route('templates.index', ['current_team' => $this->owner->currentTeam->slug]))
            ->assertOk()
            ->assertSeeHtml('data-test="nav-templates"')
            ->assertSee('Training phase templates')
            ->assertSeeHtml('data-test="templates-empty"');
    });

    it('lists each schedule with its length, workouts, tags and author', function () {
        hypertrophyTemplate($this->owner);

        Livewire::test('pages::templates.index')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertSee('Construção de base.')
            ->assertSee('8 weeks')
            ->assertSee('2 workouts')
            ->assertSeeInOrder(['A', 'Costas + Pernas', 'B', 'Pernas'])
            ->assertSee('hipertrofia · iniciante')
            ->assertSeeHtml('data-test="phase-card-author"')
            ->assertSee('Ana Personal')
            ->assertSeeHtml('data-test="phase-card-created"');
    });

    it('searches by name, description or tag, and filters by tag', function () {
        hypertrophyTemplate($this->owner);
        ProgramTemplate::factory()->by($this->owner)->create(['name' => 'Força', 'tags' => ['força', '3x semana']]);

        Livewire::test('pages::templates.index')
            ->set('search', 'hiper')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertDontSee('Força')
            ->set('search', '3x')
            ->assertSee('Força')
            ->assertDontSee('Hipertrofia · Iniciante')
            ->set('search', 'nada disso')
            ->assertSeeHtml('data-test="templates-no-match"')
            ->call('clearFilters')
            ->set('tag', 'iniciante')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertDontSee('Força');
    });

    it('creates a schedule with the basics and opens the editor', function () {
        Livewire::test('pages::templates.index')
            ->call('create')
            ->call('save')
            ->assertHasErrors(['name'])
            ->set('name', 'Hipertrofia · Iniciante')
            ->set('description', 'Construção de base para alunos iniciantes.')
            ->set('weeks', 8)
            ->set('tags', 'Hipertrofia, iniciante, , 4x semana')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $template = ProgramTemplate::sole();

        expect($template->duration_weeks)->toBe(8)
            ->and($template->tags)->toBe(['hipertrofia', 'iniciante', '4x semana'])
            ->and($template->user_id)->toBe($this->owner->id)
            ->and($template->workouts()->count())->toBe(0);
    });

    it('shows the exercises’ pictures on each schedule', function () {
        hypertrophyTemplate($this->owner);

        Livewire::test('pages::templates.index')
            ->assertSeeHtml('data-test="phase-card-cover"')
            ->assertSeeHtml('https://cdn.test/images/lat-pulldown.jpg')
            ->assertSeeHtml('https://cdn.test/images/leg-extensions.jpg');
    });

    it('edits and deletes a schedule from the list', function () {
        $template = hypertrophyTemplate($this->owner);

        Livewire::test('pages::templates.index')
            ->assertSeeHtml('data-test="template-row-edit"')
            ->call('edit', $template->id)
            ->assertSet('name', 'Hipertrofia · Iniciante')
            ->set('name', 'Hipertrofia · Avançado')
            ->set('tags', 'hipertrofia, avançado')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('Hipertrofia · Avançado');

        expect($template->fresh()->tags)->toBe(['hipertrofia', 'avançado']);

        Livewire::test('pages::templates.index')
            ->call('delete', $template->id)
            ->assertSeeHtml('data-test="templates-empty"');

        expect(ProgramTemplate::count())->toBe(0);
    });

    it('keeps edit and delete to the author and admins', function () {
        $template = hypertrophyTemplate($this->owner);
        $this->actingAs(templateTeamMember($this->owner));

        Livewire::test('pages::templates.index')
            ->assertSee('Hipertrofia · Iniciante')
            ->assertDontSeeHtml('data-test="template-row-menu"')
            ->call('edit', $template->id)
            ->assertForbidden();

        Livewire::test('pages::templates.index')->call('delete', $template->id)->assertForbidden();

        expect(ProgramTemplate::count())->toBe(1);
    });

    it('never shows another team’s schedules', function () {
        $other = User::factory()->create();
        $foreign = ProgramTemplate::factory()->by($other)->create(['name' => 'Do outro time']);

        Livewire::test('pages::templates.index')->assertDontSee('Do outro time');

        $this->get(route('templates.show', ['current_team' => $this->owner->currentTeam->slug, 'template' => $foreign->ulid]))
            ->assertNotFound();
    });
});

describe('editor', function () {
    it('starts without workouts and adds them in order', function () {
        $template = ProgramTemplate::factory()->by($this->owner)->create();

        templatePage($template)
            ->assertSeeHtml('data-test="template-empty"')
            ->call('createWorkout')
            ->set('workoutName', 'Peito + Tríceps')
            ->call('saveWorkout')
            ->call('createWorkout')
            ->set('workoutName', 'Costas + Bíceps')
            ->call('saveWorkout')
            ->assertHasNoErrors()
            ->assertDontSeeHtml('data-test="template-empty"');

        templatePage($template)->assertSeeInOrder(['A', 'Peito + Tríceps', 'B', 'Costas + Bíceps']);

        expect($template->workouts()->pluck('name')->all())->toBe(['Peito + Tríceps', 'Costas + Bíceps']);
    });

    it('reorders workouts, and the letters follow the order', function () {
        $template = hypertrophyTemplate($this->owner);
        [$first, $second] = $template->workouts()->get();

        templatePage($template)
            ->call('moveWorkout', $second->id, 0)
            ->assertSeeInOrder(['A', 'Pernas', 'B', 'Costas + Pernas']);

        expect($template->workouts()->pluck('id')->all())->toBe([$second->id, $first->id])
            ->and($template->letterOf($second))->toBe('A');
    });

    it('edits the details and deletes a workout', function () {
        $template = hypertrophyTemplate($this->owner);
        $legs = $template->workouts()->where('name', 'Pernas')->sole();

        templatePage($template)
            ->call('editDetails')
            ->assertSet('name', 'Hipertrofia · Iniciante')
            ->assertSet('tags', 'hipertrofia, iniciante')
            ->set('name', 'Hipertrofia · Intermediário')
            ->set('weeks', 12)
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->call('deleteWorkout', $legs->id);

        expect($template->fresh()->name)->toBe('Hipertrofia · Intermediário')
            ->and($template->fresh()->duration_weeks)->toBe(12)
            ->and($template->workouts()->count())->toBe(1);
    });

    it('builds a workout with the same exercises and prescription as a phase', function () {
        $template = ProgramTemplate::factory()->by($this->owner)->create();
        $workout = app(AddWorkout::class)->handle($template, 'Peito + Tríceps');

        templateWorkoutPage($workout)
            ->assertSeeHtml('data-test="workout-empty"')
            ->call('addExercise', 'api:lat-pulldown')
            ->call('addExercise', 'api:barbell-squat')
            ->call('addExercise', 'api:leg-extensions')
            ->assertSeeHtml('data-test="activation-map"');

        [$pulldown, $squat, $extension] = $workout->items()->get();

        templateWorkoutPage($workout)
            ->call('moveItem', $extension->id, 0)
            ->call('removeItem', $pulldown->id);

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:leg-extensions', 'api:barbell-squat']);

        Livewire::test('pages::programs.workout-item', ['item' => $squat])
            ->set('sets', 5)
            ->set('reps', '8-12')
            ->set('load', '40kg')
            ->set('notes', 'Descida lenta')
            ->assertHasNoErrors();

        expect($squat->fresh())
            ->sets->toBe(5)
            ->reps->toBe('8-12')
            ->load->toBe('40kg')
            ->notes->toBe('Descida lenta');
    });

    it('keeps template workouts out of every student screen', function () {
        hypertrophyTemplate($this->owner);

        expect(Workout::query()->awaitingExercises()->count())->toBe(0)
            ->and($this->student->currentProgram())->toBeNull();

        $this->get(route('dashboard', ['current_team' => $this->owner->currentTeam->slug]))->assertOk()->assertDontSee('Costas + Pernas');
    });

    it('duplicates into an independent copy', function () {
        $template = hypertrophyTemplate($this->owner);

        templatePage($template)->call('duplicate')->assertRedirect();

        $copy = ProgramTemplate::whereKeyNot($template->id)->sole();
        $copyItem = $copy->workouts()->first()->items()->first();
        $copyItem->update(['sets' => 6]);
        $copy->workouts()->first()->update(['name' => 'Mudou']);

        expect($copy->name)->toBe('Hipertrofia · Iniciante (copy)')
            ->and($copy->tags)->toBe(['hipertrofia', 'iniciante'])
            ->and($copy->workouts()->count())->toBe(2)
            ->and($template->workouts()->first()->name)->toBe('Costas + Pernas')
            ->and($template->workouts()->first()->items()->first()->sets)->toBe(3);
    });

    it('deletes a schedule and leaves the phases created from it alone', function () {
        $template = hypertrophyTemplate($this->owner);
        $program = app(ApplyProgramTemplate::class)->handle($template, $this->student, now()->toDateString(), now()->addDays(55)->toDateString());

        templatePage($template)->call('delete')->assertRedirect();

        expect(ProgramTemplate::count())->toBe(0)
            ->and(Workout::whereNotNull('program_template_id')->count())->toBe(0)
            ->and($program->workouts()->count())->toBe(2);
    });
});

describe('applying to a student', function () {
    it('creates a new phase with a copy of every workout and exercise', function () {
        $template = hypertrophyTemplate($this->owner);

        templatePage($template)
            ->call('startApply')
            ->assertSet('durationAmount', 8)
            ->assertSet('durationUnit', 'weeks')
            ->assertSet('endsOn', '')
            ->call('apply')
            ->assertHasErrors(['studentUlid'])
            ->set('studentSearch', 'joão')
            ->assertSee('João Silva')
            ->call('pickStudent', $this->student->ulid)
            ->assertSeeHtml('data-test="apply-student"')
            ->set('startsOn', '2026-10-05')
            ->set('durationAmount', 8)
            ->call('apply')
            ->assertHasNoErrors()
            ->assertRedirect();

        $program = $this->student->programs()->sole();
        $workouts = $program->workouts()->with('items')->get();

        expect($program->name)->toBe('Hipertrofia · Iniciante')
            ->and($program->starts_on->toDateString())->toBe('2026-10-05')
            ->and($program->ends_on->toDateString())->toBe('2026-11-29')
            ->and($program->lengthInDays())->toBe(56)
            ->and($workouts->pluck('name')->all())->toBe(['Costas + Pernas', 'Pernas'])
            ->and($workouts->last()->weekday)->toBe(Weekday::Wednesday)
            ->and($workouts->first()->items->pluck('exercise_key')->all())->toBe(['api:lat-pulldown', 'api:leg-extensions'])
            ->and($workouts->first()->items->first()->sets)->toBe(3)
            ->and($workouts->first()->items->first()->reps)->toBe('10')
            ->and($workouts->pluck('program_template_id')->filter()->all())->toBe([]);
    });

    it('lets the phase change without touching the template, and the other way round', function () {
        $template = hypertrophyTemplate($this->owner);
        $program = app(ApplyProgramTemplate::class)->handle($template, $this->student, now()->toDateString(), now()->addDays(55)->toDateString());

        $phaseItem = $program->workouts()->first()->items()->first();
        Livewire::test('pages::programs.workout-item', ['item' => $phaseItem])
            ->set('sets', 5)
            ->set('reps', '6')
            ->set('notes', 'Só para o João');
        $phaseWorkout = $program->workouts()->first();
        Livewire::test('pages::workouts.show', ['student' => $this->student, 'program' => $program, 'workout' => $phaseWorkout])
            ->call('addExercise', 'api:stiff-legged-deadlift')
            ->call('moveItem', $phaseWorkout->items()->get()->last()->id, 0);

        $templateItems = $template->workouts()->first()->items()->get();

        expect($templateItems->pluck('exercise_key')->all())->toBe(['api:lat-pulldown', 'api:leg-extensions'])
            ->and($templateItems->first()->sets)->toBe(3)
            ->and($templateItems->first()->reps)->toBe('10')
            ->and($templateItems->first()->notes)->toBeNull();

        $template->workouts()->first()->update(['name' => 'Renomeado no template']);

        expect($program->workouts()->first()->name)->toBe('Costas + Pernas');
    });

    it('only offers the personal’s own active students', function () {
        $template = hypertrophyTemplate($this->owner);
        $other = User::factory()->create();
        $foreign = Student::factory()->ownedBy($other)->create(['name' => 'De outro time']);

        templatePage($template)
            ->call('startApply')
            ->assertDontSee('De outro time')
            ->call('pickStudent', $foreign->ulid)
            ->assertNotFound();

        expect(fn () => app(ApplyProgramTemplate::class)->handle($template, $foreign, now()->toDateString(), now()->addDays(27)->toDateString()))
            ->toThrow(InvalidArgumentException::class);
    });

    it('counts the duration in days, weeks or months', function (string $unit, int $amount, string $endsOn) {
        templatePage(hypertrophyTemplate($this->owner))
            ->call('startApply')
            ->call('pickStudent', $this->student->ulid)
            ->set('startsOn', '2026-09-28')
            ->set('durationUnit', $unit)
            ->set('durationAmount', $amount)
            ->assertSeeHtml('data-test="period-ends-hint"')
            ->call('apply')
            ->assertHasNoErrors();

        expect($this->student->programs()->sole()->ends_on->toDateString())->toBe($endsOn);
    })->with([
        'days' => ['days', 10, '2026-10-07'],
        'weeks' => ['weeks', 4, '2026-10-25'],
        'months' => ['months', 2, '2026-11-27'],
    ]);

    it('starts after the student\'s phase on, and keeps who applied it and from where', function () {
        $this->travelTo(Carbon::parse('2026-10-15 09:00'));
        app(CreateProgram::class)->handle($this->student, ['name' => 'Adaptação', 'startsOn' => '2026-10-01', 'validity' => 'days', 'days' => 30]);
        $template = hypertrophyTemplate($this->owner);

        templatePage($template)
            ->call('startApply')
            ->call('pickStudent', $this->student->ulid)
            ->assertSet('startsOn', '2026-10-31')
            ->call('apply')
            ->assertHasNoErrors();

        $program = $this->student->programs()->where('program_template_id', $template->id)->sole();

        expect($program->starts_on->toDateString())->toBe('2026-10-31')
            ->and($program->user_id)->toBe($this->owner->id)
            ->and($program->source())->toBe('From the schedule Hipertrofia · Iniciante');

        $template->delete();

        expect($program->fresh()->source())->toBe('From a schedule');
    });

    it('takes an end date instead, starting from the end the duration gave', function () {
        templatePage(hypertrophyTemplate($this->owner))
            ->call('startApply')
            ->call('pickStudent', $this->student->ulid)
            ->set('startsOn', '2026-09-28')
            ->set('durationAmount', 4)
            ->set('durationUnit', 'date')
            ->assertSet('endsOn', '2026-10-25')
            ->assertSeeHtml('data-test="period-ends-on"')
            ->assertDontSeeHtml('data-test="period-ends-hint"')
            ->set('endsOn', '2026-12-15')
            ->call('apply')
            ->assertHasNoErrors();

        expect($this->student->programs()->sole()->ends_on->toDateString())->toBe('2026-12-15');
    });

    it('keeps the period when switching units', function () {
        templatePage(hypertrophyTemplate($this->owner))
            ->call('startApply')
            ->set('startsOn', '2026-09-28')
            ->set('durationAmount', 4)
            ->set('durationUnit', 'days')
            ->assertSet('durationAmount', 28)
            ->set('durationUnit', 'months')
            ->assertSet('durationAmount', 1)
            ->set('durationUnit', 'date')
            ->assertSet('endsOn', '2026-10-27')
            ->set('endsOn', '2026-11-08')
            ->set('durationUnit', 'weeks')
            ->assertSet('durationAmount', 6);
    });

    it('refuses a missing end, one before the start, or a phase over a year', function () {
        $page = templatePage(hypertrophyTemplate($this->owner))
            ->call('startApply')
            ->call('pickStudent', $this->student->ulid)
            ->set('startsOn', '2026-09-28')
            ->set('durationUnit', 'date');

        $page->set('endsOn', '')->call('apply')->assertHasErrors(['endsOn' => 'required']);
        $page->set('endsOn', '2026-09-27')->call('apply')->assertHasErrors(['endsOn' => 'after_or_equal']);
        $page->set('endsOn', '2027-09-28')->call('apply')->assertHasErrors(['endsOn' => 'before_or_equal']);
        $page->set('durationUnit', 'days')->set('durationAmount', 400)->call('apply')
            ->assertHasErrors(['durationAmount' => 'max'])
            ->assertHasNoErrors('endsOn');

        expect($this->student->programs()->count())->toBe(0);
    });
});

describe('activation map', function () {
    it('shows on a template workout and on the student’s workout made from it', function () {
        $template = hypertrophyTemplate($this->owner);
        $program = app(ApplyProgramTemplate::class)->handle($template, $this->student, now()->toDateString(), now()->addDays(55)->toDateString());
        $phaseWorkout = $program->workouts()->first();

        templateWorkoutPage($template->workouts()->first())
            ->assertSeeHtml('data-test="activation-map"')
            ->assertSeeHtml('--m-lats:var(--am-1)')
            ->assertSeeHtml('--m-quads:var(--am-1)');

        Livewire::test('pages::workouts.show', ['student' => $this->student, 'program' => $program, 'workout' => $phaseWorkout])
            ->assertSeeHtml('data-test="activation-map"')
            ->assertSeeHtml('--m-lats:var(--am-1)')
            ->call('addExercise', 'api:barbell-squat')
            ->assertSeeHtml('--m-quads:var(--am-2)')
            ->assertSeeHtml('--m-lowerback:var(--am-secondary)');
    });

    it('shows each workout’s focus and a small map in the schedule', function () {
        $template = hypertrophyTemplate($this->owner);
        $catalog = app(ExerciseCatalog::class);
        app(AddWorkoutItem::class)->handle($template->workouts()->get()->last(), $catalog->find('api:leg-extensions'));

        templatePage($template)
            ->assertSeeHtml('data-test="workout-focus"')
            ->assertSeeInOrder(['Costas + Pernas', 'Focus', 'Lats', 'Quads', 'Pernas', 'Focus', 'Quads'])
            ->assertSeeHtml('data-test="workout-activation-thumb"')
            ->assertSeeHtml('--m-quads:var(--am-2)');
    });

    it('stays out of an empty workout', function () {
        $template = hypertrophyTemplate($this->owner);
        $empty = app(AddWorkout::class)->handle($template, 'Vazio');

        templateWorkoutPage($empty)
            ->assertSeeHtml('data-test="workout-empty"')
            ->assertDontSeeHtml('data-test="activation-map"');
    });
});

describe('permissions', function () {
    it('lets any member browse, apply and duplicate, but only the author or an admin edit', function () {
        $template = hypertrophyTemplate($this->owner);
        $member = templateTeamMember($this->owner);
        $ownStudent = Student::factory()->ownedBy($member)->create(['name' => 'Aluno do membro']);

        $this->actingAs($member);

        templatePage($template)
            ->assertOk()
            ->assertDontSeeHtml('data-test="share-open"')
            ->call('editDetails')->assertForbidden();

        templatePage($template)->call('createWorkout')->assertForbidden();
        templatePage($template)->call('moveWorkout', $template->workouts()->first()->id, 1)->assertForbidden();
        templateWorkoutPage($template->workouts()->first())
            ->assertSeeHtml('data-test="exercise-list"')
            ->call('addExercise', 'api:lat-pulldown')->assertForbidden();
        Livewire::test('pages::programs.workout-item', ['item' => $template->workouts()->first()->items()->first()])
            ->set('sets', 9)->assertForbidden();

        templatePage($template)
            ->call('startApply')
            ->call('pickStudent', $ownStudent->ulid)
            ->call('apply')
            ->assertHasNoErrors();

        expect($ownStudent->programs()->count())->toBe(1);

        templatePage($template)->call('duplicate')->assertRedirect();
        $copy = ProgramTemplate::where('user_id', $member->id)->sole();
        templatePage($copy)->call('editDetails')->assertOk();
    });

    it('lets an admin edit anyone’s schedule', function () {
        $template = hypertrophyTemplate($this->owner);
        $admin = templateTeamMember($this->owner, TeamRole::Admin);

        $this->actingAs($admin);

        templatePage($template)->call('editDetails')->set('name', 'Pelo admin')->call('saveDetails')->assertHasNoErrors();

        expect($template->fresh()->name)->toBe('Pelo admin');
    });

    it('does not apply to a student the member cannot edit', function () {
        $template = hypertrophyTemplate($this->owner);
        $member = templateTeamMember($this->owner);

        $this->actingAs($member);

        // The owner's student is not visible to a plain member, so it cannot be picked.
        templatePage($template)->call('startApply')->assertDontSee('João Silva')->call('pickStudent', $this->student->ulid)->assertNotFound();

        expect(Program::count())->toBe(0);
    });
});
