{{--
    Shared sections of the create and edit student pages. Expects the InteractsWithTeamPersonals trait.
    withTemplate adds the starting profile (create, with a templates computed); withStatus adds the status (edit).
--}}
@php
    $withTemplate = $withTemplate ?? false;
    $withStatus = $withStatus ?? false;
    $adultAge = App\Models\Student::ADULT_AGE;
@endphp

<x-aco.form-section :title="__('Who they are')" :description="__('How to find and reach the student.')">
    <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="off" data-test="student-name" />

    <div class="grid gap-5 sm:grid-cols-2">
        {{-- Minors: the hint says who will consent to health information later. --}}
        <div
            x-data="{
                minor: false,
                check(value) {
                    const born = new Date(value + 'T00:00');
                    if (! value || isNaN(born)) { this.minor = false; return; }
                    born.setFullYear(born.getFullYear() + {{ $adultAge }});
                    this.minor = born > new Date();
                },
            }"
            x-effect="check($wire.birthDate)"
        >
            <flux:input wire:model="birthDate" :label="__('Birth date')" type="date" data-test="student-birth-date" />
            <p x-show="minor" x-cloak class="mt-2 text-xs text-ink-muted" data-test="student-minor-hint">
                {{ __('Under :age: health information will need the consent of a legal guardian.', ['age' => $adultAge]) }}
            </p>
        </div>

        <div>
            <flux:input
                wire:model="phone"
                :label="__('Phone / WhatsApp')"
                type="tel"
                inputmode="tel"
                autocomplete="off"
                placeholder="(11) 99999-9999"
                mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
                data-test="student-phone"
            />
        </div>
    </div>
</x-aco.form-section>

<x-aco.form-section :title="__('Initial context')" :description="__('What you already know. The rest comes as you train them.')">
    <x-student.goal-picker />

    <flux:textarea
        wire:model="goal"
        :label="in_array(App\Enums\StudentGoal::Other->value, $this->goals, true) ? __('What is the other goal? And any details') : __('Goal details')"
        :placeholder="__('e.g., lose 10 kg by summer, run a 10k')"
        rows="2"
        data-test="student-goal"
    />

    @if ($withTemplate && $this->templates->isNotEmpty())
        <flux:field>
            <flux:label>{{ __('What is this student like?') }}</flux:label>
            <flux:description>{{ __('Optional. A profile adds common tags, which you adjust later.') }}</flux:description>

            @if ($this->templates->count() <= 8)
                <div role="radiogroup" aria-label="{{ __('Profile') }}" class="flex flex-wrap gap-1.5" data-test="student-templates">
                    <x-aco.filter-chip as="radio" name="templateId" value="" wire:model="templateId">{{ __('None') }}</x-aco.filter-chip>
                    @foreach ($this->templates as $template)
                        <x-aco.filter-chip as="radio" name="templateId" value="{{ $template->id }}" wire:model="templateId" wire:key="template-{{ $template->id }}" data-test="student-template-{{ $template->id }}">{{ $template->name }}</x-aco.filter-chip>
                    @endforeach
                </div>
            @else
                <flux:select wire:model="templateId" :aria-label="__('Profile')" data-test="student-templates">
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
</x-aco.form-section>

@if ($this->choosesPersonal || $withStatus)
    <x-aco.form-section :title="__('Follow-up')" :description="$withStatus ? __('Who trains them, and whether they are active.') : __('Who trains them.')">
        @if ($this->choosesPersonal)
            <flux:select wire:model="personalId" :label="__('Personal trainer')" data-test="student-personal">
                @foreach ($this->personals as $personal)
                    <flux:select.option :value="$personal->id">{{ $personal->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        @if ($withStatus)
            <flux:field>
                <flux:label>{{ __('Status') }}</flux:label>
                <x-aco.segmented wire:model="status" size="base" :label="__('Status')" :options="collect(App\Enums\StudentStatus::editable())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
                <flux:description>{{ __('Inactive students leave the lists and the agenda, and keep their history.') }}</flux:description>
            </flux:field>
        @endif
    </x-aco.form-section>
@endif
