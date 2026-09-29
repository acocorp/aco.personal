{{--
    A phase's start and length, for a component using ChoosesPhasePeriod: the start,
    then Days · Weeks · Months with a stepper and the day it ends, or Date with an
    end date field. startsHint (optional) says why the start is that day.
--}}
<flux:field>
    <flux:label>{{ __('Starts on') }}</flux:label>
    <flux:input wire:model.live="startsOn" type="date" required data-test="period-starts-on" />
    @if (! empty($startsHint))
        <flux:description data-test="period-starts-hint">{{ $startsHint }}</flux:description>
    @endif
    <flux:error name="startsOn" />
</flux:field>

<flux:field>
    <flux:label>{{ __('Duration') }}</flux:label>
    <x-kronofit.segmented
        wire:model.live="durationUnit"
        size="base"
        full
        :label="__('Duration')"
        :options="collect(App\Enums\DurationUnit::cases())->mapWithKeys(fn ($unit) => [$unit->value => $unit->label()])->put('date', __('Date'))->all()"
        data-test="period-unit"
    />
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        @if ($durationUnit === 'date')
            <flux:input wire:model="endsOn" wire:key="period-ends-on" type="date" :min="$startsOn" :aria-label="__('Ends on')" class="w-full" data-test="period-ends-on" />
        @else
            <x-kronofit.stepper wire:model.live.debounce.300ms="durationAmount" wire:key="period-amount-{{ $durationUnit }}" :label="__('Duration')" :min="1" :max="(App\Enums\DurationUnit::tryFrom($durationUnit) ?? App\Enums\DurationUnit::Weeks)->max()" />
            @if ($this->periodEnd)
                <span class="text-sm text-ink-muted" data-test="period-ends-hint">{{ __('Ends on :date.', ['date' => $this->periodEnd->format('d/m/Y')]) }}</span>
            @endif
        @endif
    </div>
    <flux:error name="durationAmount" />
    <flux:error name="endsOn" />
</flux:field>
