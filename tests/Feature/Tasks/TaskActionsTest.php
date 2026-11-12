<?php

use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\CreateProgram;
use App\Actions\Tasks\AddTaskComment;
use App\Actions\Tasks\AttachTaskFile;
use App\Actions\Tasks\ChangeTaskStatus;
use App\Actions\Tasks\DescribeTaskActivity;
use App\Actions\Tasks\MoveTask;
use App\Actions\Tasks\SaveTask;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeKronofitGymApi();
    Storage::fake(TaskAttachment::DISK);
    $this->travelTo(Carbon::parse('2026-10-15 09:00'));
    $this->actingAs($this->owner = User::factory()->create(['name' => 'Ana Personal']));
    $this->student = Student::factory()->ownedBy($this->owner)->create(['name' => 'João Silva']);
});

/**
 * @param  array<string, mixed>  $data
 */
function saveTask(array $data = [], ?Task $task = null, ?User $actor = null): Task
{
    return app(SaveTask::class)->handle($actor ?? test()->owner, [
        'title' => 'Ligar para o João',
        'description' => 'Perguntar como foi a semana.',
        'priority' => TaskPriority::Normal->value,
        ...$data,
    ], $task);
}

function taskTeammate(User $owner): User
{
    $member = User::factory()->create(['name' => 'Bruno Colega']);
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

describe('saving', function () {
    it('creates a task at the end of its column, and a workout brings its phase and student', function () {
        $first = saveTask();
        $program = app(CreateProgram::class)->handle($this->student, ['name' => 'Hipertrofia', 'startsOn' => '2026-10-01', 'validity' => 'days', 'days' => 30]);
        $workout = app(AddWorkout::class)->handle($program, 'Superiores');

        $second = saveTask(['title' => 'Revisar o treino', 'workoutId' => $workout->id, 'assigneeId' => $this->owner->id, 'dueOn' => '2026-10-20']);

        expect($first->position)->toBe(1)
            ->and($second->position)->toBe(2)
            ->and($second->status)->toBe(TaskStatus::Todo)
            ->and($second->created_by)->toBe($this->owner->id)
            ->and($second->only(['student_id', 'program_id', 'workout_id']))->toBe(['student_id' => $this->student->id, 'program_id' => $program->id, 'workout_id' => $workout->id])
            ->and(Task::query()->about($this->student)->pluck('id')->all())->toBe([$second->id]);
    });

    it('refuses links and assignees from outside the team', function () {
        $stranger = User::factory()->create();
        $foreign = Student::factory()->ownedBy($stranger)->create();

        expect(fn () => saveTask(['studentId' => $foreign->id]))->toThrow(ValidationException::class)
            ->and(fn () => saveTask(['assigneeId' => $stranger->id]))->toThrow(ValidationException::class)
            ->and(Task::count())->toBe(0);
    });

    it('keeps the description and comments encrypted, and out of the history', function () {
        $task = saveTask(['description' => 'Joelho doendo no agachamento.']);
        app(AddTaskComment::class)->handle($this->owner, $task, 'Laudo chega sexta.');

        expect(DB::table('tasks')->value('description'))->not->toContain('Joelho')
            ->and(DB::table('task_comments')->value('body'))->not->toContain('Laudo')
            ->and($task->fresh()->description)->toBe('Joelho doendo no agachamento.')
            ->and(Activity::query()->get()->toJson())->not->toContain('Joelho')->not->toContain('Laudo');
    });
});

describe('moving', function () {
    it('drops a task in a column at a position, and done records who and when', function () {
        $a = saveTask(['title' => 'A']);
        $b = saveTask(['title' => 'B']);
        $c = saveTask(['title' => 'C', 'status' => TaskStatus::Doing->value]);

        app(MoveTask::class)->handle($this->owner, $c, TaskStatus::Todo, 0);

        expect(Task::query()->where('status', TaskStatus::Todo)->orderBy('position')->pluck('title')->all())->toBe(['C', 'A', 'B']);

        app(MoveTask::class)->handle($this->owner, $a, TaskStatus::Done, 3);

        expect($a->fresh()->status)->toBe(TaskStatus::Done)
            ->and($a->fresh()->completed_by)->toBe($this->owner->id)
            ->and($a->fresh()->completed_at->toDateString())->toBe('2026-10-15');

        app(ChangeTaskStatus::class)->handle($this->owner, $a->fresh(), TaskStatus::Doing);

        expect($a->fresh()->completed_at)->toBeNull()
            ->and($a->fresh()->completed_by)->toBeNull();
    });

    it('brings a recurring task back once, due the interval after its due date or after today', function () {
        $weekly = saveTask(['title' => 'Conferir fichas', 'dueOn' => '2026-10-10', 'recurrenceUnit' => 'weeks', 'recurrenceEvery' => 2]);
        $monthly = saveTask(['title' => 'Revisar pagamentos', 'recurrenceUnit' => 'months', 'recurrenceEvery' => 1]);

        $next = app(ChangeTaskStatus::class)->handle($this->owner, $weekly, TaskStatus::Done);
        $fromToday = app(ChangeTaskStatus::class)->handle($this->owner, $monthly, TaskStatus::Done);

        expect($next->title)->toBe('Conferir fichas')
            ->and($next->status)->toBe(TaskStatus::Todo)
            ->and($next->due_on->toDateString())->toBe('2026-10-24')
            ->and($next->recurred_from_id)->toBe($weekly->id)
            ->and($next->recurrenceLabel())->toBe('Every 2 weeks')
            ->and($fromToday->due_on->toDateString())->toBe('2026-11-15');

        app(ChangeTaskStatus::class)->handle($this->owner, $weekly->fresh(), TaskStatus::Todo);
        $again = app(ChangeTaskStatus::class)->handle($this->owner, $weekly->fresh(), TaskStatus::Done);

        expect($again)->toBeNull()
            ->and(Task::query()->where('title', 'Conferir fichas')->count())->toBe(2);
    });

    it('tells its history in words', function () {
        $colleague = taskTeammate($this->owner);
        $task = saveTask();
        saveTask(['assigneeId' => $colleague->id, 'dueOn' => '2026-10-20', 'priority' => TaskPriority::Urgent->value, 'status' => 'doing'], $task);

        $lines = Activity::query()->forSubject($task)->oldest('id')->get()->map(fn (Activity $activity) => app(DescribeTaskActivity::class)->handle($activity))->all();

        expect($lines[0])->toBe('Created the task')
            ->and(implode(' · ', array_slice($lines, 1)))->toContain('Assigned to Bruno Colega')->toContain('Due 20/10/2026')->toContain('Priority: Urgent')->toContain('Moved to Doing');
    });
});

describe('files', function () {
    it('keeps a file encrypted and hands it only to the team, as a download', function () {
        $task = saveTask();
        $attachment = app(AttachTaskFile::class)->handle($this->owner, $task, UploadedFile::fake()->createWithContent('exame.pdf', '%PDF-1.4 laudo'));

        expect(Storage::disk(TaskAttachment::DISK)->get($attachment->path))->not->toContain('laudo')
            ->and($attachment->contents())->toBe('%PDF-1.4 laudo');

        $url = route('tasks.attachments.show', ['current_team' => $this->owner->currentTeam->slug, 'task' => $task, 'attachment' => $attachment]);

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=exame.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($this->get($url)->getContent())->toBe('%PDF-1.4 laudo');

        $this->actingAs(User::factory()->create());
        $this->get(route('tasks.attachments.show', ['current_team' => auth()->user()->currentTeam->slug, 'task' => $task->ulid, 'attachment' => $attachment->ulid]))->assertNotFound();
    });

    it('takes the files along when the task is deleted', function () {
        $task = saveTask();
        $attachment = app(AttachTaskFile::class)->handle($this->owner, $task, UploadedFile::fake()->create('foto.jpg', 20, 'image/jpeg'));

        $task->delete();

        expect(Storage::disk(TaskAttachment::DISK)->exists($attachment->path))->toBeFalse()
            ->and(TaskAttachment::count())->toBe(0);
    });
});

describe('tenancy', function () {
    it('never shows another team\'s tasks', function () {
        $task = saveTask();

        $this->actingAs(User::factory()->create());

        expect(Task::query()->find($task->id))->toBeNull();
    });

    it('lets every member of the team handle every task', function () {
        $task = saveTask();
        $colleague = taskTeammate($this->owner);

        expect($colleague->can('view', $task))->toBeTrue()
            ->and($colleague->can('update', $task))->toBeTrue()
            ->and($colleague->can('delete', $task))->toBeTrue()
            ->and(User::factory()->create()->can('view', $task))->toBeFalse();
    });
});
