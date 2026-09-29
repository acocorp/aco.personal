{{--
    A task on the kanban board. Drag it to another column or place (wire:sort in the
    column); click it to open it; the menu moves it without dragging, from the
    keyboard or on a phone.
--}}
@props(['task'])

<li
    wire:key="task-{{ $task->id }}"
    wire:sort:item="{{ $task->id }}"
    {{ $attributes->class('group relative cursor-grab rounded-lg border border-line bg-surface p-3 shadow-xs transition-colors duration-150 ease-fluid hover:bg-hover active:cursor-grabbing has-[[data-card-target]:focus-visible]:outline-2 has-[[data-card-target]:focus-visible]:outline-focus') }}
    data-test="task-card"
>
    <div class="flex items-start gap-2">
        <button
            type="button"
            wire:click="$dispatch('open-task', { ulid: '{{ $task->ulid }}' })"
            @class([
                'min-w-0 flex-1 text-start text-sm font-medium after:absolute after:inset-0 focus-visible:outline-none',
                'text-ink-subtle line-through' => $task->isDone(),
                'text-ink' => ! $task->isDone(),
            ])
            data-card-target
        ><span class="line-clamp-3">{{ $task->title }}</span></button>

        <flux:dropdown align="end" class="relative z-10 -me-1 -mt-1" wire:sort:ignore>
            <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Move :name', ['name' => $task->title])" data-test="task-card-menu" />
            <flux:menu>
                @foreach (App\Enums\TaskStatus::cases() as $status)
                    @if ($status !== $task->status)
                        <flux:menu.item wire:click="setStatus('{{ $task->ulid }}', '{{ $status->value }}')" data-test="task-move-{{ $status->value }}">{{ __('Move to :status', ['status' => $status->label()]) }}</flux:menu.item>
                    @endif
                @endforeach
            </flux:menu>
        </flux:dropdown>
    </div>

    <x-task.meta :task="$task" class="mt-2" />
</li>
