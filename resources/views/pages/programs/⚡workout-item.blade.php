<?php

use App\Models\ProgramTemplate;
use App\Models\WorkoutItem;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One exercise row of the workout editor, for a student's phase or a template.
 * Saves itself when a field changes.
 */
new class extends Component {
    #[Locked]
    public WorkoutItem $item;

    /** @var list<array{name: string, severity: string, label: string, primary: bool}> */
    #[Locked]
    public array $conflicts = [];

    public int $sets = 3;

    public string $reps = '';

    public string $load = '';

    public int $restSeconds = 60;

    public string $notes = '';

    public function mount(WorkoutItem $item, array $conflicts = []): void
    {
        $this->item = $item;
        $this->conflicts = $conflicts;
        $this->sets = $item->sets;
        $this->reps = (string) $item->reps;
        $this->load = (string) $item->load;
        $this->restSeconds = (int) $item->rest_seconds;
        $this->notes = (string) $item->notes;
    }

    public function updated(string $property): void
    {
        // The phase or the template the workout belongs to; both answer "update".
        $owner = $this->item->workout?->owner();
        abort_if($owner === null, 404);
        Gate::authorize('update', $owner);

        $this->validate([
            'sets' => ['required', 'integer', 'min:1', 'max:20'],
            'reps' => ['nullable', 'string', 'max:20'],
            'load' => ['nullable', 'string', 'max:30'],
            'restSeconds' => ['required', 'integer', 'min:0', 'max:600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->item->update([
            'sets' => $this->sets,
            'reps' => blank($this->reps) ? null : $this->reps,
            'load' => blank($this->load) ? null : $this->load,
            'rest_seconds' => $this->restSeconds,
            'notes' => blank($this->notes) ? null : $this->notes,
        ]);

        // The library shows when a template last changed; a phase has no such list.
        if ($owner instanceof ProgramTemplate) {
            $owner->touch();
        }
    }
}; ?>

@php
    $exercise = $item->exercise();
    $field = 'text-2xs font-medium tracking-wide text-ink-subtle uppercase';
@endphp

<div class="min-w-0 flex-1 space-y-3">
    <div class="flex items-start gap-3">
        <x-exercise.thumb :exercise="$exercise" />

        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-medium text-ink">{{ $exercise->name }}</span>
                @if ($exercise->isCustom())
                    <x-kronofit.badge tone="info">{{ __('Custom') }}</x-kronofit.badge>
                @endif
            </div>
            <p class="text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</p>

            @if ($conflicts)
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($conflicts as $conflict)
                        <x-kronofit.badge :tone="$conflict['severity'] === 'avoid' ? 'danger' : 'warning'" icon="exclamation-triangle" data-test="item-conflict">
                            {{ $conflict['label'] }}: {{ $conflict['name'] }}{{ $conflict['primary'] ? '' : ' · '.__('stabilizer') }}
                        </x-kronofit.badge>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Without a picture the thumb already is the body map. --}}
        @if (app(App\Services\ExerciseCatalog::class)->thumbnailFor($exercise))
            <span class="hidden xl:block"><x-exercise.body-map :exercise="$exercise" class="h-11" /></span>
        @endif
    </div>

    {{-- Two columns on phones, one row from sm up. --}}
    <div class="grid grid-cols-2 items-end gap-x-3 gap-y-3 sm:flex sm:flex-wrap">
        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Sets') }}</div>
            <x-kronofit.stepper wire:model.live.debounce.600ms="sets" :label="__('Sets')" :min="1" :max="20" size="sm" />
        </div>

        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Reps') }}</div>
            <flux:input wire:model.blur="reps" :aria-label="__('Reps')" placeholder="10, 8-12" size="sm" class="w-full sm:w-24" maxlength="20" />
        </div>

        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Load') }}</div>
            <flux:input wire:model.blur="load" :aria-label="__('Load')" :placeholder="__('e.g., 20kg')" size="sm" class="w-full sm:w-24" maxlength="30" />
        </div>

        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Rest') }}</div>
            <x-kronofit.stepper wire:model.live.debounce.600ms="restSeconds" :label="__('Rest in seconds')" :min="0" :max="600" :step="15" suffix="s" size="sm" />
        </div>

        <x-kronofit.loading target="sets,reps,load,restSeconds,notes" class="col-span-2 pb-2 sm:col-span-1">{{ __('Saving…') }}</x-kronofit.loading>
    </div>

    <flux:input wire:model.blur="notes" :aria-label="__('Notes')" :placeholder="__('Notes for this exercise, e.g., slow eccentric')" maxlength="500" size="sm" />
    <flux:error name="sets" /><flux:error name="reps" /><flux:error name="load" /><flux:error name="restSeconds" /><flux:error name="notes" />
</div>
