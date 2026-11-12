{{--
    One entry of "Needs you" on the student's follow-up (App\Data\AttentionItem).
    Actions are rows of the "Needs you" surface, with the icon carrying the colour and
    the resolving buttons beside the text (below it on phones). Attention entries are
    quiet lines with links, outside any surface. Buttons call the follow-up component.
    hidden: beyond the visible limit, shown by "More N" (Alpine "more" of the list).
--}}
@props(['item', 'student', 'canEdit' => false, 'hidden' => false])

@php
    $program = $item->program;
    $workout = $item->workout;
    $isAction = $item->level === App\Enums\AttentionLevel::Action;
    $time = fn ($appointment) => $appointment->starts_at->format('H:i').'–'.$appointment->ends_at->format('H:i');
    $renewsFrom = $program?->ends_on->copy()->addDay()->max(today());
    $button = 'w-full sm:w-auto';
@endphp

@if ($isAction)
    <li
        {{ $attributes->only('wire:key') }}
        @if ($hidden) x-show="more" x-cloak @endif
        @if ($item->kind === App\Data\AttentionItem::ATTENDANCE && $item->size() > 1) x-data="{ open: false }" @endif
        class="px-4 py-3"
        data-test="attention-{{ $item->kind }}"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="flex min-w-0 flex-1 gap-3">
                <flux:icon.exclamation-circle variant="mini" @class(['mt-0.5 size-4 shrink-0', 'text-danger' => $item->kind === App\Data\AttentionItem::PHASE_EXPIRED, 'text-warning' => $item->kind !== App\Data\AttentionItem::PHASE_EXPIRED]) />
                <div class="min-w-0">
                    @switch($item->kind)
                        @case(App\Data\AttentionItem::ATTENDANCE)
                            @php $first = $item->appointments->first(); @endphp
                            @if ($item->size() === 1)
                                <p class="text-sm font-medium text-ink">
                                    @switch(App\Support\RelativeDay::daysAgo($first->starts_at))
                                        @case(0) {{ __('Session today without attendance') }} @break
                                        @case(1) {{ __('Session yesterday without attendance') }} @break
                                        @default {{ __('Session on :date without attendance', ['date' => $first->starts_at->translatedFormat('D d/m')]) }}
                                    @endswitch
                                </p>
                                <p class="mt-0.5 text-xs text-ink-subtle">{{ $time($first) }} · {{ __('no workout logged') }}</p>
                            @else
                                <p class="text-sm font-medium text-ink">{{ trans_choice(':count session without attendance|:count sessions without attendance', $item->size()) }}</p>
                                <p class="mt-0.5 text-xs text-ink-subtle">{{ __('The oldest: :date', ['date' => App\Support\RelativeDay::around($first->starts_at).' · '.$time($first)]) }}</p>
                            @endif
                            @break
                        @case(App\Data\AttentionItem::PHASE_EXPIRED)
                            <p class="text-sm font-medium text-ink">{{ trans_choice('Phase :name ended :count day ago|Phase :name ended :count days ago', App\Support\RelativeDay::daysAgo($program->ends_on), ['name' => $program->name]) }}</p>
                            <p class="mt-0.5 text-xs text-ink-subtle tabular-nums">{{ $program->starts_on->format('d/m') }}–{{ $program->ends_on->format('d/m') }} · {{ trans_choice(':count workout|:count workouts', $program->workouts_count) }}</p>
                            @break
                        @case(App\Data\AttentionItem::WORKOUT_EMPTY)
                            <p class="text-sm font-medium text-ink">{{ __(':workout has no exercises yet', ['workout' => $workout->title()]) }}</p>
                            <p class="mt-0.5 text-xs text-ink-subtle">{{ __('Phase :name, in progress', ['name' => $program->name]) }}</p>
                            @break
                        @case(App\Data\AttentionItem::WITHOUT_PHASE)
                            <p class="text-sm font-medium text-ink">{{ __('No training phase') }}</p>
                            <p class="mt-0.5 text-xs text-ink-subtle">{{ __('Signed up :when', ['when' => $item->since?->diffForHumans()]) }}</p>
                            @break
                    @endswitch
                </div>
            </div>

            @if ($canEdit)
                @switch($item->kind)
                    @case(App\Data\AttentionItem::ATTENDANCE)
                        @if ($item->size() === 1)
                            <div class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0">
                                <flux:button size="sm" :class="$button" wire:click="markAttendance('{{ $first->ulid }}', 'done')" data-attention-primary data-test="attendance-present">{{ __('Mark present') }}</flux:button>
                                <flux:button size="sm" :class="$button" wire:click="markAttendance('{{ $first->ulid }}', 'missed')" data-test="attendance-missed">{{ __('Mark absent') }}</flux:button>
                            </div>
                        @else
                            <div class="grid grid-cols-1 sm:flex sm:shrink-0">
                                <flux:button size="sm" :class="$button" x-on:click="open = ! open" x-bind:aria-expanded="open" data-attention-primary data-test="attendance-expand">
                                    <span x-show="! open">{{ __('Show sessions') }}</span>
                                    <span x-show="open" x-cloak>{{ __('Hide sessions') }}</span>
                                </flux:button>
                            </div>
                        @endif
                        @break
                    @case(App\Data\AttentionItem::PHASE_EXPIRED)
                        <div class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0">
                            <flux:button
                                size="sm"
                                variant="primary"
                                :class="$button"
                                wire:click="renew('{{ $program->ulid }}')"
                                wire:aco-confirm.safe="{{ __('Clone :name?', ['name' => $program->name]) }}"
                                data-confirm-body="{{ __('Same workouts, starting on :date.', ['date' => $renewsFrom->format('d/m/Y')]) }}"
                                data-confirm-label="{{ __('Clone') }}"
                                data-attention-primary
                                data-test="attention-renew"
                            >{{ __('Clone phase') }}</flux:button>
                            <flux:button size="sm" variant="ghost" :class="$button" :href="route('programs.create', $student)" wire:navigate>{{ __('New program') }}</flux:button>
                        </div>
                        @break
                    @case(App\Data\AttentionItem::WORKOUT_EMPTY)
                        <div class="grid grid-cols-1 sm:flex sm:shrink-0">
                            <flux:button size="sm" :class="$button" :href="route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout])" wire:navigate data-attention-primary>{{ __('Complete workout') }}</flux:button>
                        </div>
                        @break
                    @case(App\Data\AttentionItem::WITHOUT_PHASE)
                        <div class="grid grid-cols-1 sm:flex sm:shrink-0">
                            <flux:button size="sm" variant="primary" :class="$button" :href="route('programs.create', $student)" wire:navigate data-attention-primary>{{ __('New program') }}</flux:button>
                        </div>
                        @break
                @endswitch
            @endif
        </div>

        @if ($item->kind === App\Data\AttentionItem::ATTENDANCE && $item->size() > 1)
            <ul x-show="open" x-cloak class="mt-3 divide-y divide-line border-t border-line sm:ms-7" data-test="attendance-sessions">
                @foreach ($item->appointments as $appointment)
                    <li class="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center" wire:key="attendance-{{ $appointment->ulid }}">
                        <span class="min-w-0 flex-1 text-sm text-ink">{{ App\Support\RelativeDay::around($appointment->starts_at) }} <span class="tabular-nums text-ink-subtle">· {{ $time($appointment) }}</span></span>
                        @if ($canEdit)
                            <div class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0">
                                <flux:button size="sm" :class="$button" wire:click="markAttendance('{{ $appointment->ulid }}', 'done')">{{ __('Mark present') }}</flux:button>
                                <flux:button size="sm" :class="$button" wire:click="markAttendance('{{ $appointment->ulid }}', 'missed')">{{ __('Mark absent') }}</flux:button>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </li>
@else
    @php
        $show = collect([$hidden ? 'more' : null, $item->kind === App\Data\AttentionItem::FIRST_STEPS ? '! later' : null])->filter()->implode(' && ');
    @endphp
    <li
        {{ $attributes->only('wire:key') }}
        @if ($show !== '') x-show="{{ $show }}" @endif
        @if ($hidden) x-cloak @endif
        class="flex items-baseline gap-2.5 text-sm"
        data-test="attention-{{ $item->kind }}"
    >
        <span aria-hidden="true" class="relative -top-px size-1.5 shrink-0 rounded-full bg-line-strong"></span>
        {{-- Text and links flow on one line and wrap, so long sets of links never squeeze the text. --}}
        <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="text-ink-muted">
                @switch($item->kind)
                    @case(App\Data\AttentionItem::PHASE_EXPIRING)
                        {{ $program->daysLeft() === 0 ? __('Phase :name ends today', ['name' => $program->name]) : trans_choice('Phase :name ends in :count day|Phase :name ends in :count days', $program->daysLeft(), ['name' => $program->name]) }}
                        @break
                    @case(App\Data\AttentionItem::ABSENT)
                        {{ trans_choice(':count day without training|:count days without training', App\Support\RelativeDay::daysAgo($item->since)) }}
                        @break
                    @case(App\Data\AttentionItem::WORKOUT_EMPTY_UPCOMING)
                        {{ __(':workout of the next phase has no exercises', ['workout' => $workout->title()]) }}
                        <span class="text-ink-subtle">· {{ __('starts :date', ['date' => $program->starts_on->format('d/m')]) }}</span>
                        @break
                    @case(App\Data\AttentionItem::FIRST_STEPS)
                        {{ __('First steps') }}
                        @break
                @endswitch
            </span>

            @if ($canEdit)
                @php $link = 'text-sm font-medium text-ink underline-offset-2 hover:underline focus-ring'; @endphp
                @switch($item->kind)
                    @case(App\Data\AttentionItem::PHASE_EXPIRING)
                        <button
                            type="button"
                            class="{{ $link }}"
                            wire:click="renew('{{ $program->ulid }}')"
                            wire:aco-confirm.safe="{{ __('Clone :name?', ['name' => $program->name]) }}"
                            data-confirm-body="{{ __('Same workouts, starting on :date.', ['date' => $renewsFrom->format('d/m/Y')]) }}"
                            data-confirm-label="{{ __('Clone') }}"
                            data-test="attention-renew"
                        >{{ __('Clone phase') }}</button>
                        @break
                    @case(App\Data\AttentionItem::ABSENT)
                        @if ($whatsapp = $student->whatsappUrl())
                            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="{{ $link }}">WhatsApp</a>
                        @endif
                        <a href="{{ route('agenda.index', ['aluno' => $student->ulid]) }}" wire:navigate class="{{ $link }}">{{ __('Schedule') }}</a>
                        @break
                    @case(App\Data\AttentionItem::WORKOUT_EMPTY_UPCOMING)
                        <a href="{{ route('workouts.show', ['student' => $student, 'program' => $program, 'workout' => $workout]) }}" wire:navigate class="{{ $link }}">{{ __('Complete workout') }}</a>
                        @break
                    @case(App\Data\AttentionItem::FIRST_STEPS)
                        @unless ($item->steps['phase'])
                            <a href="{{ route('programs.create', $student) }}" wire:navigate class="{{ $link }}" data-test="first-step-phase">{{ __('Build the first workout') }}</a>
                        @endunless
                        @unless ($item->steps['session'])
                            <a href="{{ route('agenda.index', ['aluno' => $student->ulid]) }}" wire:navigate class="{{ $link }}" data-test="first-step-session">{{ __('Schedule the first session') }}</a>
                        @endunless
                        @unless ($item->steps['health'])
                            <a href="#dados" class="{{ $link }}" data-test="first-step-health">{{ __('Record health and restrictions') }}</a>
                        @endunless
                        <button type="button" class="text-sm text-ink-subtle underline-offset-2 hover:text-ink hover:underline focus-ring" x-on:click="dismissSteps()" data-test="first-steps-later">{{ __('Do it later') }}</button>
                        @break
                @endswitch
            @endif
        </div>
    </li>
@endif
