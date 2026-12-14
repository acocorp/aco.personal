@php
    $withTemplate = $withTemplate ?? false;
@endphp

<x-client.goal-picker :label="__('Goals')" />

<flux:textarea
    wire:model="form.goal"
    :label="in_array(App\Enums\ClientGoal::Other->value, $this->form->goals, true) ? __('What is the other goal? And any details') : __('Goal details')"
    :placeholder="__('e.g., lose 10 kg by summer, run a 10k')"
    rows="2"
    data-test="client-goal"
/>

@if ($withTemplate && $this->templates->isNotEmpty())
    <flux:field>
        <flux:label>{{ __('What is this client like?') }}</flux:label>
        <flux:description>{{ __('Optional. A profile adds common tags, which you adjust later.') }}</flux:description>

        @if ($this->templates->count() <= 8)
            <div role="radiogroup" aria-label="{{ __('Profile') }}" class="flex flex-wrap gap-1.5" data-test="client-templates">
                <x-aco.filter-chip as="radio" name="templateId" value="" wire:model="templateId">{{ __('None') }}</x-aco.filter-chip>
                @foreach ($this->templates as $template)
                    <x-aco.filter-chip as="radio" name="templateId" value="{{ $template->id }}" wire:model="templateId" wire:key="template-{{ $template->id }}" data-test="client-template-{{ $template->id }}">{{ $template->name }}</x-aco.filter-chip>
                @endforeach
            </div>
        @else
            <flux:select wire:model="templateId" :aria-label="__('Profile')" data-test="client-templates">
                <flux:select.option value="">{{ __('None') }}</flux:select.option>
                @foreach ($this->templates as $template)
                    <flux:select.option :value="$template->id">{{ $template->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        @foreach ($this->templates as $template)
            @if ($template->tags !== [])
                <p x-show="$wire.templateId == '{{ $template->id }}'" x-cloak class="text-xs text-ink-muted" wire:key="template-tags-{{ $template->id }}">
                    {{ __('Adds the tags: :tags', ['tags' => implode(' · ', $template->tags)]) }}
                </p>
            @endif
        @endforeach

        <flux:error name="templateId" />
    </flux:field>
@endif
