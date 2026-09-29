<?php

use App\Models\Student;
use App\Models\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The student's open tasks, in the follow-up: the most urgent and soonest due first.
 * A task opens in tasks.task-drawer; "New task" starts one about the student.
 */
new class extends Component {
    public const SHOWN = 5;

    #[Locked]
    public Student $student;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function tasks(): Collection
    {
        return Task::query()->about($this->student)->open()
            ->with(['assignee:id,name', 'student:id,ulid,name', 'program:id,name', 'workout:id,label,name'])
            ->withCount(['comments', 'attachments'])
            ->orderByDesc('priority')
            ->orderByRaw('due_on is null')
            ->orderBy('due_on')
            ->orderBy('position')
            ->get();
    }

    #[On('tasks-changed')]
    public function refreshTasks(): void
    {
        unset($this->tasks);
    }
}; ?>

<x-kronofit.section :title="__('Tasks')" :count="$this->tasks->count() ?: null" data-test="student-tasks">
    <x-slot:actions>
        @if ($this->tasks->count() > self::SHOWN)
            <flux:link :href="route('tasks.index', ['aluno' => $student->ulid, 'visao' => 'lista'])" wire:navigate class="text-xs">{{ __('See all') }}</flux:link>
        @endif
        @can('create', App\Models\Task::class)
            <flux:button size="sm" icon="plus" wire:click="$dispatch('new-task', { student: '{{ $student->ulid }}' })" data-test="student-task-new">{{ __('New task') }}</flux:button>
        @endcan
    </x-slot:actions>

    @if ($this->tasks->isEmpty())
        <p class="text-sm text-ink-subtle">{{ __('No open task about :name.', ['name' => $student->name]) }}</p>
    @else
        <x-kronofit.rows>
            @foreach ($this->tasks->take(self::SHOWN) as $task)
                <x-kronofit.row dense :action="'$dispatch(\'open-task\', { ulid: \''.$task->ulid.'\' })'" wire:key="student-task-{{ $task->ulid }}" data-test="student-task">
                    {{ $task->title }}
                    <x-slot:meta><x-task.meta :task="$task" class="mt-0.5" /></x-slot:meta>
                    @if ($task->status === App\Enums\TaskStatus::Doing)
                        <x-slot:trailing><x-kronofit.badge :tone="$task->status->tone()">{{ $task->status->label() }}</x-kronofit.badge></x-slot:trailing>
                    @endif
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    @endif
</x-kronofit.section>
