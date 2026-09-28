<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Sessions\LogWorkoutSession;
use App\Actions\Students\SummarizeFrequency;
use App\Actions\Students\SummarizeLoadProgression;
use App\Enums\AppointmentStatus;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00'); // a Monday
    $this->actingAs($this->owner = User::factory()->create());
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, float|null>  $loads  exercise key => kg (null: done without a load)
 */
function loggedLoads(User $actor, Student $student, string $on, array $loads, string $status = 'done'): void
{
    app(LogWorkoutSession::class)->handle($actor, $student, null, [
        'performedOn' => $on,
        'status' => $status,
        'items' => collect($loads)->map(fn (?float $kg, string $key) => [
            'workoutItemId' => null, 'exerciseKey' => $key, 'exerciseName' => ucfirst(str_replace('api:', '', $key)),
            'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => $kg,
        ])->values()->all(),
    ]);
}

it('follows the load of each exercise over time, most done first', function () {
    loggedLoads($this->owner, $this->student, '2026-09-01', ['api:squat' => 40.0, 'api:row' => 20.0]);
    loggedLoads($this->owner, $this->student, '2026-09-10', ['api:squat' => 50.0, 'api:row' => null]);
    loggedLoads($this->owner, $this->student, '2026-09-20', ['api:squat' => 45.0]);

    $loads = app(SummarizeLoadProgression::class)->handle($this->student);

    expect($loads->pluck('key')->all())->toBe(['api:squat', 'api:row'])
        ->and($loads[0])->toMatchArray(['sessions' => 3, 'first' => 40.0, 'last' => 45.0, 'max' => 50.0, 'series' => [40.0, 50.0, 45.0]])
        ->and($loads[0]['lastOn']->toDateString())->toBe('2026-09-20')
        ->and($loads[1])->toMatchArray(['sessions' => 1, 'first' => 20.0, 'last' => 20.0]);
});

it('counts workouts per week, skipped ones out, and the attendance of the last 30 days', function () {
    loggedLoads($this->owner, $this->student, '2026-09-28', []);
    loggedLoads($this->owner, $this->student, '2026-09-22', []);
    loggedLoads($this->owner, $this->student, '2026-09-23', [], 'skipped');
    app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-14 07:00'), 60, weeks: 2)
        ->each(fn ($appointment, $index) => $appointment->update(['status' => $index === 0 ? AppointmentStatus::Done : AppointmentStatus::Missed]));

    $frequency = app(SummarizeFrequency::class)->handle($this->student, 3);

    expect(array_column($frequency['weeks'], 'count'))->toBe([0, 1, 1])
        ->and($frequency['weeks'][0]['start']->toDateString())->toBe('2026-09-14')
        ->and($frequency)->toMatchArray(['last30' => 2, 'attended' => 1, 'missed' => 1]);
});

it('shows the progress on the student page', function () {
    loggedLoads($this->owner, $this->student, '2026-09-01', ['api:squat' => 40.0]);
    loggedLoads($this->owner, $this->student, '2026-09-20', ['api:squat' => 47.5]);

    Livewire::test('pages::students.progress-panel', ['student' => $this->student])
        ->assertSee(['Squat', '40 kg', '47.5 kg', '+7.5 kg']);

    Livewire::test('pages::students.progress-panel', ['student' => Student::factory()->ownedBy($this->owner)->create()])
        ->assertSee('No loads logged yet.');
});

it('opens on its tabs, with the follow-up first', function () {
    $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
        ->assertOk()
        ->assertSeeInOrder(['data-test="tab-acompanhamento"', 'data-test="tab-treinos"', 'data-test="tab-historico"', 'data-test="tab-evolucao"', 'data-test="tab-dados"'], false)
        ->assertDontSee('data-test="tab-agenda"', false)
        ->assertSee('What I need to know');
});
