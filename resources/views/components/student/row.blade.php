@props([
    'student',
    'responsible' => false,
])

@php
    $today = now()->startOfDay();
    $phase = $student->programs->first(fn ($program) => $program->starts_on->lte($today)) ?? $student->programs->last();
    $phaseStatus = $phase?->status();
    $last = $student->sessions_max_performed_on ? Illuminate\Support\Facades\Date::parse($student->sessions_max_performed_on) : null;
    $next = $student->next_session_at ? Illuminate\Support\Facades\Date::parse($student->next_session_at) : null;
    $absent = $last && $last->lt($today->copy()->subDays(App\Models\Student::ABSENT_AFTER_DAYS));
    $adherence = $phase?->adherence($student->recent_sessions ?? 0, min(4, $phase->week()));
    $planned = $phase?->weekdays() ?? [];
    $phaseTone = match ($phaseStatus) {
        App\Enums\ProgramStatus::Expiring => 'warning',
        App\Enums\ProgramStatus::Expired => 'danger',
        default => 'success',
    };
@endphp

<li {{ $attributes->class('group relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-5 gap-y-1 px-4 py-3 transition-colors duration-150 ease-fluid hover:bg-hover has-[[data-row-target]:focus-visible]:bg-hover has-[[data-row-target]:focus-visible]:outline-2 has-[[data-row-target]:focus-visible]:-outline-offset-2 has-[[data-row-target]:focus-visible]:outline-focus lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1.1fr)_10rem_6.5rem_6.5rem_auto] lg:px-5') }} data-test="student-row">
    <div class="flex min-w-0 items-center gap-3">
        @if ($adherence !== null)
            <x-aco.ring :value="$adherence" :tone="$adherence >= 80 ? 'success' : ($adherence >= 60 ? 'warning' : 'danger')" :label="__('Frequency :value%', ['value' => $adherence])" class="size-11">
                <flux:avatar :name="$student->name" size="sm" circle />
            </x-aco.ring>
        @else
            <span class="grid size-11 shrink-0 place-items-center"><flux:avatar :name="$student->name" size="sm" circle /></span>
        @endif
        <div class="min-w-0">
            <div class="flex items-center gap-2">
                <a href="{{ route('students.show', $student) }}" wire:navigate class="truncate text-sm font-semibold text-ink after:absolute after:inset-0 focus-visible:outline-none" data-row-target>{{ $student->name }}</a>
                @if ($student->status !== App\Enums\StudentStatus::Active)
                    <x-aco.status :value="$student->status" />
                @elseif (! $student->hasAccess())
                    <x-aco.badge tone="accent" data-test="student-pending">{{ __('Sign-up pending') }}</x-aco.badge>
                @endif
                @if ($student->responsible_id === null)
                    <x-aco.badge tone="warning" data-test="student-unassigned">{{ __('No responsible') }}</x-aco.badge>
                @endif
            </div>
            <div class="truncate text-xs text-ink-subtle">
                <x-aco.meta :items="[
                    $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
                    $responsible ? $student->responsible?->name : null,
                ]" />
                <span class="lg:hidden">
                    @if ($phase)
                        <span aria-hidden="true" class="mx-1.5">·</span>{{ $phase->name }} ({{ $phaseStatus->label() }})
                    @endif
                </span>
            </div>
        </div>
    </div>

    <div class="hidden min-w-0 lg:block">
        @if ($phase)
            <div class="flex items-center justify-between gap-2">
                <span class="truncate text-[13px] font-semibold text-ink">{{ $phase->name }}</span>
                @if ($phaseStatus === App\Enums\ProgramStatus::Active)
                    <span class="shrink-0 text-xs tabular-nums text-ink-subtle">{{ __('Week :week of :weeks', ['week' => $phase->week(), 'weeks' => $phase->weeks()]) }}</span>
                @else
                    <x-aco.status :value="$phaseStatus" />
                @endif
            </div>
            <x-aco.segments :done="$phaseStatus === App\Enums\ProgramStatus::Scheduled ? 0 : $phase->week()" :total="$phase->weeks()" :tone="$phaseTone" :label="__('Week :week of :weeks', ['week' => $phase->week(), 'weeks' => $phase->weeks()])" class="mt-2" />
        @else
            <span class="text-[13px] text-ink-subtle">{{ __('No phase yet') }}</span>
        @endif
    </div>

    <div class="col-span-full ps-16 lg:col-span-1 lg:ps-0">
        @if ($planned !== [])
            <x-aco.week
                :planned="$planned"
                :done="$student->sessions->map(fn ($session) => $session->performed_on->dayOfWeekIso)->unique()->values()->all()"
                :missed="$student->appointments->map(fn ($appointment) => $appointment->starts_at->dayOfWeekIso)->unique()->values()->all()"
            />
        @else
            <span class="text-xs text-ink-subtle">{{ __('No workouts planned') }}</span>
        @endif
    </div>

    <div class="hidden text-[13px] lg:block">
        <div class="eyebrow lg:sr-only">{{ __('Last workout') }}</div>
        @if ($last)
            <span @class(['font-medium tabular-nums', 'text-danger' => $absent, 'text-ink' => ! $absent])>{{ $last->isToday() ? __('today') : ($last->isYesterday() ? __('yesterday') : $last->format('d/m')) }}</span>
            <div class="text-xs text-ink-subtle">{{ $last->diffForHumans(['parts' => 1]) }}</div>
        @else
            <span class="text-ink-subtle">—</span>
        @endif
    </div>

    <div class="hidden text-[13px] lg:block">
        <div class="eyebrow lg:sr-only">{{ __('Next session') }}</div>
        @if ($next)
            <span class="headline block text-lg leading-5 text-ink">{{ $next->format('H:i') }}</span>
            <div class="text-xs text-ink-subtle first-letter:uppercase">{{ $next->isToday() ? __('Today') : ($next->isTomorrow() ? __('Tomorrow') : $next->translatedFormat('D d/m')) }}</div>
        @else
            <span class="text-ink-subtle">—</span>
        @endif
    </div>

    <div class="relative z-10 flex items-center gap-0.5">
        @can('update', $student)
            <x-aco.icon-button icon="clipboard-document-check" :label="__('Log workout')" :href="route('sessions.create', $student)" wire:navigate data-test="student-row-log" />
            <x-aco.icon-button icon="calendar" :label="__('Schedule')" wire:click="$dispatch('new-appointment', { student: '{{ $student->ulid }}' })" class="max-sm:hidden" />
            <flux:dropdown align="end">
                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Options for :name', ['name' => $student->name])" />
                <flux:menu>
                    @if ($phase)
                        <flux:menu.item icon="clipboard-document-list" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate>{{ __('Open phase') }}</flux:menu.item>
                    @endif
                    <flux:menu.item icon="plus" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="calendar" wire:click="$dispatch('new-appointment', { student: '{{ $student->ulid }}' })" class="sm:hidden">{{ __('Schedule') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item icon="pencil" :href="route('students.edit', $student)" wire:navigate>{{ __('Edit details') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endcan
    </div>
</li>
