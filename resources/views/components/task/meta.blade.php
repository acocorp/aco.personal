{{--
    A task's facts on one wrapping line: priority when it calls for attention, the due
    date (in red once overdue), whether it repeats, what it is about, comments,
    files and, at the end, who does it. Needs student, program, workout and assignee
    loaded, and comments_count and attachments_count.
--}}
@props(['task'])

@php
    $today = now()->startOfDay();
    $due = $task->due_on;
    $dueLabel = match (true) {
        $due === null => null,
        $due->isSameDay($today) => __('Today'),
        $due->isSameDay($today->copy()->addDay()) => __('Tomorrow'),
        $due->isSameDay($today->copy()->subDay()) => __('Yesterday'),
        $due->year === $today->year => $due->format('d/m'),
        default => $due->format('d/m/Y'),
    };
    $about = $task->student ? implode(' · ', array_filter([$task->student->name, $task->workout?->title() ?? $task->program?->name])) : null;
@endphp

<div {{ $attributes->class('flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-ink-subtle') }}>
    @if (in_array($task->priority, [App\Enums\TaskPriority::High, App\Enums\TaskPriority::Urgent], true))
        <x-kronofit.badge :tone="$task->priority->tone()" :icon="$task->priority->icon()" data-test="task-priority">{{ $task->priority->label() }}</x-kronofit.badge>
    @endif
    @if ($dueLabel)
        <span @class(['inline-flex items-center gap-1 tabular-nums', 'font-medium text-danger' => $task->isOverdue()]) data-test="task-due">
            <flux:icon.calendar variant="micro" class="size-3.5 shrink-0" />
            <span class="sr-only">{{ $task->isOverdue() ? __('Overdue, due') : __('Due') }}</span>
            {{ $dueLabel }}
        </span>
    @endif
    @if ($task->task_rule_id)
        <span class="inline-flex items-center gap-1" title="{{ __('Opened by an automation') }}" data-test="task-automated">
            <flux:icon.bolt variant="micro" class="size-3.5 shrink-0" />
            <span class="sr-only">{{ __('Opened by an automation') }}</span>
        </span>
    @endif
    @if ($recurrence = $task->recurrenceLabel())
        <span class="inline-flex items-center gap-1" title="{{ $recurrence }}">
            <flux:icon.arrow-path variant="micro" class="size-3.5 shrink-0" />
            <span class="sr-only">{{ $recurrence }}</span>
        </span>
    @endif
    @if ($about)
        <span class="inline-flex min-w-0 items-center gap-1" data-test="task-about">
            <flux:icon.user variant="micro" class="size-3.5 shrink-0" />
            <span class="truncate">{{ $about }}</span>
        </span>
    @endif
    @if ($task->comments_count)
        <span class="inline-flex items-center gap-1 tabular-nums" title="{{ trans_choice(':count comment|:count comments', $task->comments_count) }}">
            <flux:icon.chat-bubble-left variant="micro" class="size-3.5 shrink-0" />{{ $task->comments_count }}
        </span>
    @endif
    @if ($task->attachments_count)
        <span class="inline-flex items-center gap-1 tabular-nums" title="{{ trans_choice(':count file|:count files', $task->attachments_count) }}">
            <flux:icon.paper-clip variant="micro" class="size-3.5 shrink-0" />{{ $task->attachments_count }}
        </span>
    @endif
    @if ($task->assignee)
        <span class="ms-auto inline-flex items-center" title="{{ __('Assigned to :name', ['name' => $task->assignee->name]) }}" data-test="task-assignee">
            <flux:avatar :name="$task->assignee->name" :initials="$task->assignee->initials()" size="xs" />
            <span class="sr-only">{{ __('Assigned to :name', ['name' => $task->assignee->name]) }}</span>
        </span>
    @endif
</div>
