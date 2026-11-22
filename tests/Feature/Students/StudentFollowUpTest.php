<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\ProfileTemplates\ApplyProfileTemplate;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Actions\Students\AddStudentNote;
use App\Actions\Students\RecordHealthConsent;
use App\Data\AttentionItem;
use App\Data\RecentItem;
use App\Enums\AppointmentStatus;
use App\Enums\AttentionLevel;
use App\Enums\RestrictionSeverity;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Enums\Weekday;
use App\Models\ProfileTemplate;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Services\StudentContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00'); // a Monday
    $this->actingAs($this->owner = User::factory()->create());
    // Signed up long ago, with consent: no first steps unless a test wants them.
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria', 'created_at' => now()->subDays(60)]);
});

afterEach(fn () => Carbon::setTestNow());

function followUpPhase(Student $student, string $startsOn = '2026-09-22', int $days = 30, string $name = 'Hipertrofia'): Program
{
    return app(CreateProgram::class)->handle($student, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

/**
 * A workout with one exercise, so it does not show as empty.
 */
function followUpWorkout(Program $program, string $name, ?Weekday $weekday = null, bool $empty = false): Workout
{
    $workout = app(AddWorkout::class)->handle($program, $name, $weekday);

    if (! $empty) {
        $workout->items()->create(['exercise_key' => 'api:squat', 'snapshot' => ['key' => 'api:squat', 'name' => 'Agachamento'], 'sets' => 3, 'reps' => '10']);
    }

    return $workout;
}

function followUpContext(Student $student, User $viewer): StudentContext
{
    return StudentContext::for($student->fresh(), $viewer);
}

/**
 * @return list<string>
 */
function followUpKinds(Student $student, User $viewer): array
{
    return followUpContext($student, $viewer)->attention()->map(fn (AttentionItem $item) => $item->kind)->all();
}

describe('header and tabs', function () {
    it('shows who the student is, without an "active" badge', function () {
        $this->student->update(['phone' => '(11) 99999-8888']);
        app(ApplyProfileTemplate::class)->handle($this->student, ProfileTemplate::where('name', 'Iniciante')->firstOrFail());

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSee('Iniciante')
            ->assertSee('WhatsApp')
            ->assertDontSee('With '.$this->owner->name)
            ->assertDontSeeHtml('data-test="student-status"')
            ->assertSeeInOrder(['data-test="tab-acompanhamento"', 'data-test="tab-fases"', 'data-test="tab-historico"', 'data-test="tab-evolucao"', 'data-test="tab-dados"'], false);
    });

    it('marks an inactive student and names the personal in a team with others', function () {
        $member = User::factory()->create();
        $this->owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
        $this->student->update(['status' => StudentStatus::Inactive]);

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSeeHtml('data-test="student-status"')
            ->assertSee('With '.$this->owner->name);
    });

    it('logs today\'s session from the header', function () {
        $today = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 18:00'), 60)->first();

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSee('agenda='.$today->ulid, false);
    });

    it('counts only the actions on the tab', function () {
        followUpPhase($this->student, '2026-08-01', 30); // expired: an action
        // Two sessions without attendance: last Monday's and today's 07:00, already over.
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-21 07:00'), 60, weeks: 2);

        expect(followUpContext($this->student, $this->owner)->actionCount())->toBe(3);

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertSeeHtml('data-test="tab-acompanhamento-count"');
    });
});

describe('what needs you', function () {
    it('does not exist when nothing needs the personal', function () {
        $phase = followUpPhase($this->student);
        followUpWorkout($phase, 'Superiores', Weekday::Monday);
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-27', 'status' => 'done', 'items' => []]);

        expect(followUpKinds($this->student, $this->owner))->toBe([]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertDontSeeHtml('data-test="needs-you"')
            ->assertDontSee('What needs you');
    });

    it('lists actions first, in order, then attention', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-21 07:00'), 60); // no attendance
        followUpPhase($this->student, '2026-08-01', 30); // expired
        $current = followUpPhase($this->student, '2026-10-01', 30, 'Força'); // next phase, empty workout
        followUpWorkout($current, 'Pernas', empty: true);

        expect(followUpKinds($this->student, $this->owner))->toBe([
            AttentionItem::ATTENDANCE,
            AttentionItem::WORKOUT_EMPTY_UPCOMING,
        ]);
    });

    it('asks to renew an expired phase and renews it in place', function () {
        $phase = followUpPhase($this->student, '2026-08-01', 30);
        followUpWorkout($phase, 'Superiores');

        expect(followUpKinds($this->student, $this->owner))->toBe([AttentionItem::PHASE_EXPIRED]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('Phase Hipertrofia ended 29 days ago')
            ->call('renew', $phase->ulid)
            ->assertDispatched('aco-tab-count', tab: 'acompanhamento', count: 0)
            ->assertDontSee('ended 29 days ago');

        expect($this->student->programs()->count())->toBe(2);
    });

    it('shows a phase ending soon as attention, not counted', function () {
        followUpWorkout(followUpPhase($this->student, '2026-09-01', 30), 'Superiores'); // ends 30/09

        $context = followUpContext($this->student, $this->owner);

        expect($context->attention()->first()->kind)->toBe(AttentionItem::PHASE_EXPIRING)
            ->and($context->attention()->first()->level)->toBe(AttentionLevel::Attention)
            ->and($context->actionCount())->toBe(0);
    });

    it('flags empty workouts of a running phase as actions and of a future one as attention', function () {
        followUpWorkout(followUpPhase($this->student), 'Pernas', empty: true);

        expect(followUpKinds($this->student, $this->owner))->toBe([AttentionItem::WORKOUT_EMPTY]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('Pernas has no exercises yet')
            ->assertSee('Complete workout');
    });

    it('asks for a phase for older students and gives first steps to new ones', function () {
        expect(followUpKinds($this->student, $this->owner))->toBe([AttentionItem::WITHOUT_PHASE]);

        $new = Student::factory()->ownedBy($this->owner)->create(['consent_at' => null]);

        expect(followUpKinds($new, $this->owner))->toBe([AttentionItem::FIRST_STEPS]);

        Livewire::test('pages::students.follow-up', ['student' => $new])
            ->assertSee('First steps')
            ->assertSeeHtml('data-test="first-step-phase"')
            ->assertSeeHtml('data-test="first-step-session"')
            ->assertSeeHtml('data-test="first-step-health"')
            ->assertDontSee('No training phase');
    });

    it('does not turn a missing consent into an alert outside the first steps', function () {
        $phase = followUpPhase($this->student);
        followUpWorkout($phase, 'Superiores');
        $this->student->update(['consent_at' => null]);

        expect(followUpKinds($this->student, $this->owner))->toBe([]);

        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->assertSeeHtml('data-test="memory-consent"');
    });

    it('points out a long absence', function () {
        followUpWorkout(followUpPhase($this->student), 'Superiores');
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-12', 'status' => 'done', 'items' => []]);

        expect(followUpKinds($this->student, $this->owner))->toBe([AttentionItem::ABSENT]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])->assertSee('16 days without training');
    });

    it('keeps only the attendance to record for an inactive student', function () {
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-21 07:00'), 60);
        $this->student->update(['status' => StudentStatus::Inactive]);

        expect(followUpKinds($this->student, $this->owner))->toBe([AttentionItem::ATTENDANCE]);
    });

    it('marks attendance in place, with an undo', function () {
        followUpWorkout(followUpPhase($this->student), 'Superiores');
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-27 07:00'), 60)->first();

        $component = Livewire::test('pages::students.follow-up', ['student' => $this->student])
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
        followUpWorkout(followUpPhase($this->student), 'Superiores');
        app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-07 07:00'), 60, weeks: 3);

        expect(followUpContext($this->student, $this->owner)->actionCount())->toBe(3);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('3 sessions without attendance')
            ->assertSeeHtml('data-test="attendance-sessions"');
    });

    it('refuses to mark a session of another student', function () {
        $other = Student::factory()->ownedBy($this->owner)->create();
        $appointment = app(ScheduleAppointments::class)->handle($other, Carbon::parse('2026-09-27 07:00'), 60)->first();

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->call('markAttendance', $appointment->ulid, 'done')
            ->assertNotFound();
    });
});

describe('now', function () {
    it('suggests the next workout with when it was last done', function () {
        $phase = followUpPhase($this->student);
        $monday = followUpWorkout($phase, 'Costas + Bíceps', Weekday::Monday);
        followUpWorkout($phase, 'Pernas', Weekday::Wednesday);
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, $monday, ['performedOn' => '2026-09-22', 'status' => 'done', 'difficulty' => 4, 'items' => []]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('Costas + Bíceps')
            ->assertSee('planned for today')
            ->assertSee('Last done: tuesday')
            ->assertSee('effort 4/5')
            ->assertSee('treino='.$monday->id, false)
            ->assertSee('Hipertrofia')
            ->assertSee('day 7 of 30');
    });

    it('ties the next workout to today\'s session', function () {
        $phase = followUpPhase($this->student);
        followUpWorkout($phase, 'Pernas', Weekday::Wednesday);
        $today = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-28 18:00'), 60)->first();

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('today, 18:00 (session)')
            ->assertSee('Not done yet')
            ->assertSee('agenda='.$today->ulid, false)
            ->assertSee('No other session scheduled.');
    });

    it('says when there is no phase, without suggesting a free workout', function () {
        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSeeHtml('data-test="now-no-phase"')
            ->assertDontSeeHtml('data-test="next-workout"')
            ->assertSee('No session scheduled.');
    });
});

describe('rhythm', function () {
    it('reads the last 30 days as four numbers', function () {
        followUpWorkout(followUpPhase($this->student), 'Superiores');
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-26', 'status' => 'done', 'difficulty' => 4, 'items' => []]);
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-20', 'status' => 'done', 'difficulty' => 3, 'items' => []]);

        expect(followUpContext($this->student, $this->owner)->rhythm())->toMatchArray(['workouts' => 2, 'attended' => 0, 'missed' => 0, 'effort' => 3.5]);

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSeeHtml('data-test="rhythm-stats"')
            ->assertSeeInOrder(['Workouts', '2', 'Attendance', '—', 'No sessions', 'Last workout', '2 days ago', 'Average effort', '3.5/5']);
    });

    it('says when nothing was logged yet', function () {
        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('No workouts logged yet.')
            ->assertDontSeeHtml('data-test="rhythm-stats"');
    });
});

describe('recent', function () {
    it('shows a workout logged in a session once, without the log event', function () {
        $appointment = app(ScheduleAppointments::class)->handle($this->student, Carbon::parse('2026-09-27 07:00'), 60)->first();
        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-27', 'status' => 'done', 'difficulty' => 4, 'feedback' => 'Sentiu bastante o posterior', 'items' => []], $appointment);

        $recent = followUpContext($this->student, $this->owner)->recent();

        $workout = $recent->firstWhere('kind', RecentItem::SESSION);

        expect($recent->where('kind', RecentItem::SESSION))->toHaveCount(1)
            ->and($recent->where('kind', RecentItem::APPOINTMENT))->toHaveCount(0)
            ->and($workout->context)->toContain('session at 07:00')
            ->and($workout->quote)->toBe('Sentiu bastante o posterior');

        Livewire::test('pages::students.follow-up', ['student' => $this->student])
            ->assertSee('Sentiu bastante o posterior')
            ->assertDontSee('Workout logged:');
    });

    it('keeps restriction notes out and caps the list', function () {
        $this->student->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'lombar', 'target_name' => 'Lombar', 'severity' => RestrictionSeverity::Avoid, 'note' => 'Hérnia L4-L5']);
        activity()->performedOn($this->student)->causedBy($this->owner)->event('restriction_added')->withProperties(['target_name' => 'Lombar', 'severity' => 'avoid'])->log('restriction_added');

        foreach (range(1, 6) as $day) {
            app(AddStudentNote::class)->handle($this->owner, $this->student, "Nota {$day}");
        }

        $recent = followUpContext($this->student, $this->owner)->recent();

        expect($recent)->toHaveCount(5)
            ->and($recent->pluck('quote')->filter()->implode(' '))->not->toContain('Hérnia');

        Livewire::test('pages::students.follow-up', ['student' => $this->student])->assertDontSee('Hérnia L4-L5');
    });

    it('fills with the sign-up for a new student', function () {
        $new = Student::factory()->ownedBy($this->owner)->create();

        expect(followUpContext($new, $this->owner)->recent()->pluck('title')->all())->toContain('Student registered');
    });
});

describe('what I need to know', function () {
    it('shows goal, profile, restrictions and the latest notes as text', function () {
        $this->student->update(['goal' => 'Voltar a correr em março']);
        app(ApplyProfileTemplate::class)->handle($this->student, ProfileTemplate::where('name', 'Iniciante')->firstOrFail());
        $this->student->restrictions()->create(['target_type' => 'muscle', 'target_slug' => 'joelho', 'target_name' => 'Joelho', 'severity' => RestrictionSeverity::Caution, 'note' => 'Liberado para carga leve']);
        foreach (['Primeira', 'Segunda', 'Terceira', 'Quarta'] as $body) {
            app(AddStudentNote::class)->handle($this->owner, $this->student, $body);
            Carbon::setTestNow(now()->addMinute());
        }

        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->assertSee('Voltar a correr em março')
            ->assertSee('Iniciante')
            ->assertSee('Joelho')
            ->assertSee('Caution')
            ->assertSee('Quarta')
            ->assertDontSee('“Primeira”', false)
            ->assertDontSeeHtml('data-test="memory-consent"');
    });

    it('invites to fill what is missing', function () {
        $this->student->update(['goal' => null]);

        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->assertSee('No goal recorded')
            ->assertSee('No profile')
            ->assertSee('No restrictions recorded.')
            ->assertSee('No notes yet.');
    });

    it('adds a note in place', function () {
        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->set('body', 'Prefere treinar pela manhã.')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertDispatched('student-history-changed')
            ->assertSee('Prefere treinar pela manhã.');

        expect($this->student->notes()->firstOrFail()->author_id)->toBe($this->owner->id);
    });

    it('asks for the consent where health information shows', function () {
        $this->student->update(['consent_at' => null]);

        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->assertSee('No consent for health information')
            ->assertSeeHtml('data-test="memory-consent-open"');

        app(RecordHealthConsent::class)->handle($this->owner, $this->student);

        Livewire::test('pages::students.memory', ['student' => $this->student->fresh()])
            ->assertDontSeeHtml('data-test="memory-consent"');
    });

    it('keeps the follow-up of a colleague\'s student closed', function () {
        $colleague = User::factory()->create();
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->owner->currentTeam);

        $this->actingAs($colleague->fresh())
            ->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertForbidden();

        Livewire::actingAs($colleague->fresh())
            ->test('pages::students.memory', ['student' => $this->student])
            ->assertForbidden();

        Livewire::actingAs($colleague->fresh())
            ->test('pages::students.follow-up', ['student' => $this->student])
            ->assertForbidden();
    });
});
