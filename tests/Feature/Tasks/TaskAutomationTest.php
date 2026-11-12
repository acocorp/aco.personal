<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\AddWorkoutItem;
use App\Actions\Programs\CreateProgram;
use App\Actions\Programs\RenewProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Actions\Tasks\ChangeTaskStatus;
use App\Actions\Tasks\DescribeTaskActivity;
use App\Actions\Tasks\ReconcileTaskRules;
use App\Actions\Tasks\SaveTask;
use App\Enums\AppointmentStatus;
use App\Enums\TaskAssignTo;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskRule;
use App\Models\User;
use App\Services\ExerciseCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    $this->travelTo(Carbon::parse('2026-10-15 09:00'));
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Ana Personal']));
    $this->team = $this->owner->currentTeam;
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'João Silva', 'created_at' => '2026-09-01']);
});

function taskRule(string $trigger): TaskRule
{
    return TaskRule::query()->where('trigger', $trigger)->firstOrFail();
}

function onlyRule(string $trigger, array $changes = []): TaskRule
{
    TaskRule::query()->update(['enabled' => false]);
    $rule = taskRule($trigger);
    $rule->update(['enabled' => true, ...$changes]);

    return $rule->fresh();
}

function reconcileTeam(?Student $student = null): array
{
    return app(ReconcileTaskRules::class)->handle(test()->team->id, $student?->id);
}

function phaseFor(Student $student, string $startsOn, int $days, string $name = 'Hipertrofia'): Program
{
    return app(CreateProgram::class)->handle($student, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

describe('the rules a team starts with', function () {
    it('has every automation, cloning and creating phases on', function () {
        expect(TaskRule::query()->orderBy('id')->pluck('enabled', 'trigger')->all())->toBe([
            'phase_ending' => true,
            'without_phase' => true,
            'absent' => false,
            'workout_empty' => false,
            'attendance_pending' => false,
        ])
            ->and(taskRule('phase_ending')->params)->toBe(['days' => 7])
            ->and(taskRule('absent')->title)->toBe('Contact {aluno}');
    });
});

describe('reconciling', function () {
    it('opens one task for a phase ending, and closes it on its own once cloned', function () {
        onlyRule('phase_ending');
        $phase = phaseFor($this->student, '2026-09-20', 30); // ends 19/10

        expect(reconcileTeam())->toBe(['opened' => 1, 'closed' => 0])
            ->and(reconcileTeam())->toBe(['opened' => 0, 'closed' => 0]);

        $task = Task::query()->sole();

        expect($task->title)->toBe('Clone the phase of João Silva')
            ->and($task->description)->toBe('The phase Hipertrofia of João Silva ends on 19/10/2026. Clone it or create the next one.')
            ->and($task->only(['student_id', 'program_id', 'assignee_id']))->toBe(['student_id' => $this->student->id, 'program_id' => $phase->id, 'assignee_id' => $this->owner->id])
            ->and($task->priority)->toBe(TaskPriority::High)
            ->and($task->due_on->toDateString())->toBe('2026-10-18');

        app(RenewProgram::class)->handle($phase);

        expect(reconcileTeam())->toBe(['opened' => 0, 'closed' => 1])
            ->and($task->fresh()->status)->toBe(TaskStatus::Done)
            ->and($task->fresh()->resolved_automatically)->toBeTrue();

        $history = Activity::query()->forSubject($task)->oldest('id')->get()->map(fn (Activity $activity) => app(DescribeTaskActivity::class)->handle($activity))->filter()->values()->all();

        expect($history)->toBe(['Opened by the automation "Clone the phase of {aluno}"', 'Closed on its own: it was resolved']);
    });

    it('opens nothing new while the matter lasts after a task is done by hand, and again once it comes back', function () {
        onlyRule('without_phase');
        reconcileTeam();
        $task = Task::query()->sole();

        app(ChangeTaskStatus::class)->handle($this->owner, $task, TaskStatus::Done);
        reconcileTeam();

        expect(Task::count())->toBe(1);

        $phase = phaseFor($this->student, '2026-10-15', 30);
        reconcileTeam();
        $phase->delete();
        reconcileTeam();

        expect(Task::count())->toBe(2)
            ->and(Task::query()->open()->count())->toBe(1);
    });

    it('opens tasks for absent students, empty workouts and unmarked sessions', function () {
        TaskRule::query()->update(['enabled' => true]);
        taskRule('without_phase')->update(['enabled' => false]);
        taskRule('phase_ending')->update(['enabled' => false]);

        app(LogWorkoutSession::class)->handle($this->owner, $this->student, null, ['performedOn' => '2026-09-20', 'status' => 'done', 'items' => []]);
        $phase = phaseFor($this->student, '2026-10-01', 60);
        app(AddWorkout::class)->handle($phase, 'Superiores');
        Appointment::factory()->create(['team_id' => $this->team->id, 'personal_id' => $this->owner->id, 'student_id' => $this->student->id, 'starts_at' => '2026-10-14 07:00', 'ends_at' => '2026-10-14 08:00', 'status' => AppointmentStatus::Scheduled]);

        reconcileTeam();

        expect(Task::query()->orderBy('id')->pluck('title')->all())->toBe([
            'Contact João Silva',
            'Complete Superiores of João Silva',
            'Mark the attendance of João Silva',
        ])
            ->and(Task::query()->where('title', 'Contact João Silva')->sole()->description)->toContain('since 20/09/2026');
    });

    it('closes the right task when a workout gets an exercise or a session is marked', function () {
        onlyRule('workout_empty');
        $phase = phaseFor($this->student, '2026-10-01', 60);
        $workout = app(AddWorkout::class)->handle($phase, 'Superiores');
        reconcileTeam();

        app(AddWorkoutItem::class)->handle($workout, app(ExerciseCatalog::class)->find('api:barbell-squat'));

        expect(reconcileTeam($this->student))->toBe(['opened' => 0, 'closed' => 1]);
    });

    it('looks only at the student given, and never across teams', function () {
        onlyRule('without_phase');
        $other = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
        $stranger = User::factory()->create();
        Student::factory()->ownedBy($stranger)->create(['name' => 'De outro time']);

        expect(reconcileTeam($other))->toBe(['opened' => 1, 'closed' => 0])
            ->and(Task::query()->pluck('title')->all())->toBe(['Create a phase for Maria'])
            ->and(reconcileTeam())->toBe(['opened' => 1, 'closed' => 0])
            ->and(Task::withoutGlobalScopes()->where('title', 'like', '%De outro time%')->exists())->toBeFalse();
    });

    it('gives the tasks to a member, to no one, or to the personal only while in the team', function () {
        $colleague = User::factory()->create(['name' => 'Bruno Colega']);
        $this->team->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $rule = onlyRule('without_phase', ['assign_to' => TaskAssignTo::Member, 'assignee_id' => $colleague->id, 'due_in_days' => null]);

        reconcileTeam();

        expect(Task::query()->sole()->assignee_id)->toBe($colleague->id)
            ->and(Task::query()->sole()->due_on)->toBeNull();

        Task::query()->delete();
        $rule->matches()->delete();
        $rule->update(['assign_to' => TaskAssignTo::Nobody]);
        reconcileTeam();

        expect(Task::query()->sole()->assignee_id)->toBeNull();
    });

    it('does nothing for a rule that is off', function () {
        TaskRule::query()->update(['enabled' => false]);

        expect(reconcileTeam())->toBe(['opened' => 0, 'closed' => 0]);
    });
});

describe('running on its own', function () {
    it('reconciles a student when their data changes, and every team from the command', function () {
        config(['tasks.automations' => true]);
        onlyRule('without_phase');

        $this->artisan('tasks:reconcile')->expectsOutputToContain('1 task(s) opened')->assertSuccessful();
        $task = Task::query()->sole();

        phaseFor($this->student, '2026-10-15', 30);

        expect($task->fresh()->status)->toBe(TaskStatus::Done)
            ->and($task->fresh()->resolved_automatically)->toBeTrue();
    });

    it('works with no one signed in, as on the queue and the scheduler', function () {
        onlyRule('without_phase');
        $teamId = $this->team->id;
        auth()->logout();

        expect(app(ReconcileTaskRules::class)->handle($teamId))->toBe(['opened' => 1, 'closed' => 0]);

        $task = Task::withoutGlobalScopes()->sole();

        expect($task->team_id)->toBe($teamId)
            ->and(Activity::query()->forSubject($task)->first()->getProperty('rule'))->toBe('Create a phase for {aluno}');

        phaseFor($this->student->fresh(), '2026-10-15', 30);

        expect(app(ReconcileTaskRules::class)->handle($teamId))->toBe(['opened' => 0, 'closed' => 1]);
    });

    it('stays still while automations are off', function () {
        onlyRule('without_phase');
        reconcileTeam();

        phaseFor($this->student, '2026-10-15', 30);

        expect(Task::query()->open()->count())->toBe(1);
    });
});

describe('the automations page', function () {
    it('lets owners and admins switch, edit, add, delete and run the rules', function () {
        $phaseRule = taskRule('phase_ending');

        Livewire::test('pages::tasks.rules')
            ->assertSee(['Phase ends within 7 days, or already ended', 'Opens: Clone the phase of {aluno}'])
            ->call('toggle', taskRule('absent')->ulid)
            ->call('edit', $phaseRule->ulid)
            ->set('params.days', 10)
            ->set('title', 'Renovar {aluno}')
            ->set('hasDue', false)
            ->call('save')
            ->assertHasNoErrors()
            ->call('create')
            ->set('trigger', 'absent')
            ->assertSet('title', 'Contact {aluno}')
            ->set('params.days', 30)
            ->set('assignTo', 'member')
            ->call('save')
            ->assertHasErrors(['assigneeId' => 'required'])
            ->set('assignTo', 'none')
            ->call('save')
            ->assertHasNoErrors()
            ->call('runNow')
            ->assertDispatched('toast-show');

        expect(taskRule('absent')->enabled)->toBeTrue()
            ->and($phaseRule->fresh()->only(['params', 'title', 'due_in_days']))->toBe(['params' => ['days' => 10], 'title' => 'Renovar {aluno}', 'due_in_days' => null])
            ->and(TaskRule::query()->where('trigger', 'absent')->latest('id')->first()->params)->toBe(['days' => 30])
            ->and(TaskRule::count())->toBe(6);

        Livewire::test('pages::tasks.rules')->call('edit', $phaseRule->ulid)->call('delete');

        expect(TaskRule::count())->toBe(5);
    });

    it('shows the rules to members, read only', function () {
        $member = User::factory()->create();
        $this->team->members()->attach($member, ['role' => TeamRole::Member->value]);
        $member->switchTeam($this->team);
        $this->actingAs($member->fresh());

        Livewire::test('pages::tasks.rules')
            ->assertSeeHtml('data-test="rules-read-only"')
            ->assertDontSeeHtml('data-test="rule-toggle"')
            ->call('toggle', taskRule('absent')->ulid)
            ->assertForbidden();
    });

    it('marks automated tasks on the board and filters them', function () {
        onlyRule('without_phase');
        reconcileTeam();
        app(SaveTask::class)->handle($this->owner, ['title' => 'Manual', 'description' => 'x', 'priority' => 2]);

        Livewire::test('pages::tasks.index')
            ->assertSeeHtml('data-test="task-automated"')
            ->set('automatedOnly', true)
            ->assertSee('Create a phase for João Silva')
            ->assertDontSee('Manual');
    });
});
