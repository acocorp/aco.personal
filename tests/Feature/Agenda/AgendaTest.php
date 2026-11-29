<?php

use App\Actions\Appointments\DeleteAppointments;
use App\Actions\Appointments\FindOverlaps;
use App\Actions\Appointments\ScheduleAppointments;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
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

function teamMember(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

describe('scheduling', function () {
    it('schedules a weekly series with the student personal', function () {
        $created = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60, weeks: 4);

        expect($created)->toHaveCount(4)
            ->and($created->pluck('series_id')->unique())->toHaveCount(1)
            ->and($created->last()->starts_at->toDateTimeString())->toBe('2026-10-20 07:00:00')
            ->and($created->first()->ends_at->format('H:i'))->toBe('08:00')
            ->and($created->first()->personal_id)->toBe($this->owner->id);
    });

    it('warns about clashes but ignores canceled sessions', function () {
        $existing = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:30'), 60)->first();
        $other = Student::factory()->ownedBy($this->owner)->create();

        expect(app(FindOverlaps::class)->handle($this->owner->id, Carbon::parse('2026-09-29 07:00'), 60))->toHaveCount(1)
            ->and(app(FindOverlaps::class)->handle($this->owner->id, Carbon::parse('2026-09-29 08:30'), 60))->toBeEmpty();

        $existing->update(['status' => AppointmentStatus::Canceled]);

        expect(app(FindOverlaps::class)->handle($this->owner->id, Carbon::parse('2026-09-29 07:00'), 60))->toBeEmpty();
    });

    it('asks before scheduling over another session, then schedules on confirmation', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-30 07:00'), 60);
        $other = Student::factory()->ownedBy($this->owner)->create(['name' => 'João']);

        $page = Livewire::test('schedule-appointment')
            ->call('start', '2026-09-30')
            ->set('studentId', $other->id)
            ->set('time', '07:30')
            ->call('schedule')
            ->assertSee('This time clashes with other sessions');

        expect(Appointment::count())->toBe(1);

        $page->call('schedule', true);

        expect(Appointment::count())->toBe(2);
    });

    it('schedules with weekly repeat and tells the page behind', function () {
        Livewire::test('schedule-appointment')
            ->call('start', '2026-09-29', null, $this->student->ulid)
            ->set('time', '18:00')
            ->set('minutes', 45)
            ->set('repeat', true)
            ->set('weeks', 3)
            ->call('schedule')
            ->assertHasNoErrors()
            ->assertDispatched('appointments-scheduled', date: '2026-09-29', student: $this->student->ulid);

        expect(Appointment::count())->toBe(3)
            ->and(Appointment::first()->durationInMinutes())->toBe(45);
    });

    it('rejects scheduling a student the personal cannot see', function () {
        $personal = teamMember($this->owner);
        $this->actingAs($personal);

        Livewire::test('schedule-appointment')
            ->set('studentId', $this->student->id)
            ->set('date', '2026-09-29')
            ->call('schedule')
            ->assertHasErrors(['studentId']);

        expect(Appointment::count())->toBe(0);
    });

    it('opens the dialog for a student linked with ?aluno=', function () {
        $this->get(route('agenda.index', ['current_team' => $this->owner->currentTeam->slug, 'aluno' => $this->student->ulid]))->assertOk();

        Livewire::withQueryParams(['aluno' => $this->student->ulid])
            ->test('pages::agenda.index')
            ->assertDispatched('new-appointment', student: $this->student->ulid);
    });

    it('shows the student instead of the list when opened for one', function () {
        Livewire::test('schedule-appointment')
            ->call('start', null, null, $this->student->ulid)
            ->assertSet('studentId', $this->student->id)
            ->assertSet('studentFixed', true)
            ->assertSeeHtml('data-test="appointment-student-fixed"')
            ->assertDontSeeHtml('data-test="appointment-student"');

        Livewire::test('schedule-appointment')
            ->call('start', '2026-09-29')
            ->assertSet('studentFixed', false)
            ->assertSeeHtml('data-test="appointment-student"');
    });

    it('goes to the scheduled day in the agenda', function () {
        Livewire::test('pages::agenda.index')
            ->dispatch('appointments-scheduled', date: '2026-10-14', student: $this->student->ulid)
            ->assertSet('day', '2026-10-14');
    });
});

describe('week view', function () {
    it('shows the week sessions and moves between weeks', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-10-01 07:00'), 60);
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-10-08 07:00'), 60);

        Livewire::test('pages::agenda.index')
            ->assertSet('mode', 'semana')
            ->assertSet('day', '2026-09-28')
            ->assertSeeHtml('data-test="appointment"')
            ->call('next')
            ->assertSet('day', '2026-10-05')
            ->call('next')
            ->assertDontSeeHtml('data-test="appointment"')
            ->call('today')
            ->assertSet('day', '2026-09-28');
    });

    it('shows a personal only their own sessions and the owner everyone', function () {
        $personal = teamMember($this->owner);
        $theirs = Student::factory()->ownedBy($personal)->create(['name' => 'Carla']);
        app(ScheduleAppointments::class)->handle($theirs, Carbon::parse('2026-09-29 07:00'), 60);
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 09:00'), 60);

        Livewire::test('pages::agenda.index')->assertSee('Carla')->assertSee('Maria');

        $this->actingAs($personal);

        Livewire::test('pages::agenda.index')->assertSee('Carla')->assertDontSee('Maria');
    });

    it('hides other teams sessions', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60);

        $this->actingAs(User::factory()->create());

        expect(Appointment::count())->toBe(0);
        Livewire::test('pages::agenda.index')->assertDontSee('Maria');
    });
});

describe('managing a session', function () {
    it('marks a session as done and keeps the note encrypted', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60)->first();

        Livewire::test('pages::agenda.index')
            ->call('open', $appointment->ulid)
            ->set('notes', 'Treinou bem, sem dor')
            ->call('saveSelected')
            ->call('open', $appointment->ulid)
            ->call('setStatus', 'done');

        expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done)
            ->and($appointment->fresh()->notes)->toBe('Treinou bem, sem dor')
            ->and(DB::table('appointments')->value('notes'))->not->toContain('dor');
    });

    it('removes a session or it and the following ones of the series', function () {
        $series = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60, weeks: 5);

        app(DeleteAppointments::class)->handle($series[4]);
        expect(Appointment::count())->toBe(4);

        Livewire::test('pages::agenda.index')->call('open', $series[1]->ulid)->call('deleteSelected', true);

        expect(Appointment::orderBy('starts_at')->pluck('id')->all())->toBe([$series[0]->id]);
    });

    it('does not open a session of another team', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60)->first();

        $this->actingAs(User::factory()->create());

        Livewire::test('pages::agenda.index')->call('open', $appointment->ulid)->assertNotFound();
    });

    it('shows the next sessions on the student follow-up', function () {
        $first = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60, weeks: 2)->first();

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSeeHtml('data-test="next-session"')
            ->assertSeeInOrder(['Tomorrow', '07:00–08:00', 'then tue 06/10 07:00'])
            ->assertSee('atendimento='.$first->ulid, false);
    });

    it('opens the drawer of a session linked from elsewhere', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60)->first();

        Livewire::withQueryParams(['visao' => 'dia', 'data' => '2026-09-29', 'atendimento' => $appointment->ulid])
            ->test('pages::agenda.index')
            ->assertSet('selectedUlid', $appointment->ulid);

        Livewire::withQueryParams(['atendimento' => 'nope'])
            ->test('pages::agenda.index')
            ->assertSet('selectedUlid', null);
    });
});
