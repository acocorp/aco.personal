<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\Programs\MoveWorkoutItem;
use App\Actions\Programs\RenewProgram;
use App\Enums\ProgramStatus;
use App\Enums\Weekday;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create();
});

function program(array $overrides = []): Program
{
    return app(CreateProgram::class)->handle(test()->student, [
        'name' => 'Hipertrofia',
        'startsOn' => '2026-10-01',
        'validity' => 'days',
        'days' => 30,
        ...$overrides,
    ]);
}

function firstWorkout(): Workout
{
    return app(AddWorkout::class)->handle(program(), 'Superiores', Weekday::Monday);
}

describe('creating', function () {
    it('creates a program valid for a number of days, with no workouts yet', function () {
        $program = program();

        expect($program->starts_on->toDateString())->toBe('2026-10-01')
            ->and($program->ends_on->toDateString())->toBe('2026-10-30')
            ->and($program->duration_days)->toBe(30)
            ->and($program->workouts()->count())->toBe(0);
    });

    it('creates a program valid until a date', function () {
        $program = program(['validity' => 'date', 'endsOn' => '2026-12-15']);

        expect($program->ends_on->toDateString())->toBe('2026-12-15')
            ->and($program->duration_days)->toBeNull()
            ->and($program->lengthInDays())->toBe(76);
    });
});

describe('status', function () {
    it('moves from scheduled to active to expiring to expired', function (string $today, ProgramStatus $status) {
        expect(program()->status(Carbon::parse($today)))->toBe($status);
    })->with([
        ['2026-09-30', ProgramStatus::Scheduled],
        ['2026-10-01', ProgramStatus::Active],
        ['2026-10-22', ProgramStatus::Active],
        ['2026-10-23', ProgramStatus::Expiring],
        ['2026-10-30', ProgramStatus::Expiring],
        ['2026-10-31', ProgramStatus::Expired],
    ]);
});

describe('workouts and items', function () {
    it('adds named workouts with a day, lettered internally in order', function () {
        $program = program();
        app(AddWorkout::class)->handle($program, 'Superiores', Weekday::Monday);
        app(AddWorkout::class)->handle($program, '  Pernas ', Weekday::Wednesday);
        $cardio = app(AddWorkout::class)->handle($program, 'Cardio');

        expect($program->workouts()->pluck('label')->all())->toBe(['A', 'B', 'C'])
            ->and($program->workouts()->pluck('name')->all())->toBe(['Superiores', 'Pernas', 'Cardio'])
            ->and($cardio->weekday)->toBeNull()
            ->and($cardio->title())->toBe('Cardio')
            ->and((new Workout(['label' => 'D']))->title())->toBe('Workout D');
    });

    it('adds an exercise as a snapshot at the end', function () {
        $workout = firstWorkout();
        $catalog = app(ExerciseCatalog::class);

        app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:lat-pulldown'));
        $item = app(AddWorkoutItem::class)->handle($workout, $catalog->find('api:barbell-squat'));

        expect($workout->items()->pluck('exercise_key')->all())->toBe(['api:lat-pulldown', 'api:barbell-squat'])
            ->and($item->exercise()->name)->toBe('Agachamento com barra')
            ->and($item->sets)->toBe(3);
    });

    it('moves an item and renumbers the rest', function () {
        $workout = firstWorkout();
        $catalog = app(ExerciseCatalog::class);
        $add = fn (string $key) => app(AddWorkoutItem::class)->handle($workout, $catalog->find($key));
        $first = $add('api:lat-pulldown');
        $add('api:barbell-squat');
        $third = $add('api:leg-extensions');

        app(MoveWorkoutItem::class)->handle($workout, $third->id, 0);

        expect($workout->items()->pluck('exercise_key')->all())
            ->toBe(['api:leg-extensions', 'api:lat-pulldown', 'api:barbell-squat']);

        app(MoveWorkoutItem::class)->handle($workout, $first->id, 99);

        expect($workout->items()->pluck('exercise_key')->last())->toBe('api:lat-pulldown');
    });

    it('ignores moving an item from another workout', function () {
        $workout = firstWorkout();
        $other = app(AddWorkout::class)->handle($workout->program, 'Pernas');
        $foreign = app(AddWorkoutItem::class)->handle($other, app(ExerciseCatalog::class)->find('api:lat-pulldown'));

        app(MoveWorkoutItem::class)->handle($workout, $foreign->id, 0);

        expect($foreign->fresh()->workout_id)->toBe($other->id);
    });
});

describe('renewing', function () {
    it('copies workouts and items into the next period of the same length', function () {
        $workout = firstWorkout();
        $program = $workout->program;
        $item = app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:barbell-squat'));
        $item->update(['sets' => 4, 'load' => '40kg']);
        app(AddWorkout::class)->handle($program, 'Pernas');

        $renewal = app(RenewProgram::class)->handle($program, Carbon::parse('2026-10-25'));

        expect($renewal->starts_on->toDateString())->toBe('2026-10-31')
            ->and($renewal->ends_on->toDateString())->toBe('2026-11-29')
            ->and($renewal->renewed_from_id)->toBe($program->id)
            ->and($renewal->workouts()->pluck('label')->all())->toBe(['A', 'B'])
            ->and($renewal->workouts()->first()->only(['name', 'weekday']))->toBe(['name' => 'Superiores', 'weekday' => Weekday::Monday])
            ->and($renewal->workouts()->first()->items()->first()->only(['sets', 'load']))->toBe(['sets' => 4, 'load' => '40kg']);
    });

    it('starts today when renewing an expired program', function () {
        $renewal = app(RenewProgram::class)->handle(program(), Carbon::parse('2026-12-01'));

        expect($renewal->starts_on->toDateString())->toBe('2026-12-01');
    });
});

describe('tenancy', function () {
    it('hides programs of another team even when queried directly', function () {
        $program = program();

        $this->actingAs(User::factory()->create());

        expect(Program::find($program->id))->toBeNull()
            ->and(Program::count())->toBe(0);
    });

    it('lets only who can edit the student edit the program', function () {
        $program = program();
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => 'member']);
        $colleague->switchTeam($this->owner->currentTeam);

        $this->actingAs($colleague->fresh());

        expect($colleague->fresh()->can('update', $program))->toBeFalse();

        $this->actingAs($this->owner);

        expect($this->owner->can('update', $program))->toBeTrue();
    });
});
