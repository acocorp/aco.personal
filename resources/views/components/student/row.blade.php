{{--
    One student in the students list: who, their phase now, when they last trained
    and when they come next, with the frequent actions at hand (log a workout,
    schedule, open the phase). The whole row opens the student.
    Expects $student with programs (newest first), sessions_max_performed_on and next_session_at.
--}}
@props([
    'student',
    'personal' => false,
])

@php
    $today = now()->startOfDay();
    // The phase to train with today: the latest one already started, else the next one.
    $phase = $student->programs->first(fn ($program) => $program->starts_on->lte($today)) ?? $student->programs->last();
    $phaseStatus = $phase?->status();
    $last = $student->sessions_max_performed_on ? Illuminate\Support\Facades\Date::parse($student->sessions_max_performed_on) : null;
    $next = $student->next_session_at ? Illuminate\Support\Facades\Date::parse($student->next_session_at) : null;
    $absent = $last && $last->lt($today->copy()->subDays(App\Models\Student::ABSENT_AFTER_DAYS));
@endphp

<li {{ $attributes->class('group relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-4 py-2.5 transition-colors duration-150 ease-fluid hover:bg-hover has-[[data-row-target]:focus-visible]:bg-hover has-[[data-row-target]:focus-visible]:outline-2 has-[[data-row-target]:focus-visible]:-outline-offset-2 has-[[data-row-target]:focus-visible]:outline-focus lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1.2fr)_7.5rem_8.5rem_auto]') }} data-test="student-row">
    <div class="flex min-w-0 items-center gap-3">
        <flux:avatar :name="$student->name" size="sm" class="shrink-0" />
        <div class="min-w-0">
            <div class="flex items-center gap-2">
                <a href="{{ route('students.show', $student) }}" wire:navigate class="truncate text-sm font-medium text-ink after:absolute after:inset-0 focus-visible:outline-none" data-row-target>{{ $student->name }}</a>
                @if ($student->status !== App\Enums\StudentStatus::Active)
                    <x-kronofit.status :value="$student->status" />
                @endif
            </div>
            <div class="truncate text-xs text-ink-subtle">
                <x-kronofit.meta :items="[
                    $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
                    $personal ? $student->personal?->name : null,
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
            <div class="flex items-center gap-2">
                <span class="truncate text-[13px] text-ink">{{ $phase->name }}</span>
                <x-kronofit.status :value="$phaseStatus" />
            </div>
            <div class="text-xs tabular-nums text-ink-subtle">
                {{ $phase->starts_on->format('d/m') }} – {{ $phase->ends_on->format('d/m') }}
                @if (in_array($phaseStatus, [App\Enums\ProgramStatus::Active, App\Enums\ProgramStatus::Expiring], true))
                    · {{ trans_choice(':count day left|:count days left', $phase->daysLeft()) }}
                @endif
            </div>
        @else
            <span class="text-[13px] text-ink-subtle">{{ __('No phase yet') }}</span>
        @endif
    </div>

    <div class="hidden text-[13px] lg:block">
        <div class="eyebrow lg:sr-only">{{ __('Last workout') }}</div>
        @if ($last)
            <span @class(['tabular-nums', 'text-danger' => $absent, 'text-ink' => ! $absent])>{{ $last->isToday() ? __('today') : ($last->isYesterday() ? __('yesterday') : $last->format('d/m')) }}</span>
            <div class="text-xs text-ink-subtle">{{ $last->diffForHumans(['parts' => 1]) }}</div>
        @else
            <span class="text-ink-subtle">—</span>
        @endif
    </div>

    <div class="hidden text-[13px] lg:block">
        <div class="eyebrow lg:sr-only">{{ __('Next session') }}</div>
        @if ($next)
            <span class="text-ink first-letter:uppercase">{{ $next->isToday() ? __('Today') : ($next->isTomorrow() ? __('Tomorrow') : $next->translatedFormat('D d/m')) }}</span>
            <div class="text-xs tabular-nums text-ink-subtle">{{ $next->format('H:i') }}</div>
        @else
            <span class="text-ink-subtle">—</span>
        @endif
    </div>

    <div class="relative z-10 flex items-center gap-0.5">
        @can('update', $student)
            <x-kronofit.icon-button icon="clipboard-document-check" :label="__('Log workout')" :href="route('sessions.create', $student)" wire:navigate data-test="student-row-log" />
            <x-kronofit.icon-button icon="calendar" :label="__('Schedule')" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate class="max-sm:hidden" />
            <flux:dropdown align="end">
                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Options for :name', ['name' => $student->name])" />
                <flux:menu>
                    @if ($phase)
                        <flux:menu.item icon="clipboard-document-list" :href="route('programs.show', ['student' => $student, 'program' => $phase])" wire:navigate>{{ __('Open phase') }}</flux:menu.item>
                    @endif
                    <flux:menu.item icon="plus" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="calendar" :href="route('agenda.index', ['aluno' => $student->ulid])" wire:navigate class="sm:hidden">{{ __('Schedule') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item icon="pencil" :href="route('students.edit', $student)" wire:navigate>{{ __('Edit details') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        @endcan
    </div>
</li>
