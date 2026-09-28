<?php

use App\Actions\Agenda\FindPhasesToRenew;
use App\Actions\Agenda\ListAgendaEvents;
use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\CreateProgram;
use App\Actions\Programs\RenewProgram;
use App\Data\AgendaEvent;
use App\Enums\AgendaLayer;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Program;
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

function phase(Student $student, string $startsOn, int $days = 30, string $name = 'Hipertrofia'): Program
{
    return app(CreateProgram::class)->handle($student, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

function agendaPersonal(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

/**
 * @param  list<AgendaLayer>|null  $layers
 * @return list<string>
 */
function agendaEntries(User $user, string $from, string $to, ?array $layers = null): array
{
    return app(ListAgendaEvents::class)
        ->handle($user, Carbon::parse($from), Carbon::parse($to), $layers ?? AgendaLayer::cases())
        ->map(fn (AgendaEvent $event) => $event->day->format('d/m').' '.$event->layer->value.' '.$event->title)
        ->all();
}

describe('events', function () {
    it('lists sessions, phases starting and ending, and new students, day markers first', function () {
        phase($this->student, '2026-09-01'); // ends 30/09
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 07:00'), 60);

        expect(agendaEntries($this->owner, '2026-09-28', '2026-10-04'))->toBe([
            '28/09 entrada-de-aluno Maria',
            '28/09 atendimentos Maria',
            '30/09 fim-de-fase Maria',
        ])->and(agendaEntries($this->owner, '2026-09-01', '2026-09-07'))->toBe([
            '01/09 inicio-de-fase Maria',
        ]);
    });

    it('shows only the layers turned on', function () {
        phase($this->student, '2026-09-01');
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60);

        expect(agendaEntries($this->owner, '2026-09-28', '2026-10-04', [AgendaLayer::PhaseEnds]))->toBe(['30/09 fim-de-fase Maria']);
    });

    it('shows a personal only their own students, and the owner everyone', function () {
        $personal = agendaPersonal($this->owner);
        $carla = Student::factory()->ownedBy($personal)->create(['name' => 'Carla']);
        phase($carla, '2026-09-01');
        phase($this->student, '2026-09-01');

        expect(agendaEntries($this->owner, '2026-09-30', '2026-09-30'))->toBe(['30/09 fim-de-fase Carla', '30/09 fim-de-fase Maria'])
            ->and(agendaEntries($personal, '2026-09-30', '2026-09-30'))->toBe(['30/09 fim-de-fase Carla']);
    });

    it('flags a phase end that needs renewing, until it is renewed', function () {
        $program = phase($this->student, '2026-09-01');
        $attention = fn () => app(ListAgendaEvents::class)
            ->handle($this->owner, Carbon::parse('2026-09-30'), Carbon::parse('2026-09-30'), [AgendaLayer::PhaseEnds])
            ->first()->attention;

        expect($attention())->toBeTrue();

        app(RenewProgram::class)->handle($program);

        expect($attention())->toBeFalse();
    });
});

describe('phases to renew', function () {
    it('finds the latest phase of active students when it ends within a week or is over', function () {
        $ended = phase($this->student, '2026-08-01'); // ended 30/08
        phase(Student::factory()->ownedBy($this->owner)->create(), '2026-09-15'); // ends 14/10, not yet
        phase(Student::factory()->ownedBy($this->owner)->create(['status' => StudentStatus::Inactive]), '2026-08-01');
        app(RenewProgram::class)->handle(phase(Student::factory()->ownedBy($this->owner)->create(), '2026-09-01')); // next one ends 30/10
        $soon = phase(Student::factory()->ownedBy($this->owner)->create(), '2026-09-01'); // ends 30/09

        expect(app(FindPhasesToRenew::class)->handle($this->owner)->modelKeys())->toBe([$ended->id, $soon->id])
            ->and(app(FindPhasesToRenew::class)->count($this->owner))->toBe(2);
    });

    it('keeps each personal to their own students', function () {
        $personal = agendaPersonal($this->owner);
        phase(Student::factory()->ownedBy($personal)->create(), '2026-08-01');
        phase($this->student, '2026-08-01');

        expect(app(FindPhasesToRenew::class)->count($this->owner))->toBe(2)
            ->and(app(FindPhasesToRenew::class)->count($personal))->toBe(1)
            ->and(app(FindPhasesToRenew::class)->handle($this->owner, $personal->id))->toHaveCount(1);
    });
});

describe('agenda page', function () {
    it('warns about phases to renew and renews from there', function () {
        $program = phase($this->student, '2026-09-01');

        $page = Livewire::test('pages::agenda.index')
            ->assertSeeHtml('data-test="agenda-renewals"')
            ->assertSee('Ends in 2 days')
            ->call('renewPhase', $program->ulid)
            ->assertDontSeeHtml('data-test="agenda-renewals"');

        expect($this->student->programs()->count())->toBe(2)
            ->and($this->student->programs()->first()->starts_on->toDateString())->toBe('2026-10-01');
    });

    it('counts phases to renew next to the agenda in the menu', function () {
        $dashboard = route('dashboard', ['current_team' => $this->owner->currentTeam->slug]);

        $this->get($dashboard)->assertOk()->assertDontSeeHtml('data-flux-navlist-badge>');

        phase($this->student, '2026-08-01');

        $this->get($dashboard)->assertOk()->assertSeeHtml('data-flux-navlist-badge>1</span>');
    });

    it('shows the month and moves month by month', function () {
        phase($this->student, '2026-09-01');

        Livewire::test('pages::agenda.index')
            ->set('mode', 'mes')
            ->assertSeeHtml('data-test="agenda-month"')
            ->assertSee('Starts: Maria')
            ->assertSee('Ends: Maria')
            ->call('next')
            ->assertSet('day', '2026-10-01')
            ->assertDontSee('Starts: Maria');
    });

    it('lists any period, one day, and only the layers turned on', function () {
        phase($this->student, '2026-09-01');
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60);

        $page = Livewire::test('pages::agenda.index')
            ->set('mode', 'lista')
            ->set('from', '2026-09-28')
            ->set('to', '2026-10-05')
            ->assertSee('Phase Hipertrofia ends')
            ->assertSeeHtml('data-test="appointment"')
            ->set('layers', [AgendaLayer::Sessions->value])
            ->assertDontSee('Phase Hipertrofia ends')
            ->assertSeeHtml('data-test="appointment"');

        $page->set('layers', AgendaLayer::values())
            ->call('showDay', '2026-09-30')
            ->assertSet('from', '2026-09-30')
            ->assertSet('to', '2026-09-30')
            ->assertSee('Phase Hipertrofia ends')
            ->assertDontSeeHtml('data-test="appointment"');
    });

    it('caps the list period and never runs backwards', function () {
        $page = Livewire::test('pages::agenda.index')->set('mode', 'lista');

        $page->set('from', '2026-10-10')->set('to', '2026-10-01');
        [$start, $end] = $page->instance()->period();
        expect($end->toDateString())->toBe('2026-10-10');

        $page->set('to', '2030-01-01');
        [, $end] = $page->instance()->period();
        expect((int) $start->diffInDays($end) + 1)->toBe(366);
    });

    it('schedules at the clicked half hour of the week', function () {
        Livewire::test('pages::agenda.index')
            ->call('create', '2026-09-30', null, '18:30')
            ->assertSet('date', '2026-09-30')
            ->assertSet('time', '18:30')
            ->call('create', '2026-09-30', null, 'nope')
            ->assertSet('time', '07:00');
    });

    it('puts overlapping sessions side by side', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60);
        app(ScheduleAppointments::class)->handle(Student::factory()->ownedBy($this->owner)->create(), Carbon::parse('2026-09-29 07:30'), 60);
        app(ScheduleAppointments::class)->handle(Student::factory()->ownedBy($this->owner)->create(), Carbon::parse('2026-09-29 09:00'), 60);

        $page = Livewire::test('pages::agenda.index')->instance();
        $lanes = collect($page->lanes($page->events->filter->isTimed()))
            ->map(fn (array $placed) => $placed['event']->startsAt->format('H:i').' '.$placed['lane'].'/'.$placed['lanes'])
            ->all();

        expect($lanes)->toBe(['07:00 0/2', '07:30 1/2', '09:00 0/1']);
    });

    it('shows personal names and the personal filter only in a team with several personals', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-29 07:00'), 60);

        Livewire::test('pages::agenda.index')->assertDontSee('All personals');

        agendaPersonal($this->owner);

        Livewire::test('pages::agenda.index')->assertSee('All personals')->assertSee($this->owner->name);
    });

    it('keeps the view the URL asks for and ignores unknown ones', function () {
        Livewire::test('pages::agenda.index')->assertSet('modeChosen', false);

        Livewire::withQueryParams(['visao' => 'mes'])->test('pages::agenda.index')
            ->assertSet('mode', 'mes')
            ->assertSet('modeChosen', true);

        Livewire::withQueryParams(['visao' => 'nope'])->test('pages::agenda.index')
            ->assertSet('mode', 'semana');
    });
});
