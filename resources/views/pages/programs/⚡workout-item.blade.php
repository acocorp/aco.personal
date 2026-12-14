<?php

use App\Enums\Measure;
use App\Models\ProgramTemplate;
use App\Models\Technique;
use App\Models\WorkoutItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public WorkoutItem $item;

    /** @var list<array{name: string, severity: string, label: string, primary: bool}> */
    #[Locked]
    public array $conflicts = [];

    public int $sets = 3;

    public string $measure = 'reps';

    public string $reps = '';

    public int $seconds = 30;

    public string $load = '';

    public int $restSeconds = 60;

    public string $notes = '';

    public string $technique = '';

    public function mount(WorkoutItem $item, array $conflicts = []): void
    {
        $this->item = $item;
        $this->conflicts = $conflicts;
        $this->sets = $item->sets;
        $this->measure = $item->measure->value;
        $this->reps = (string) $item->reps;
        $this->seconds = $item->seconds ?? 30;
        $this->technique = (string) $item->technique_id;
        $this->load = (string) $item->load;
        $this->restSeconds = (int) $item->rest_seconds;
        $this->notes = (string) $item->notes;
    }

    public function updated(string $property): void
    {
        $owner = $this->item->workout?->owner();
        abort_if($owner === null, 404);
        Gate::authorize('update', $owner);

        $this->validate([
            'sets' => ['required', 'integer', 'min:1', 'max:20'],
            'measure' => ['required', Rule::enum(Measure::class)],
            'reps' => ['nullable', 'string', 'max:20'],
            'seconds' => ['required', 'integer', 'min:5', 'max:3600'],
            'technique' => ['nullable', 'integer', Rule::exists('techniques', 'id')],
            'load' => ['nullable', 'string', 'max:30'],
            'restSeconds' => ['required', 'integer', 'min:0', 'max:600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->item->update([
            'sets' => $this->sets,
            'measure' => $this->measure,
            'reps' => blank($this->reps) ? null : $this->reps,
            'seconds' => $this->seconds,
            'technique_id' => blank($this->technique) ? null : (int) $this->technique,
            'load' => blank($this->load) ? null : $this->load,
            'rest_seconds' => $this->restSeconds,
            'notes' => blank($this->notes) ? null : $this->notes,
        ]);

        if ($owner instanceof ProgramTemplate) {
            $owner->touch();
        }
    }
}; ?>

@php
    $exercise = $item->exercise();
    $field = 'text-2xs font-medium tracking-wide text-ink-subtle uppercase';
    $techniques = Technique::ordered();
    $chosen = $techniques->firstWhere('id', (int) $technique);
@endphp

<div class="min-w-0 flex-1 space-y-3">
    <div class="flex items-start gap-3">
        <x-exercise.thumb :exercise="$exercise" />

        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-medium text-ink">{{ $exercise->name }}</span>
                @if ($chosen)
                    <x-aco.badge tone="solid" data-test="item-technique">{{ $chosen->name }}</x-aco.badge>
                @endif
                @if ($exercise->isCustom())
                    <x-aco.badge tone="info">{{ __('Custom') }}</x-aco.badge>
                @endif
            </div>
            <p class="text-xs text-ink-subtle">{{ collect($exercise->primaryMuscles)->pluck('name')->implode(', ') }}</p>

            @if ($conflicts)
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($conflicts as $conflict)
                        <x-aco.badge :tone="$conflict['severity'] === 'avoid' ? 'danger' : 'warning'" icon="exclamation-triangle" data-test="item-conflict">
                            {{ $conflict['label'] }}: {{ $conflict['name'] }}{{ $conflict['primary'] ? '' : ' · '.__('stabilizer') }}
                        </x-aco.badge>
                    @endforeach
                </div>
            @endif
        </div>

        @if (app(App\Services\ExerciseCatalog::class)->thumbnailFor($exercise))
            <span class="hidden xl:block"><x-exercise.body-map :exercise="$exercise" class="h-11" /></span>
        @endif
    </div>

    <div class="grid grid-cols-2 items-end gap-x-3 gap-y-3 sm:flex sm:flex-wrap">
        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Sets') }}</div>
            <x-aco.stepper wire:model.live.debounce.600ms="sets" :label="__('Sets')" :min="1" :max="20" size="sm" />
        </div>

        <div class="space-y-1">
            <x-aco.toggle wire:model.live="measure" :name="'measure-'.$item->id" :label="__('Measure')" :options="[Measure::Reps->value => Measure::Reps->label(), Measure::Time->value => Measure::Time->label()]" data-test="item-measure" />
            @if ($measure === Measure::Time->value)
                <x-aco.stepper wire:model.live.debounce.600ms="seconds" :label="__('Time in seconds')" :min="5" :max="3600" :step="5" suffix="s" size="sm" />
            @else
                <flux:input wire:model.blur="reps" :aria-label="__('Reps')" placeholder="10, 8-12" size="sm" class="w-full sm:w-24" maxlength="20" />
            @endif
        </div>

        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Load') }}</div>
            <flux:input wire:model.blur="load" :aria-label="__('Load')" :placeholder="__('e.g., 20kg')" size="sm" class="w-full sm:w-24" maxlength="30" />
        </div>

        <div class="space-y-1">
            <div class="{{ $field }}" aria-hidden="true">{{ __('Rest') }}</div>
            @if ($item->linked)
                <div class="flex h-8 min-w-24 items-center justify-center rounded-lg border border-line px-3 text-xs text-ink-subtle" data-test="rest-in-block">{{ __('in the block') }}</div>
            @else
                <x-aco.stepper wire:model.live.debounce.600ms="restSeconds" :label="__('Rest in seconds')" :min="0" :max="600" :step="15" suffix="s" size="sm" />
            @endif
        </div>

        <div class="space-y-1">
            <div class="flex items-center gap-1">
                <div class="{{ $field }}" aria-hidden="true">{{ __('Technique') }}</div>
                <x-aco.info :label="__('What each technique is')" data-test="techniques-info">
                    <dl class="space-y-2.5">
                        @foreach ($techniques as $option)
                            <div>
                                <dt class="font-medium">{{ $option->name }}</dt>
                                <dd class="text-[13px] text-ink-muted">{{ $option->description }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-aco.info>
            </div>
            <flux:select wire:model.live="technique" size="sm" :aria-label="__('Technique')" class="sm:w-36" data-test="item-technique-select">
                <flux:select.option value="">{{ __('Normal') }}</flux:select.option>
                @foreach ($techniques as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <x-aco.loading target="sets,measure,reps,seconds,load,restSeconds,technique,notes" class="col-span-2 pb-2 sm:col-span-1">{{ __('Saving…') }}</x-aco.loading>
    </div>

    <flux:input wire:model.blur="notes" :aria-label="__('Notes')" :placeholder="__('Notes for this exercise, e.g., slow eccentric')" maxlength="500" size="sm" />
    <flux:error name="sets" /><flux:error name="reps" /><flux:error name="seconds" /><flux:error name="technique" /><flux:error name="load" /><flux:error name="restSeconds" /><flux:error name="notes" />
</div>
