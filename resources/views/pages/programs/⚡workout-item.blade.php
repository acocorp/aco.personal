<?php

use App\Models\WorkoutItem;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One exercise row of the workout editor. Saves itself when a field changes.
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
        $program = $this->item->workout?->program;
        abort_if($program === null, 404);
        Gate::authorize('update', $program);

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
    }
}; ?>

@php($exercise = $item->exercise())

<div class="min-w-0 flex-1 space-y-3">
    <div class="flex items-start gap-3">
        <x-exercise.thumb :exercise="$exercise" />

        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ $exercise->name }}</span>
                @if ($exercise->isCustom())
                    <flux:badge size="sm" color="sky">{{ __('Custom') }}</flux:badge>
                @endif
            </div>
            <flux:text class="text-sm">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</flux:text>

            @foreach ($conflicts as $conflict)
                <div class="flex items-center gap-1.5 text-sm" data-test="item-conflict">
                    <flux:badge size="sm" :color="$conflict['severity'] === 'avoid' ? 'red' : 'amber'" icon="exclamation-triangle">{{ $conflict['label'] }}</flux:badge>
                    <flux:text class="text-sm">{{ $conflict['name'] }}{{ $conflict['primary'] ? '' : ' · '.__('stabilizer') }}</flux:text>
                </div>
            @endforeach
        </div>

        {{-- Without a picture the thumb already is the body map. --}}
        @if (app(App\Services\ExerciseCatalog::class)->thumbnailFor($exercise))
            <span class="hidden sm:block"><x-exercise.body-map :exercise="$exercise" class="h-12" /></span>
        @endif
    </div>

    {{-- Two columns on phones (steppers side by side, then reps and load); one row from sm up. --}}
    <div class="grid grid-cols-2 items-end gap-x-4 gap-y-3 sm:flex sm:flex-wrap sm:gap-3">
        <flux:field>
            <flux:label>{{ __('Sets') }}</flux:label>
            <x-lab.number-stepper wire:model.live.debounce.600ms="sets" :label="__('Sets')" :min="1" :max="20" />
        </flux:field>

        <flux:field class="sm:order-last">
            <flux:label>{{ __('Rest') }}</flux:label>
            <x-lab.number-stepper wire:model.live.debounce.600ms="restSeconds" :label="__('Rest in seconds')" :min="0" :max="600" :step="15" suffix="s" />
        </flux:field>

        <flux:input wire:model.blur="reps" :label="__('Reps')" placeholder="10, 8-12" class="w-full sm:w-28" maxlength="20" />
        <flux:input wire:model.blur="load" :label="__('Load')" :placeholder="__('e.g., 20kg')" class="w-full sm:w-28" maxlength="30" />
    </div>

    <flux:input wire:model.blur="notes" :placeholder="__('Notes for this exercise, e.g., slow eccentric')" maxlength="500" size="sm" />
</div>
