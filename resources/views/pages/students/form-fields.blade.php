{{-- Shared fields for the create and edit student pages. Expects the InteractsWithTeamPersonals trait. --}}
<flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="off" data-test="student-name" />

<div class="grid gap-6 sm:grid-cols-2">
    <flux:input wire:model="phone" :label="__('Phone')" type="tel" autocomplete="off" placeholder="(11) 99999-9999" />
    <flux:input wire:model="birthDate" :label="__('Birth date')" type="date" />
</div>

<flux:textarea wire:model="goal" :label="__('Goal')" :placeholder="__('e.g., lose weight, run a 10k, recover from a knee injury')" rows="3" />

@if ($this->managesTeam)
    <flux:select wire:model="personalId" :label="__('Personal trainer')" data-test="student-personal">
        @foreach ($this->personals as $personal)
            <flux:select.option :value="$personal->id">{{ $personal->name }}</flux:select.option>
        @endforeach
    </flux:select>
@endif
