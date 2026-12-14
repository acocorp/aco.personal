@php
    $withStatus = $withStatus ?? false;
@endphp

@if ($this->choosesResponsible)
    <flux:select wire:model="responsibleId" :label="__('Responsible')" :description="__('Only the owner and the responsible see the student.')" data-test="student-responsible">
        <flux:select.option value="">{{ __('No responsible') }}</flux:select.option>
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
