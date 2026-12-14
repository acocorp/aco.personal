<?php

use App\Models\Client;
use App\Models\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public const SHOWN = 5;

    #[Locked]
    public Client $client;

    public function mount(Client $client): void
    {
        Gate::authorize('view', $client);

        $this->client = $client;
    }

    /**
     * @return Collection<int, Task>
     */
    #[Computed]
    public function tasks(): Collection
    {
        return Task::query()->about($this->client)->open()
            ->with(['assignee:id,name', 'client:id,ulid,name', 'program:id,name', 'workout:id,label,name'])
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

<x-aco.section :title="__('Tasks')" :count="$this->tasks->count() ?: null" data-test="client-tasks">
    <x-slot:actions>
        @if ($this->tasks->count() > self::SHOWN)
            <flux:link :href="route('tasks.index', ['aluno' => $client->ulid, 'visao' => 'lista'])" wire:navigate class="text-xs">{{ __('See all') }}</flux:link>
        @endif
        @can('create', App\Models\Task::class)
            <flux:button size="sm" icon="plus" wire:click="$dispatch('new-task', { client: '{{ $client->ulid }}' })" data-test="client-task-new">{{ __('New task') }}</flux:button>
        @endcan
    </x-slot:actions>

    @if ($this->tasks->isEmpty())
        <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle">{{ __('No open task about :name.', ['name' => $client->name]) }}</p>
    @else
        <x-aco.rows>
            @foreach ($this->tasks->take(self::SHOWN) as $task)
                <x-aco.row dense :action="'$dispatch(\'open-task\', { ulid: \''.$task->ulid.'\' })'" wire:key="client-task-{{ $task->ulid }}" data-test="client-task">
                    {{ $task->title }}
                    <x-slot:meta><x-task.meta :task="$task" class="mt-0.5" /></x-slot:meta>
                    @if ($task->status === App\Enums\TaskStatus::Doing)
                        <x-slot:trailing><x-aco.badge :tone="$task->status->tone()">{{ $task->status->label() }}</x-aco.badge></x-slot:trailing>
                    @endif
                </x-aco.row>
            @endforeach
        </x-aco.rows>
    @endif
</x-aco.section>
