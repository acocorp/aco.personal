@php
    $withStatus = $withStatus ?? false;
@endphp

@if ($this->choosesTrainer)
    <flux:select wire:model="trainerId" :label="__('Personal trainer')" data-test="student-trainer">
        @foreach ($this->trainers as $trainer)
            <flux:select.option :value="$trainer->id">{{ $trainer->name }}</flux:select.option>
        @endforeach
    </flux:select>
@endif

@if ($withStatus)
    <flux:field>
        <flux:label>{{ __('Status') }}</flux:label>
        <x-aco.segmented wire:model="status" size="base" :label="__('Status')" :options="collect(App\Enums\StudentStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
        <flux:description>{{ __('Inactive students leave the lists and the agenda, and keep their history.') }}</flux:description>
    </flux:field>
@endif
