{{--
    A collapsible block of the student details panel. wire:ignore.self keeps
    it open or closed as the personal left it when the panel re-renders.
--}}
@props(['title', 'count' => null, 'last' => false])

<details open wire:ignore.self @class(['group border-t border-line', 'pb-1' => $last])>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 py-2.5 select-none focus-ring [&::-webkit-details-marker]:hidden">
        <span class="eyebrow group-hover:text-ink">{{ $title }}@if ($count !== null) <span class="font-normal tabular-nums">· {{ $count }}</span>@endif</span>
        <flux:icon.chevron-down variant="micro" class="size-4 text-ink-subtle transition-transform duration-150 ease-fluid group-open:rotate-180" />
    </summary>
    <div class="pb-3">
        {{ $slot }}
    </div>
</details>
