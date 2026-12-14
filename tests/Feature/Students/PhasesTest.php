<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\Create;
use App\Enums\ProgramStatus;
use App\Enums\Weekday;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->travelTo(Carbon::parse('2026-10-15 09:00'));
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Ana Personal']));
    $this->student = Student::factory()->assignedTo($this->owner)->create(['name' => 'João Silva']);
});

function phaseOf(Student $student, string $name, string $startsOn, int $days, ?User $author = null): Program
{
    return app(Create::class)->handle($student, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days], $author);
}

function adaptationPhase(Student $student): Program
{
    $phase = phaseOf($student, 'Adaptação', '2026-08-01', 28);
    $workout = app(AddWorkout::class)->handle($phase, 'Superiores', [Weekday::Monday]);
    app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:barbell-squat'))->update(['sets' => 4, 'reps' => '10']);

    return $phase;
}

function phasesPanel(Student $student)
{
    return Livewire::test('pages::students.phases-panel', ['student' => $student]);
}

describe('phases tab', function () {
    it('shows the phase on and the next, then the past ones, with who made them and when', function () {
        $old = adaptationPhase($this->student);
        phaseOf($this->student, 'Hipertrofia B', '2026-11-26', 28, $this->owner);
        phaseOf($this->student, 'Hipertrofia A', '2026-10-01', 56, $this->owner);

        $panel = phasesPanel($this->student)
            ->assertSeeHtml('data-test="student-phases-current"')
            ->assertSeeHtml('data-test="student-phases-past"')
            ->assertSeeInOrder(['Hipertrofia A', 'Hipertrofia B', 'Adaptação'])
            ->assertSee('01/10 – 25/11/2026')
            ->assertSee('8 weeks')
            ->assertSee('Ana Personal')
            ->assertSeeHtml('data-test="phase-card-author"')
            ->assertSeeHtml('data-test="phase-card-created"')
            ->assertSeeHtml('data-test="phase-card-cover"')
            ->assertSee('Upcoming')
            ->assertSee('Expired');

        expect(substr_count($panel->html(), 'data-test="phase-current-badge"'))->toBe(1)
            ->and($panel->instance()->onNow->name)->toBe('Hipertrofia A')
            ->and($panel->instance()->current->pluck('name')->all())->toBe(['Hipertrofia A', 'Hipertrofia B'])
            ->and($panel->instance()->past->pluck('name')->all())->toBe(['Adaptação'])
            ->and($old->source())->toBeNull()
            ->and($old->author)->toBeNull();
    });

    it('gives phases from before authors were kept the student\'s personal', function () {
        $old = adaptationPhase($this->student);
        $kept = phaseOf($this->student, 'Hipertrofia A', '2026-10-01', 56, $other = User::factory()->create());

        $responsible = require database_path('migrations/2026_12_14_180000_rename_trainer_to_responsible.php');
        $rename = require database_path('migrations/2026_12_02_223037_rename_personal_to_trainer.php');
        $responsible->down();
        $rename->down();
        (require database_path('migrations/2026_09_29_000002_backfill_program_authors.php'))->up();
        $rename->up();
        $responsible->up();

        expect($old->fresh()->user_id)->toBe($this->student->responsible_id)
            ->and($kept->fresh()->user_id)->toBe($other->id);
    });

    it('marks no phase as current before the next one starts', function () {
        phaseOf($this->student, 'Hipertrofia B', '2026-11-26', 28);

        phasesPanel($this->student)
            ->assertSee('Hipertrofia B')
            ->assertDontSeeHtml('data-test="phase-current-badge"');
    });

    it('says no phase is on, above the past ones', function () {
        adaptationPhase($this->student);

        phasesPanel($this->student)
            ->assertSeeHtml('data-test="programs-none-on"')
            ->assertSeeHtml('data-test="student-phases-past"');
    });

    it('opens a phase with its workouts and exercises', function () {
        $old = adaptationPhase($this->student);

        phasesPanel($this->student)
            ->call('open', $old->ulid)
            ->assertSeeHtml('data-test="phase-drawer-workouts"')
            ->assertSee('Superiores')
            ->assertSee('4 × 10')
            ->assertSeeHtml('data-test="phase-drawer-renew"')
            ->call('open', '01jaaaaaaaaaaaaaaaaaaaaaaa')
            ->assertNotFound();
    });
});

describe('renewing from history', function () {
    it('makes an old phase the next one, with the same length and workouts', function () {
        $old = adaptationPhase($this->student);
        phaseOf($this->student, 'Hipertrofia A', '2026-10-01', 56);

        phasesPanel($this->student)
            ->call('open', $old->ulid)
            ->call('startRenew')
            ->assertSet('startsOn', '2026-11-26')
            ->assertSet('durationUnit', 'weeks')
            ->assertSet('durationAmount', 4)
            ->assertSee('The phase Hipertrofia A runs until 25/11/2026.')
            ->call('renew')
            ->assertHasNoErrors()
            ->assertRedirect();

        $renewal = $this->student->programs()->where('renewed_from_id', $old->id)->sole();

        expect($renewal->name)->toBe('Adaptação')
            ->and($renewal->starts_on->toDateString())->toBe('2026-11-26')
            ->and($renewal->ends_on->toDateString())->toBe('2026-12-23')
            ->and($renewal->status())->toBe(ProgramStatus::Scheduled)
            ->and($renewal->user_id)->toBe($this->owner->id)
            ->and($renewal->workouts()->pluck('name')->all())->toBe(['Superiores'])
            ->and($renewal->workouts()->first()->items()->first()->only(['sets', 'reps']))->toBe(['sets' => 4, 'reps' => '10']);
    });

    it('takes the length picked', function () {
        $old = adaptationPhase($this->student);
        phaseOf($this->student, 'Hipertrofia A', '2026-10-01', 56);

        phasesPanel($this->student)
            ->call('open', $old->ulid)
            ->call('startRenew')
            ->set('durationUnit', 'months')
            ->assertSet('durationAmount', 1)
            ->call('renew')
            ->assertHasNoErrors();

        expect($this->student->programs()->where('renewed_from_id', $old->id)->sole()->ends_on->toDateString())->toBe('2026-12-25');
    });

    it('starts today when no phase is on', function () {
        $old = adaptationPhase($this->student);

        phasesPanel($this->student)
            ->call('open', $old->ulid)
            ->call('startRenew')
            ->assertSet('startsOn', '2026-10-15')
            ->assertDontSeeHtml('data-test="period-starts-hint"')
            ->call('renew')
            ->assertHasNoErrors();

        expect($this->student->programs()->where('renewed_from_id', $old->id)->sole()->status())->toBe(ProgramStatus::Active);
    });
});
