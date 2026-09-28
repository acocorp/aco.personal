{{--
    Page content with the "student details" sidebar on the right (sticky from lg up).
    On phones the details open from a button above the content.
--}}
@props(['student', 'program' => null])

<div class="grid w-full items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
    <aside class="lg:sticky lg:top-6 lg:order-last" x-data="{ open: false }" aria-label="{{ __('Student details') }}">
        <flux:button icon="user" size="sm" class="w-full lg:hidden" x-on:click="open = ! open" x-bind:aria-expanded="open" data-test="summary-toggle">
            {{ __('Student details') }}
        </flux:button>

        {{-- wire:ignore.self: a page re-render must not close the details the personal opened. --}}
        <div
            wire:ignore.self
            class="rounded-xl border border-zinc-200 bg-white p-4 max-lg:mt-3 max-lg:hidden lg:max-h-[calc(100dvh-3rem)] lg:overflow-y-auto dark:border-zinc-700 dark:bg-zinc-900"
            x-bind:class="{ 'max-lg:hidden': ! open }"
        >
            <div class="pb-2 text-xs font-semibold tracking-wide text-zinc-500 uppercase">{{ __('Student details') }}</div>
            <livewire:pages::students.summary :student="$student" :program="$program" :key="'summary-'.$student->ulid" />
        </div>
    </aside>

    <div class="min-w-0">
        {{ $slot }}
    </div>
</div>
