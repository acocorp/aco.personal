<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\CreateProgram;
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

it('shows one day, its sessions and what else happens on it, and moves day by day', function () {
    app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 07:00'), 60);
    app(CreateProgram::class)->handle($this->student, ['name' => 'Hipertrofia', 'startsOn' => '2026-09-29', 'validity' => 'days', 'days' => 30]);

    $page = Livewire::withQueryParams(['visao' => 'dia'])->test('pages::agenda.index')
        ->assertSet('mode', 'dia')
        ->assertSeeHtml('data-test="agenda-day"')
        ->assertSeeHtml('data-test="appointment"')
        ->assertSee('Student registered');

    [$start, $end] = $page->instance()->period();
    expect($start->toDateString())->toBe('2026-09-28')->and($end->toDateString())->toBe('2026-09-28');

    $page->call('next')
        ->assertSet('day', '2026-09-29')
        ->assertSeeHtml('data-test="agenda-day-empty"')
        ->assertSee('Phase Hipertrofia starts')
        ->call('today')
        ->assertSet('day', '2026-09-28');
});

it('marks a session from the day without opening it', function () {
    $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 07:00'), 60)->first();

    Livewire::withQueryParams(['visao' => 'dia'])->test('pages::agenda.index')
        ->call('mark', $appointment->ulid, 'done')
        ->assertSeeHtml('data-test="appointment"');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done);
});

it('rejects an unknown status', function () {
    $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 07:00'), 60)->first();

    Livewire::test('pages::agenda.index')->call('mark', $appointment->ulid, 'nope')->assertStatus(422);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});
