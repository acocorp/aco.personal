<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Enums\AppointmentStatus;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 09:00'); // a Monday
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Rafael Costa']));
});

afterEach(fn () => Carbon::setTestNow());

function dashboardPhase(Student $student, string $startsOn, int $days = 30)
{
    return app(CreateProgram::class)->handle($student, ['name' => 'Hipertrofia', 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

describe('today', function () {
    it('greets the personal and lists the sessions of the day in order', function () {
        $maria = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
        $joao = Student::factory()->ownedBy($this->owner)->create(['name' => 'João']);
        app(ScheduleAppointments::class)->handle($joao, Carbon::parse('2026-09-28 18:00'), 60);
        app(ScheduleAppointments::class)->handle($maria, Carbon::parse('2026-09-28 07:00'), 60);
        app(ScheduleAppointments::class)->handle($maria, Carbon::parse('2026-09-29 07:00'), 60);

        Livewire::test('pages::dashboard')
            ->assertSee('Good morning, Rafael')
            ->assertSeeHtml('data-test="dashboard-today"')
            ->assertSeeInOrder(['07:00', 'Maria', '18:00', 'João'])
            ->assertSee('Tomorrow');
    });

    it('says when there is nothing today', function () {
        Livewire::test('pages::dashboard')->assertSeeHtml('data-test="dashboard-today-empty"');
    });

    it('marks a session done or missed from the row', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        $appointment = app(ScheduleAppointments::class)->handle($student, Carbon::parse('2026-09-28 07:00'), 60)->first();

        Livewire::test('pages::dashboard')->call('mark', $appointment->ulid, 'missed');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Missed);
    });

    it('does not mark a session of a colleague', function () {
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);
        $appointment = app(ScheduleAppointments::class)->handle(Student::factory()->ownedBy($this->owner)->create(), Carbon::parse('2026-09-28 07:00'), 60)->first();

        $this->actingAs($colleague->fresh());

        Livewire::test('pages::dashboard')->call('mark', $appointment->ulid, 'done')->assertNotFound();

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
    });
});

describe('needs you', function () {
    it('lists phases to renew, students without a phase, empty workouts and absent students', function () {
        $renew = Student::factory()->ownedBy($this->owner)->create(['name' => 'Renova']);
        dashboardPhase($renew, '2026-09-01'); // ends 30/09

        Student::factory()->ownedBy($this->owner)->create(['name' => 'Sem Fase']);
        Student::factory()->ownedBy($this->owner)->create(['name' => 'Inativo', 'status' => StudentStatus::Inactive]);

        $empty = Student::factory()->ownedBy($this->owner)->create(['name' => 'Treino Vazio']);
        app(AddWorkout::class)->handle(dashboardPhase($empty, '2026-09-20', 60), 'Pernas');

        $absent = Student::factory()->ownedBy($this->owner)->create(['name' => 'Sumido']);
        dashboardPhase($absent, '2026-09-10', 60);
        app(LogWorkoutSession::class)->handle($this->owner, $absent, null, ['performedOn' => '2026-09-01', 'status' => 'done', 'items' => []]);

        $page = Livewire::test('pages::dashboard')
            ->assertSeeHtml('data-test="dashboard-attention"')
            ->assertSee(['Renova', 'Sem Fase', 'Treino Vazio', 'Pernas has no exercises yet.', 'Sumido', 'No workout for 27 days'])
            ->assertDontSee('Inativo');

        expect($page->instance()->attentionCount())->toBe(4);
    });

    it('renews a phase from the list', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        $program = dashboardPhase($student, '2026-09-01');

        Livewire::test('pages::dashboard')->call('renew', $program->ulid)->assertHasNoErrors();

        expect($student->programs()->count())->toBe(2);
    });

    it('is all caught up without pending work', function () {
        $student = Student::factory()->ownedBy($this->owner)->create();
        dashboardPhase($student, '2026-09-20', 60);

        Livewire::test('pages::dashboard')->assertSee('All caught up.')->assertDontSeeHtml('data-test="dashboard-attention"');
    });
});
