<?php

use App\Actions\Tasks\ChangeTaskStatus;
use App\Actions\Tasks\MoveTask;
use App\Enums\TaskStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use App\Models\Task;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The team's tasks, as a board (To do · Doing · Done, dragged between columns) or
 * as a list by due date. Filters by who does it, overdue and student. A task opens
 * in tasks.task-drawer, where it is created and edited.
 */
new class extends Component {
    use InteractsWithTeamPersonals;

    /** Done tasks shown at first, the latest done first. */
    public const DONE_SHOWN = 20;

    #[Url(as: 'visao', keep: true)]
    public string $view = 'quadro';

    #[Url(as: 'busca')]
    public string $search = '';

    /** '' everyone, 'eu' me, 'ninguem' unassigned, or a member's id. */
    #[Url(as: 'responsavel')]
    public string $assignee = '';

    #[Url(as: 'atrasadas')]
    public bool $overdueOnly = false;

    #[Url(as: 'aluno')]
    public string $studentUlid = '';

    #[Url(as: 'concluidas')]
    public bool $showDone = false;

    #[Url(as: 'automaticas')]
    public bool $automatedOnly = false;

    public int $doneLimit = self::DONE_SHOWN;

    public function mount(): void
    {
        Gate::authorize('viewAny', Task::class);

        $this->view = in_array($this->view, ['quadro', 'lista'], true) ? $this->view : 'quadro';
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentUlid !== '' ? Student::query()->where('ulid', $this->studentUlid)->first() : null;
    }

    /**
     * Open tasks, in column order.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function open(): Collection
    {
        return $this->filtered()->open()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Done tasks, the latest first; one more than shown, to know if there are more.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function done(): Collection
    {
        return $this->filtered()
            ->where('status', TaskStatus::Done)
            ->latest('completed_at')
            ->latest('id')
            ->limit($this->doneLimit + 1)
            ->get();
    }

    /**
     * @return array<string, Collection<int, Task>>
     */
    #[Computed]
    public function columns(): array
    {
        return [
            TaskStatus::Todo->value => $this->open->where('status', TaskStatus::Todo)->values(),
            TaskStatus::Doing->value => $this->open->where('status', TaskStatus::Doing)->values(),
            TaskStatus::Done->value => $this->done->take($this->doneLimit)->values(),
        ];
    }

    /**
     * Open tasks by when they are due: overdue, today, the next 7 days, later and
     * without a date; the most urgent first in each.
     *
     * @return array<string, array{label: string, tasks: Collection<int, Task>}>
     */
    #[Computed]
    public function groups(): array
    {
        $today = now()->startOfDay();
        $week = $today->copy()->addDays(7);
        $sorted = $this->open->sortBy([
            fn (Task $a, Task $b) => $b->priority->value <=> $a->priority->value,
            fn (Task $a, Task $b) => [$a->due_on?->toDateString() ?? '9999', $a->position] <=> [$b->due_on?->toDateString() ?? '9999', $b->position],
        ]);

        $groups = [
            'overdue' => ['label' => __('Overdue'), 'tasks' => $sorted->filter(fn (Task $task) => $task->due_on?->lt($today))],
            'today' => ['label' => __('Today'), 'tasks' => $sorted->filter(fn (Task $task) => $task->due_on?->isSameDay($today))],
            'week' => ['label' => __('Next 7 days'), 'tasks' => $sorted->filter(fn (Task $task) => $task->due_on?->gt($today) && $task->due_on->lte($week))],
            'later' => ['label' => __('Later'), 'tasks' => $sorted->filter(fn (Task $task) => $task->due_on?->gt($week))],
            'none' => ['label' => __('No due date'), 'tasks' => $sorted->filter(fn (Task $task) => $task->due_on === null)],
        ];

        return array_filter($groups, fn (array $group) => $group['tasks']->isNotEmpty());
    }

    #[Computed]
    public function overdueCount(): int
    {
        return $this->filtered(overdue: false)->overdue()->count();
    }

    /**
     * From the board: the task dropped in a column (wire:sort:group-id) at a position.
     */
    public function moveTask(int $id, int $position, string $status, MoveTask $move): void
    {
        $task = Task::query()->findOrFail($id);
        Gate::authorize('update', $task);

        $next = $move->handle(Auth::user(), $task, TaskStatus::from($status), $position);
        $this->afterChange($next);
    }

    public function setStatus(string $ulid, string $status, ChangeTaskStatus $change): void
    {
        $task = Task::query()->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $task);

        $next = $change->handle(Auth::user(), $task, TaskStatus::from($status));
        $this->afterChange($next);
    }

    public function toggleDone(string $ulid, ChangeTaskStatus $change): void
    {
        $task = Task::query()->where('ulid', $ulid)->firstOrFail();

        $this->setStatus($ulid, $task->isDone() ? TaskStatus::Todo->value : TaskStatus::Done->value, $change);
    }

    public function showMoreDone(): void
    {
        $this->doneLimit += self::DONE_SHOWN;
    }

    public function clearStudent(): void
    {
        $this->studentUlid = '';
        $this->refreshTasks();
    }

    #[On('tasks-changed')]
    public function refreshTasks(): void
    {
        unset($this->open, $this->done, $this->columns, $this->groups, $this->overdueCount, $this->student);
    }

    public function updated(): void
    {
        $this->refreshTasks();
    }

    private function afterChange(?Task $next): void
    {
        $this->refreshTasks();
        $this->dispatch('tasks-changed');

        if ($next !== null) {
            Flux::toast(text: $next->due_on
                ? __('Done. The next one is due :date.', ['date' => $next->due_on->format('d/m/Y')])
                : __('Done. The next one is in To do.'));
        }
    }

    /**
     * @return Builder<Task>
     */
    private function filtered(bool $overdue = true): Builder
    {
        $user = Auth::user();

        return Task::query()
            ->with(['assignee:id,name', 'student:id,ulid,name', 'program:id,name', 'workout:id,label,name'])
            ->withCount(['comments', 'attachments'])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->whereLike('title', '%'.trim($this->search).'%'))
            ->when($this->assignee === 'eu', fn (Builder $query) => $query->where('assignee_id', $user->id))
            ->when($this->assignee === 'ninguem', fn (Builder $query) => $query->whereNull('assignee_id'))
            ->when(ctype_digit($this->assignee), fn (Builder $query) => $query->where('assignee_id', (int) $this->assignee))
            ->when($overdue && $this->overdueOnly, fn (Builder $query) => $query->overdue())
            ->when($this->studentUlid !== '', fn (Builder $query) => $query->where('student_id', $this->student?->id ?? 0))
            ->when($this->automatedOnly, fn (Builder $query) => $query->whereNotNull('task_rule_id'));
    }

    public function render()
    {
        return $this->view()->title(__('Tasks'));
    }
}; ?>

@php
    $filtering = trim($search) !== '' || $assignee !== '' || $overdueOnly || $studentUlid !== '' || $automatedOnly;
    $empty = $this->open->isEmpty() && $this->done->isEmpty();
@endphp

<x-kronofit.page width="wide" :title="__('Tasks')" :description="__('What the team has to do, with who does it and until when.')">
    <x-slot:actions>
        <flux:button size="sm" icon="bolt" :href="route('tasks.rules')" wire:navigate data-test="task-rules-link">{{ __('Automations') }}</flux:button>
        <flux:button size="sm" variant="primary" icon="plus" wire:click="$dispatch('new-task')" data-test="task-new">{{ __('New task') }}</flux:button>
    </x-slot:actions>

    <div class="space-y-5">
        <div class="flex flex-wrap items-center gap-2">
            <x-kronofit.search wire:model.live.debounce.250ms="search" :placeholder="__('Search tasks...')" shortcut class="w-full max-w-sm" data-test="task-search" />

            <flux:select wire:model.live="assignee" size="sm" class="w-auto! min-w-40" :aria-label="__('Assigned to')" data-test="task-assignee-filter">
                <flux:select.option value="">{{ __('Everyone') }}</flux:select.option>
                <flux:select.option value="eu">{{ __('Mine') }}</flux:select.option>
                <flux:select.option value="ninguem">{{ __('Unassigned') }}</flux:select.option>
                @foreach ($this->personals as $member)
                    @if ($member->id !== auth()->id())
                        <flux:select.option :value="(string) $member->id">{{ $member->name }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>

            <x-kronofit.filter-chip :active="$overdueOnly" wire:click="$toggle('overdueOnly')" :count="$this->overdueCount ?: null" data-test="task-overdue-filter">{{ __('Overdue') }}</x-kronofit.filter-chip>
            <x-kronofit.filter-chip :active="$automatedOnly" wire:click="$toggle('automatedOnly')" data-test="task-automated-filter">{{ __('Automated') }}</x-kronofit.filter-chip>

            @if ($this->student)
                <x-kronofit.filter-chip active wire:click="clearStudent" data-test="task-student-filter">
                    {{ $this->student->name }}
                    <flux:icon.x-mark variant="micro" class="size-3.5" />
                </x-kronofit.filter-chip>
            @endif

            <x-kronofit.segmented
                wire:model.live="view"
                class="ms-auto"
                :label="__('View')"
                :options="['quadro' => ['view-columns', __('Board')], 'lista' => ['list-bullet', __('List')]]"
                data-test="task-view"
            />
        </div>

        @if ($empty && ! $filtering)
            <x-kronofit.empty-state icon="check-circle" :title="__('No tasks yet.')" :description="__('Create one for anything the team has to do: call a student, review a phase, buy equipment.')">
                <x-slot:actions>
                    <flux:button size="sm" variant="primary" icon="plus" wire:click="$dispatch('new-task')">{{ __('New task') }}</flux:button>
                </x-slot:actions>
            </x-kronofit.empty-state>
        @elseif ($view === 'quadro')
            {{-- On phones the columns scroll sideways, one at a time. --}}
            <div class="-mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 md:mx-0 md:grid md:grid-cols-3 md:overflow-visible md:px-0" data-test="task-board">
                @foreach ($this->columns as $status => $tasks)
                    @php($column = App\Enums\TaskStatus::from($status))
                    <section class="flex w-[85%] shrink-0 snap-start flex-col rounded-xl bg-surface-2 p-2 md:w-auto" aria-labelledby="column-{{ $status }}" wire:key="column-{{ $status }}">
                        <header class="flex items-center gap-2 px-1.5 pt-1 pb-2">
                            <h2 id="column-{{ $status }}" class="text-sm font-semibold text-ink">{{ $column->label() }}</h2>
                            <span class="text-xs tabular-nums text-ink-subtle">{{ $column === App\Enums\TaskStatus::Done && $this->done->count() > $doneLimit ? $doneLimit.'+' : $tasks->count() }}</span>
                        </header>
                        <ul
                            wire:sort="moveTask"
                            wire:sort:group="tasks"
                            wire:sort:group-id="{{ $status }}"
                            class="flex min-h-24 flex-1 flex-col gap-2"
                            aria-label="{{ $column->label() }}"
                            data-test="task-column-{{ $status }}"
                        >
                            @foreach ($tasks as $task)
                                <x-task.card :task="$task" />
                            @endforeach
                        </ul>
                        @if ($column === App\Enums\TaskStatus::Done && $this->done->count() > $doneLimit)
                            <flux:button size="sm" variant="ghost" class="mt-2 w-full" wire:click="showMoreDone">{{ __('Show more') }}</flux:button>
                        @endif
                    </section>
                @endforeach
            </div>
        @else
            <div class="space-y-6" data-test="task-list">
                @forelse ($this->groups as $key => $group)
                    <x-kronofit.section :title="$group['label']" :count="$group['tasks']->count()" wire:key="group-{{ $key }}">
                        <x-kronofit.rows>
                            @foreach ($group['tasks'] as $task)
                                @include('pages.tasks.list-row', ['task' => $task])
                            @endforeach
                        </x-kronofit.rows>
                    </x-kronofit.section>
                @empty
                    <x-kronofit.empty-state icon="check-circle" :title="$filtering ? __('No open task matches.') : __('Nothing open.')" plain />
                @endforelse

                <div>
                    <flux:button size="sm" variant="ghost" :icon="$showDone ? 'eye-slash' : 'eye'" wire:click="$toggle('showDone')" data-test="task-show-done">{{ $showDone ? __('Hide done') : __('Show done') }}</flux:button>
                </div>

                @if ($showDone && $this->done->isNotEmpty())
                    <x-kronofit.section :title="__('Done')" wire:key="group-done">
                        <x-kronofit.rows>
                            @foreach ($this->done->take($doneLimit) as $task)
                                @include('pages.tasks.list-row', ['task' => $task])
                            @endforeach
                        </x-kronofit.rows>
                        @if ($this->done->count() > $doneLimit)
                            <flux:button size="sm" variant="ghost" class="mt-2" wire:click="showMoreDone">{{ __('Show more') }}</flux:button>
                        @endif
                    </x-kronofit.section>
                @endif
            </div>
        @endif
    </div>

    <livewire:pages::tasks.task-drawer />
</x-kronofit.page>
