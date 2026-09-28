{{--
    Page content with the student's details beside it: what a personal needs at
    hand while planning a phase or building a workout. docked: a sticky column
    from lg up (the phase page); otherwise a drawer, opened from the page header
    with $dispatch('kf-side-panel', 'student-summary') (the workout builder, whose
    right column is the exercise library).
--}}
@props(['student', 'program' => null, 'docked' => true])

<div @class(['grid w-full items-start gap-6', 'lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]' => $docked])>
    <div class="min-w-0">
        {{ $slot }}
    </div>

    <x-kronofit.side-panel name="student-summary" :label="__('Student details')" :docked="$docked" :class="$docked ? 'lg:rounded-lg lg:border lg:border-line lg:bg-surface' : ''">
        {{-- wire:ignore.self: a page re-render must not close the sections the personal opened. --}}
        <div wire:ignore.self class="px-4 pt-2 pb-3">
            <div @class(['eyebrow pt-2 pb-2', 'max-lg:hidden' => $docked, 'hidden' => ! $docked])>{{ __('Student details') }}</div>
            <livewire:pages::students.summary :student="$student" :program="$program" :key="'summary-'.$student->ulid" />
        </div>
    </x-kronofit.side-panel>
</div>
