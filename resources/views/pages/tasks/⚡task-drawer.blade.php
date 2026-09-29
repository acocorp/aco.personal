<?php

use App\Actions\Tasks\AddTaskComment;
use App\Actions\Tasks\AttachTaskFile;
use App\Actions\Tasks\ChangeTaskStatus;
use App\Actions\Tasks\DescribeTaskActivity;
use App\Actions\Tasks\RemoveTaskAttachment;
use App\Actions\Tasks\SaveTask;
use App\Enums\DurationUnit;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Program;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Models\Workout;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Spatie\Activitylog\Models\Activity;

/**
 * The drawer of one task: create it, edit it, move it, attach files, comment and
 * see its history. Rendered once per page that lists tasks (the board, a student's
 * follow-up), opened with the open-task event (a ulid) or new-task (optionally
 * about a student). Saving tells the page with tasks-changed.
 */
new class extends Component {
    use InteractsWithTeamPersonals, WithFileUploads;

    public const HISTORY = 30;

    public ?string $taskUlid = null;

    public string $title = '';

    public string $description = '';

    public string $status = 'todo';

    public int $priority = 2;

    public string $assigneeId = '';

    public string $dueOn = '';

    /** '' for no recurrence, or days, weeks or months. */
    public string $recurrenceUnit = '';

    public int $recurrenceEvery = 1;

    public ?int $studentId = null;

    public string $programId = '';

    public string $workoutId = '';

    public string $studentSearch = '';

    public string $comment = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    #[Computed]
    public function task(): ?Task
    {
        return $this->taskUlid
            ? Task::query()->with(['attachments.author:id,name', 'comments.author:id,name', 'author:id,name', 'completer:id,name', 'rule:id,title'])->where('ulid', $this->taskUlid)->first()
            : null;
    }

    #[Computed]
    public function linkedStudent(): ?Student
    {
        return $this->studentId ? Student::query()->find($this->studentId) : null;
    }

    /**
     * Students to link, by name: the first ones before anything is typed.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function studentOptions(): Collection
    {
        $search = trim($this->studentSearch);

        return Student::query()->visibleTo(Auth::user())
            ->when($search !== '', fn ($query) => $query->whereLike('name', '%'.$search.'%'))
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'ulid', 'name']);
    }

    /**
     * @return Collection<int, Program>
     */
    #[Computed]
    public function phases(): Collection
    {
        return $this->linkedStudent?->programs()->get(['id', 'ulid', 'name', 'starts_on', 'ends_on']) ?? collect();
    }

    /**
     * @return Collection<int, Workout>
     */
    #[Computed]
    public function workouts(): Collection
    {
        return $this->programId !== '' ? ($this->phases->firstWhere('id', (int) $this->programId)?->workouts()->get() ?? collect()) : collect();
    }

    /**
     * @return Collection<int, array{key: string, at: \Carbon\CarbonInterface, author: string|null, text: string}>
     */
    #[Computed]
    public function history(): Collection
    {
        if ($this->task === null) {
            return collect();
        }

        return Activity::query()->forSubject($this->task)->with('causer')->latest()->latest('id')->limit(self::HISTORY)->get()
            ->map(fn (Activity $activity) => [
                'key' => 'activity-'.$activity->id,
                'at' => $activity->created_at,
                'author' => $activity->causer instanceof User ? $activity->causer->name : null,
                'text' => app(DescribeTaskActivity::class)->handle($activity),
            ])
            ->filter(fn (array $event) => $event['text'] !== '')
            ->values();
    }

    #[On('open-task')]
    public function open(string $ulid): void
    {
        $task = Task::query()->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('view', $task);

        $this->taskUlid = $task->ulid;
        $this->fillFrom($task);

        Flux::modal('task')->show();
    }

    /**
     * A new task, about a student when opened from one.
     */
    #[On('new-task')]
    public function create(?string $student = null): void
    {
        Gate::authorize('create', Task::class);

        $this->taskUlid = null;
        $this->reset('title', 'description', 'status', 'priority', 'assigneeId', 'dueOn', 'recurrenceUnit', 'recurrenceEvery', 'studentId', 'programId', 'workoutId', 'studentSearch', 'comment', 'uploads');
        $this->studentId = $student ? Student::query()->where('ulid', $student)->value('id') : null;
        $this->resetValidation();
        $this->forget();

        Flux::modal('task')->show();
    }

    public function pickStudent(int $id): void
    {
        abort_unless($this->studentOptions->contains('id', $id), 404);

        $this->studentId = $id;
        $this->reset('programId', 'workoutId', 'studentSearch');
        $this->forget();
    }

    public function clearStudent(): void
    {
        $this->reset('studentId', 'programId', 'workoutId');
        $this->forget();
    }

    public function updatedProgramId(): void
    {
        $this->workoutId = '';
        unset($this->workouts);
    }

    public function save(SaveTask $save): void
    {
        $task = $this->task;
        Gate::authorize($task ? 'update' : 'create', $task ?? Task::class);

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'assigneeId' => ['nullable', 'integer'],
            'dueOn' => ['nullable', 'date'],
            'recurrenceUnit' => ['nullable', Rule::enum(DurationUnit::class)],
            'recurrenceEvery' => [Rule::excludeIf($this->recurrenceUnit === ''), 'required', 'integer', 'min:1', 'max:365'],
        ], [
            'title.required' => __('Give the task a title.'),
            'description.required' => __('Say what has to be done.'),
        ]);

        $saved = $save->handle(Auth::user(), [
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'priority' => $this->priority,
            'assigneeId' => $this->assigneeId !== '' ? (int) $this->assigneeId : null,
            'dueOn' => $this->dueOn ?: null,
            'recurrenceUnit' => $this->recurrenceUnit ?: null,
            'recurrenceEvery' => $this->recurrenceEvery,
            'studentId' => $this->studentId,
            'programId' => $this->programId !== '' ? (int) $this->programId : null,
            'workoutId' => $this->workoutId !== '' ? (int) $this->workoutId : null,
        ], $task);

        $this->taskUlid = $saved->ulid;
        $this->fillFrom($saved->fresh() ?? $saved);

        Flux::toast(variant: 'success', text: $task ? __('Task saved.') : __('Task created. Add files or a comment if you like.'));
        $this->dispatch('tasks-changed');
    }

    public function toggleDone(ChangeTaskStatus $change): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        Gate::authorize('update', $task);

        $next = $change->handle(Auth::user(), $task, $task->isDone() ? TaskStatus::Todo : TaskStatus::Done);
        $this->fillFrom($task->fresh() ?? $task);

        Flux::toast(variant: 'success', text: match (true) {
            $next?->due_on !== null => __('Done. The next one is due :date.', ['date' => $next->due_on->format('d/m/Y')]),
            $next !== null => __('Done. The next one is in To do.'),
            $task->isDone() => __('Task done.'),
            default => __('Task reopened.'),
        });
        $this->dispatch('tasks-changed');
    }

    public function delete(): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        Gate::authorize('delete', $task);

        $task->delete();

        $this->taskUlid = null;
        $this->forget();

        Flux::modal('task')->close();
        Flux::toast(variant: 'success', text: __('Task deleted.'));
        $this->dispatch('tasks-changed');
    }

    public function addComment(AddTaskComment $add): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        Gate::authorize('update', $task);

        $this->validate(['comment' => ['required', 'string', 'max:5000']], ['comment.required' => __('Write the comment first.')]);

        $add->handle(Auth::user(), $task, $this->comment);

        $this->reset('comment');
        $this->forget();
        $this->dispatch('tasks-changed');
    }

    /**
     * Files attach as soon as they are picked.
     */
    public function updatedUploads(): void
    {
        $attach = app(AttachTaskFile::class);
        $task = $this->task;
        abort_if($task === null, 404);
        Gate::authorize('update', $task);

        $this->validate([
            'uploads' => ['array', 'max:10'],
            'uploads.*' => ['file', 'max:'.TaskAttachment::MAX_KB, 'extensions:'.implode(',', TaskAttachment::EXTENSIONS)],
        ], [
            'uploads.*.max' => __('Each file can have up to 10 MB.'),
            'uploads.*.extensions' => __('Send pictures, PDFs or office documents.'),
        ]);

        foreach ($this->uploads as $file) {
            $attach->handle(Auth::user(), $task, $file);
        }

        $this->reset('uploads');
        $this->forget();
        $this->dispatch('tasks-changed');
    }

    public function removeAttachment(string $ulid, RemoveTaskAttachment $remove): void
    {
        $task = $this->task;
        abort_if($task === null, 404);
        Gate::authorize('update', $task);

        $attachment = $task->attachments()->where('ulid', $ulid)->firstOrFail();
        $remove->handle(Auth::user(), $attachment);

        $this->forget();
        $this->dispatch('tasks-changed');
    }

    private function fillFrom(Task $task): void
    {
        $this->title = $task->title;
        $this->description = $task->description;
        $this->status = $task->status->value;
        $this->priority = $task->priority->value;
        $this->assigneeId = (string) ($task->assignee_id ?? '');
        $this->dueOn = (string) $task->due_on?->toDateString();
        $this->recurrenceUnit = (string) $task->recurrence_unit?->value;
        $this->recurrenceEvery = $task->recurrence_every ?? 1;
        $this->studentId = $task->student_id;
        $this->programId = (string) ($task->program_id ?? '');
        $this->workoutId = (string) ($task->workout_id ?? '');
        $this->reset('studentSearch', 'comment', 'uploads');
        $this->resetValidation();
        $this->forget();
    }

    private function forget(): void
    {
        unset($this->task, $this->linkedStudent, $this->studentOptions, $this->phases, $this->workouts, $this->history);
    }
}; ?>

<div>
    <x-kronofit.drawer name="task" size="lg">
        <x-slot:heading>
            @if ($task = $this->task)
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-ink" data-test="task-drawer-title">{{ $task->title }}</h2>
                    <x-kronofit.badge :tone="$task->status->tone()">{{ $task->status->label() }}</x-kronofit.badge>
                </div>
                <p class="mt-0.5 text-xs text-ink-subtle">
                    <x-kronofit.meta :items="[
                        match (true) {
                            $task->task_rule_id !== null => __('Opened by an automation on :date', ['date' => $task->created_at->format('d/m/Y')]),
                            $task->author !== null => __('Created by :name on :date', ['name' => $task->author->name, 'date' => $task->created_at->format('d/m/Y')]),
                            default => __('Created on :date', ['date' => $task->created_at->format('d/m/Y')]),
                        },
                        match (true) {
                            ! $task->isDone() || $task->completed_at === null => null,
                            $task->resolved_automatically => __('Resolved on its own on :date', ['date' => $task->completed_at->format('d/m/Y')]),
                            $task->completer !== null => __('Done by :name on :date', ['name' => $task->completer->name, 'date' => $task->completed_at->format('d/m/Y')]),
                            default => __('Done on :date', ['date' => $task->completed_at->format('d/m/Y')]),
                        },
                    ]" />
                </p>
            @else
                <h2 class="text-base font-semibold text-ink">{{ __('New task') }}</h2>
            @endif
        </x-slot:heading>

        <div class="space-y-8">
            <form id="task-form" wire:submit="save" class="space-y-5" data-test="task-form">
                <flux:input wire:model="title" :label="__('Title')" :placeholder="__('e.g., Call João about the new phase')" required data-test="task-title" />
                <flux:textarea wire:model="description" :label="__('Description')" rows="4" :placeholder="__('What has to be done, and anything that helps to do it.')" required data-test="task-description" />

                <flux:field data-test="task-student-field">
                    <flux:label :badge="__('Optional')">{{ __('Student') }}</flux:label>
                    @if ($student = $this->linkedStudent)
                        <div class="space-y-3 rounded-lg bg-surface-2 p-3" data-test="task-link">
                            <div class="flex items-center justify-between gap-3">
                                <span class="inline-flex min-w-0 items-center gap-2">
                                    <flux:avatar :name="$student->name" size="xs" />
                                    <span class="truncate text-sm font-medium text-ink">{{ $student->name }}</span>
                                </span>
                                <flux:button size="sm" variant="ghost" wire:click="clearStudent" data-test="task-link-clear">{{ __('Change') }}</flux:button>
                            </div>
                            @if ($this->phases->isNotEmpty())
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <flux:select wire:model.live="programId" size="sm" :label="__('Phase')" data-test="task-link-phase">
                                        <flux:select.option value="">{{ __('No phase') }}</flux:select.option>
                                        @foreach ($this->phases as $phase)
                                            <flux:select.option :value="(string) $phase->id">{{ $phase->name }} · {{ $phase->starts_on->format('d/m') }}–{{ $phase->ends_on->format('d/m/Y') }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    @if ($programId !== '' && $this->workouts->isNotEmpty())
                                        <flux:select wire:model="workoutId" size="sm" :label="__('Workout')" data-test="task-link-workout">
                                            <flux:select.option value="">{{ __('No workout') }}</flux:select.option>
                                            @foreach ($this->workouts as $workout)
                                                <flux:select.option :value="(string) $workout->id">{{ $workout->title() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @endif
                                </div>
                            @else
                                <p class="text-xs text-ink-subtle">{{ __(':name has no phase yet.', ['name' => $student->name]) }}</p>
                            @endif
                        </div>
                    @else
                        {{-- The list opens on focus, with the first students before anything is typed. --}}
                        <div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false" x-on:focusin="open = true">
                            <x-kronofit.search wire:model.live.debounce.250ms="studentSearch" size="sm" :placeholder="__('Search student')" data-test="task-link-search" />
                            <div x-show="open" x-cloak class="mt-1" data-test="task-link-options">
                                @if ($this->studentOptions->isNotEmpty())
                                    <x-kronofit.rows>
                                        @foreach ($this->studentOptions as $option)
                                            <x-kronofit.row dense :action="'pickStudent('.$option->id.')'" wire:key="task-link-{{ $option->ulid }}" data-test="task-link-option">{{ $option->name }}</x-kronofit.row>
                                        @endforeach
                                    </x-kronofit.rows>
                                @else
                                    <p class="px-1 text-sm text-ink-subtle">{{ __('No student found.') }}</p>
                                @endif
                            </div>
                        </div>
                    @endif
                    <flux:error name="studentId" />
                </flux:field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="status" :label="__('Status')" data-test="task-status">
                        @foreach (App\Enums\TaskStatus::cases() as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="priority" :label="__('Priority')" data-test="task-priority-field">
                        @foreach (App\Enums\TaskPriority::cases() as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="assigneeId" :label="__('Assigned to')" data-test="task-assignee-field">
                        <flux:select.option value="">{{ __('No one') }}</flux:select.option>
                        @foreach ($this->personals as $member)
                            <flux:select.option :value="(string) $member->id">{{ $member->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="dueOn" type="date" :label="__('Due date')" data-test="task-due-field" />
                </div>

                <flux:field>
                    <flux:label>{{ __('Repeats') }}</flux:label>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:select wire:model.live="recurrenceUnit" class="w-auto! min-w-44" :aria-label="__('Repeats')" data-test="task-recurrence">
                            <flux:select.option value="">{{ __('Does not repeat') }}</flux:select.option>
                            <flux:select.option value="days">{{ __('Every N days') }}</flux:select.option>
                            <flux:select.option value="weeks">{{ __('Every N weeks') }}</flux:select.option>
                            <flux:select.option value="months">{{ __('Every N months') }}</flux:select.option>
                        </flux:select>
                        @if ($recurrenceUnit !== '')
                            <x-kronofit.stepper wire:model="recurrenceEvery" :label="__('Every')" :min="1" :max="365" />
                        @endif
                    </div>
                    @if ($recurrenceUnit !== '')
                        <flux:description>{{ __('When it is done, the next one opens, due that long after this one.') }}</flux:description>
                    @endif
                    <flux:error name="recurrenceEvery" />
                </flux:field>

            </form>

            @if ($task = $this->task)
                <x-kronofit.section :title="__('Files')" :count="$task->attachments->count() ?: null">
                    @if ($task->attachments->isNotEmpty())
                        <x-kronofit.rows data-test="task-attachments">
                            @foreach ($task->attachments as $attachment)
                                <x-kronofit.row dense wire:key="attachment-{{ $attachment->ulid }}" data-test="task-attachment">
                                    <x-slot:leading><flux:icon.document variant="outline" class="size-5 text-ink-subtle" /></x-slot:leading>
                                    <a href="{{ route('tasks.attachments.show', ['task' => $task, 'attachment' => $attachment]) }}" class="truncate hover:underline focus-ring" download>{{ $attachment->name }}</a>
                                    <x-slot:meta><x-kronofit.meta :items="[$attachment->sizeLabel(), $attachment->author?->name, $attachment->created_at->format('d/m/Y')]" /></x-slot:meta>
                                    <x-slot:trailing>
                                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="removeAttachment('{{ $attachment->ulid }}')" wire:kf-confirm="{{ __('Remove :name?', ['name' => $attachment->name]) }}" data-confirm-label="{{ __('Remove') }}" :aria-label="__('Remove :name', ['name' => $attachment->name])" data-test="task-attachment-remove" />
                                    </x-slot:trailing>
                                </x-kronofit.row>
                            @endforeach
                        </x-kronofit.rows>
                    @endif
                    <label class="mt-2 flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed border-line px-3 py-3 text-sm text-ink-muted transition-colors hover:bg-hover focus-within:outline-2 focus-within:outline-focus" data-test="task-upload">
                        <flux:icon.paper-clip variant="micro" class="size-4" />
                        <span wire:loading.remove wire:target="uploads">{{ __('Attach files') }} <span class="text-ink-subtle">· {{ __('pictures, PDFs, documents, up to 10 MB') }}</span></span>
                        <span wire:loading wire:target="uploads">{{ __('Sending...') }}</span>
                        <input type="file" wire:model="uploads" multiple class="sr-only" accept="{{ collect(App\Models\TaskAttachment::EXTENSIONS)->map(fn ($extension) => '.'.$extension)->implode(',') }}" />
                    </label>
                    <flux:error name="uploads" />
                </x-kronofit.section>

                <x-kronofit.section :title="__('Comments')" :count="$task->comments->count() ?: null">
                    @if ($task->comments->isNotEmpty())
                        <ol class="space-y-4" data-test="task-comments">
                            @foreach ($task->comments as $item)
                                <li class="flex gap-3" wire:key="comment-{{ $item->id }}">
                                    <flux:avatar :name="$item->author?->name ?? '?'" :initials="$item->author?->initials()" size="xs" class="mt-0.5 shrink-0" />
                                    <div class="min-w-0">
                                        <p class="text-xs text-ink-subtle"><span class="font-medium text-ink">{{ $item->author?->name ?? __('Someone') }}</span> · {{ $item->created_at->format('d/m/Y H:i') }}</p>
                                        <p class="mt-0.5 text-sm whitespace-pre-line text-ink">{{ $item->body }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    <form wire:submit="addComment" class="mt-3 space-y-2">
                        <flux:textarea wire:model="comment" rows="2" :aria-label="__('Comment')" :placeholder="__('Write a comment...')" data-test="task-comment" />
                        <div class="flex justify-end">
                            <flux:button size="sm" type="submit" data-test="task-comment-send">{{ __('Comment') }}</flux:button>
                        </div>
                    </form>
                </x-kronofit.section>

                @if ($this->history->isNotEmpty())
                    <x-kronofit.section :title="__('History')">
                        <ol class="space-y-2 text-sm" data-test="task-history">
                            @foreach ($this->history as $event)
                                <li class="flex gap-2" wire:key="{{ $event['key'] }}">
                                    <span class="w-24 shrink-0 text-xs tabular-nums text-ink-subtle">{{ $event['at']->format('d/m H:i') }}</span>
                                    <span class="text-ink-muted">@if ($event['author'])<span class="text-ink">{{ $event['author'] }}</span> · @endif{{ $event['text'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </x-kronofit.section>
                @endif
            @endif
        </div>

        <x-slot:footer>
            @if ($task = $this->task)
                <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete" wire:kf-confirm="{{ __('Delete the task :name?', ['name' => $task->title]) }}" data-confirm-body="{{ __('Its comments and files go with it.') }}" data-confirm-label="{{ __('Delete') }}" data-test="task-delete">{{ __('Delete') }}</flux:button>
                <flux:spacer />
                <flux:button size="sm" :icon="$task->isDone() ? 'arrow-uturn-left' : 'check'" wire:click="toggleDone" data-test="task-toggle">{{ $task->isDone() ? __('Reopen') : __('Mark task as done') }}</flux:button>
            @else
                <flux:spacer />
            @endif
            <flux:button size="sm" variant="primary" type="submit" form="task-form" data-test="task-save">{{ $this->task ? __('Save') : __('Create task') }}</flux:button>
        </x-slot:footer>
    </x-kronofit.drawer>
</div>
