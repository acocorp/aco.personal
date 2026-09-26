{{--
    A collapsible block of the student details sidebar. wire:ignore.self keeps
    it open or closed as the personal left it when the sidebar re-renders.
--}}
@props(['title', 'count' => null, 'last' => false])

<details open wire:ignore.self @class(['group border-t border-zinc-200 dark:border-zinc-700', 'pb-1' => $last])>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 py-2.5 text-xs font-semibold tracking-wide text-zinc-500 uppercase select-none hover:text-zinc-900 dark:hover:text-zinc-100 [&::-webkit-details-marker]:hidden">
        <span>{{ $title }}@if ($count !== null) <span class="font-normal text-zinc-400">· {{ $count }}</span>@endif</span>
        <flux:icon.chevron-down variant="micro" class="transition-transform group-open:rotate-180" />
    </summary>
    <div class="pb-3">
        {{ $slot }}
    </div>
</details>
