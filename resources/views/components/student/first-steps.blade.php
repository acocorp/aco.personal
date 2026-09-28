{{--
    First steps with a new student, on top of their profile: build the first workout,
    schedule the first session, record health information. Each step checks itself off
    from the student's data. "Do it later" hides the card in this browser; nothing is
    lost, the student still shows under "No phase" in the list and on the dashboard.
    Sits inside an x-data with later and dismiss() (students.show). steps: [key => done].
--}}
@props(['student', 'steps'])

@php
    $items = [
        'phase' => [__('Build the first workout'), __('A phase with the workouts of each weekday.'), route('programs.create', $student), true],
        'session' => [__('Schedule the first session'), __('Pick the day and time; it can repeat every week.'), route('agenda.index', ['aluno' => $student->ulid]), true],
        'health' => [__('Record health and restrictions'), __('With the student\'s consent, note injuries and muscles to avoid.'), '#informacoes', false],
    ];
@endphp

<x-kronofit.panel :padding="false" :title="__('First steps')" :description="__('Plan the training and the first session. You can come back to it any time.')" x-show="! later" x-cloak data-test="first-steps">
    <x-slot:actions>
        <flux:button size="sm" variant="ghost" x-on:click="dismiss()" data-test="first-steps-later">{{ __('Do it later') }}</flux:button>
    </x-slot:actions>

    <x-kronofit.rows flush>
        @foreach ($items as $key => [$title, $description, $href, $navigate])
            @php $done = $steps[$key] ?? false; @endphp
            <x-kronofit.row :href="$done ? null : $href" :navigate="$navigate" wire:key="first-step-{{ $key }}" data-test="first-step-{{ $key }}">
                <x-slot:leading>
                    @if ($done)
                        <flux:icon.check-circle variant="mini" class="size-5 text-success" />
                        <span class="sr-only">{{ __('Done') }}</span>
                    @else
                        <span aria-hidden="true" class="grid size-5 place-items-center rounded-full border border-line-strong text-2xs font-semibold tabular-nums text-ink-muted">{{ $loop->iteration }}</span>
                    @endif
                </x-slot:leading>
                <span @class(['text-ink-subtle line-through decoration-line-strong' => $done])>{{ $title }}</span>
                <x-slot:meta>{{ $description }}</x-slot:meta>
            </x-kronofit.row>
        @endforeach
    </x-kronofit.rows>

    <x-slot:footer>
        <flux:link :href="route('students.create')" wire:navigate variant="subtle" class="text-sm" data-test="first-steps-another">{{ __('Add another student') }}</flux:link>
    </x-slot:footer>
</x-kronofit.panel>
