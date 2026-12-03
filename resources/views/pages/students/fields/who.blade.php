@php
    $own = $own ?? false;
    $adultAge = App\Models\Student::ADULT_AGE;
@endphp

<div class="grid items-start gap-5 sm:grid-cols-2">
    <flux:input wire:model="form.name" :label="__('Name')" type="text" required :autofocus="! $own" :autocomplete="$own ? 'name' : 'off'" data-test="student-name" />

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
        x-effect="check($wire.form.birthDate)"
    >
        <x-aco.date-input wire:model="form.birthDate" :label="__('Birth date')" data-test="student-birth-date" />
        <p x-show="minor" x-cloak class="mt-2 text-xs text-ink-muted" data-test="student-minor-hint">
            {{ __('Under :age: the consent for health information is the legal guardian\'s.', ['age' => $adultAge]) }}
        </p>
    </div>
</div>

<flux:fieldset data-required data-test="student-contact">
    <flux:legend>{{ __('Contact') }}</flux:legend>
    <flux:description>{{ $own ? __('A phone or an e-mail is enough.') : __('A phone or an e-mail is enough to reach the student.') }}</flux:description>

    <div class="grid items-start gap-5 sm:grid-cols-2">
        <div class="space-y-2.5">
            <flux:field>
                <flux:label>{{ __('Phone') }}</flux:label>
                <flux:input
                    wire:model="form.phone"
                    type="tel"
                    inputmode="tel"
                    :autocomplete="$own ? 'tel' : 'off'"
                    placeholder="(11) 99999-9999"
                    mask:dynamic="$input.startsWith('+') ? '+999999999999999' : ($input.length > 14 ? '(99) 99999-9999' : '(99) 9999-99999')"
                    data-test="student-phone"
                />
            </flux:field>
            <flux:checkbox wire:model="form.whatsapp" :label="__('It is WhatsApp')" data-test="student-whatsapp" />
        </div>

        <flux:field>
            <flux:label>{{ __('E-mail') }}</flux:label>
            <flux:input wire:model="form.email" type="email" :autocomplete="$own ? 'email' : 'off'" autocapitalize="none" data-test="student-email" />
            <flux:error name="form.email" />
        </flux:field>
    </div>

    <flux:error name="form.phone" />
</flux:fieldset>
