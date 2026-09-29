{{-- One task in the list view (tasks.index): the box marks it done, the title opens it. --}}
<li class="group relative flex items-start gap-3 px-4 py-2.5 transition-colors duration-150 ease-fluid hover:bg-hover has-[[data-row-target]:focus-visible]:bg-hover" wire:key="task-row-{{ $task->id }}" data-test="task-row">
    <span class="relative z-10 pt-0.5">
        <flux:checkbox
            :checked="$task->isDone()"
            wire:click="toggleDone('{{ $task->ulid }}')"
            :aria-label="$task->isDone() ? __('Reopen :name', ['name' => $task->title]) : __('Mark :name as done', ['name' => $task->title])"
            data-test="task-toggle-done"
        />
    </span>
    <div class="min-w-0 flex-1">
        <button
            type="button"
            wire:click="$dispatch('open-task', { ulid: '{{ $task->ulid }}' })"
            @class([
                'text-start text-sm font-medium after:absolute after:inset-0 focus-visible:outline-none',
                'text-ink-subtle line-through' => $task->isDone(),
                'text-ink' => ! $task->isDone(),
            ])
            data-row-target
        >{{ $task->title }}</button>
        <x-task.meta :task="$task" class="mt-1" />
    </div>
    @if ($task->status === App\Enums\TaskStatus::Doing)
        <x-kronofit.badge :tone="$task->status->tone()" class="mt-0.5">{{ $task->status->label() }}</x-kronofit.badge>
    @endif
</li>
