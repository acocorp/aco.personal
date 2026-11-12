<?php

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
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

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
function boardTask(string $title, array $data = []): Task
{
    return app(SaveTask::class)->handle(test()->owner, [
        'title' => $title,
        'description' => 'Detalhes.',
        'priority' => TaskPriority::Normal->value,
        ...$data,
    ]);
}

function tasksPage(array $query = [])
{
    return Livewire::withQueryParams($query)->test('pages::tasks.index');
}

describe('the board', function () {
    it('shows the three columns, and dragging moves a task between them', function () {
        $call = boardTask('Ligar para o João', ['studentId' => test()->student->id, 'dueOn' => '2026-10-14', 'priority' => TaskPriority::Urgent->value]);
        boardTask('Comprar anilhas', ['status' => 'doing']);

        $page = tasksPage()
            ->assertSeeHtml('data-test="task-column-todo"')
            ->assertSeeHtml('data-test="task-column-doing"')
            ->assertSeeHtml('data-test="task-column-done"')
            ->assertSee(['Ligar para o João', 'João Silva', 'Urgent', 'Yesterday'])
            ->call('moveTask', $call->id, 0, 'doing');

        expect($call->fresh()->status)->toBe(TaskStatus::Doing)
            ->and(Task::query()->where('status', TaskStatus::Doing)->orderBy('position')->pluck('title')->all())->toBe(['Ligar para o João', 'Comprar anilhas']);

        $page->call('setStatus', $call->ulid, 'done');

        expect($call->fresh()->status)->toBe(TaskStatus::Done);
    });

    it('lists open tasks by when they are due, the most urgent first', function () {
        boardTask('Atrasada', ['dueOn' => '2026-10-10']);
        boardTask('Hoje normal', ['dueOn' => '2026-10-15']);
        boardTask('Hoje urgente', ['dueOn' => '2026-10-15', 'priority' => TaskPriority::Urgent->value]);
        boardTask('Semana que vem', ['dueOn' => '2026-10-20']);
        boardTask('Sem data');
        boardTask('Feita', ['status' => 'done']);

        tasksPage(['visao' => 'lista'])
            ->assertSeeInOrder(['Overdue', 'Atrasada', 'Today', 'Hoje urgente', 'Hoje normal', 'Next 7 days', 'Semana que vem', 'No due date', 'Sem data'])
            ->assertDontSee('Feita')
            ->call('toggleDone', Task::query()->where('title', 'Sem data')->value('ulid'))
            ->set('showDone', true)
            ->assertSeeInOrder(['Done', 'Sem data']);

        expect(Task::query()->where('title', 'Sem data')->first()->status)->toBe(TaskStatus::Done);
    });

    it('filters by who does it, overdue and student', function () {
        $colleague = User::factory()->create(['name' => 'Bruno Colega']);
        $this->owner->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        boardTask('Minha', ['assigneeId' => $this->owner->id]);
        boardTask('Do Bruno', ['assigneeId' => $colleague->id, 'dueOn' => '2026-10-01']);
        boardTask('Do João', ['studentId' => $this->student->id]);

        tasksPage(['responsavel' => 'eu'])->assertSee('Minha')->assertDontSee('Do Bruno');
        tasksPage(['atrasadas' => '1'])->assertSee('Do Bruno')->assertDontSee('Minha');
        tasksPage(['aluno' => $this->student->ulid])->assertSee('Do João')->assertDontSee('Minha')->assertSeeHtml('data-test="task-student-filter"');
        tasksPage(['busca' => 'bruno'])->assertSee('Do Bruno')->assertDontSee('Do João');
    });

    it('is in the menu, with your open tasks counted', function () {
        boardTask('Minha', ['assigneeId' => $this->owner->id]);
        boardTask('Outra minha', ['assigneeId' => $this->owner->id, 'status' => 'done']);

        $this->get(route('tasks.index', ['current_team' => $this->owner->currentTeam->slug]))
            ->assertOk()
            ->assertSeeHtml('data-test="nav-tasks"')
            ->assertSee('Minha');

        expect(Task::query()->open()->where('assignee_id', $this->owner->id)->count())->toBe(1);
    });
});

describe('the drawer', function () {
    it('needs a title and a description, and creates the task about a student', function () {
        Livewire::test('pages::tasks.task-drawer')
            ->call('create', $this->student->ulid)
            ->assertSee('João Silva')
            ->call('save')
            ->assertHasErrors(['title' => 'required', 'description' => 'required'])
            ->set('title', 'Pedir o laudo')
            ->set('description', 'Do ortopedista, sobre o joelho.')
            ->set('priority', TaskPriority::High->value)
            ->set('assigneeId', (string) $this->owner->id)
            ->set('dueOn', '2026-10-17')
            ->set('recurrenceUnit', 'weeks')
            ->set('recurrenceEvery', 1)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('tasks-changed')
            ->assertSeeHtml('data-test="task-upload"');

        $task = Task::query()->sole();

        expect($task->only(['title', 'student_id', 'assignee_id']))->toBe(['title' => 'Pedir o laudo', 'student_id' => $this->student->id, 'assignee_id' => $this->owner->id])
            ->and($task->priority)->toBe(TaskPriority::High)
            ->and($task->due_on->toDateString())->toBe('2026-10-17')
            ->and($task->recurrenceLabel())->toBe('Every week');
    });

    it('offers students to link before anything is typed, then the phases', function () {
        Student::factory()->ownedBy($this->owner)->create(['name' => 'Ana Beatriz']);

        Livewire::test('pages::tasks.task-drawer')
            ->call('create')
            ->assertSeeHtml('data-test="task-student-field"')
            ->assertSeeInOrder(['Ana Beatriz', 'Silva'])
            ->call('pickStudent', $this->student->id)
            ->assertSeeHtml('data-test="task-link"')
            ->assertSee('João Silva has no phase yet.');
    });

    it('links a student by search, and edits, comments, attaches, completes and deletes', function () {
        // Livewire drops temporary uploads older than a day by the clock, so no time travel here.
        $this->travelBack();
        $task = boardTask('Ligar');

        $drawer = Livewire::test('pages::tasks.task-drawer')
            ->call('open', $task->ulid)
            ->set('studentSearch', 'joão')
            ->assertSee('João Silva')
            ->call('pickStudent', $this->student->id)
            ->set('title', 'Ligar para o João')
            ->call('save')
            ->assertHasNoErrors()
            ->set('comment', 'Não atendeu, tento amanhã.')
            ->call('addComment')
            ->assertSee('Não atendeu, tento amanhã.')
            ->set('uploads', [UploadedFile::fake()->create('ficha.pdf', 50, 'application/pdf')])
            ->assertHasNoErrors()
            ->assertSee('ficha.pdf')
            ->set('uploads', [UploadedFile::fake()->create('script.exe', 5)])
            ->assertHasErrors('uploads.0')
            ->call('toggleDone')
            ->assertSee('Commented');

        expect($task->fresh()->only(['title', 'student_id']))->toBe(['title' => 'Ligar para o João', 'student_id' => $this->student->id])
            ->and($task->fresh()->status)->toBe(TaskStatus::Done)
            ->and($task->comments()->count())->toBe(1)
            ->and($task->attachments()->pluck('name')->all())->toBe(['ficha.pdf']);

        $drawer->call('delete');

        expect(Task::count())->toBe(0)
            ->and(TaskAttachment::count())->toBe(0);
    });
});

describe('the student', function () {
    it('shows their open tasks in the follow-up, and starts a new one about them', function () {
        boardTask('Ligar para o João', ['studentId' => $this->student->id]);
        boardTask('Já feita', ['studentId' => $this->student->id, 'status' => 'done']);
        boardTask('De outro assunto');

        Livewire::test('pages::students.tasks-panel', ['student' => $this->student])
            ->assertSee('Ligar para o João')
            ->assertDontSee('Já feita')
            ->assertDontSee('De outro assunto')
            ->assertSeeHtml('data-test="student-task-new"');

        $this->get(route('students.show', ['current_team' => $this->owner->currentTeam->slug, 'student' => $this->student->ulid]))
            ->assertOk()
            ->assertSeeHtml('data-test="student-tasks"');
    });
});
