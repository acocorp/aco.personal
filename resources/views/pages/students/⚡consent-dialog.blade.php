<?php

use App\Actions\Students\RecordHealthConsent;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog that records the consent for health information. Rendered once per
 * profile, outside the tabs, so the health panel, the follow-up and "What I need
 * to know" all open it (flux:modal.trigger name="health-consent").
 */
new class extends Component {
    #[Locked]
    public Student $student;

    public bool $consent = false;

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    public function recordConsent(RecordHealthConsent $recordConsent): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['consent' => ['accepted']]);

        $recordConsent->handle(Auth::user(), $this->student);

        $this->reset('consent');
        $this->dispatch('student-history-changed');
        $this->dispatch('student-consent-changed');

        Flux::modal('health-consent')->close();
        Flux::toast(variant: 'success', text: __('Consent recorded.'));
    }

    #[On('student-consent-changed')]
    public function refreshConsent(): void
    {
        $this->student->refresh();
    }
}; ?>

@php
    $minor = $student->isMinor();
@endphp

<div>
    @if (! $student->consent_at && auth()->user()->can('update', $student))
        <x-kronofit.dialog name="health-consent" :title="__('Record consent')" focusable>
            <form wire:submit="recordConsent" class="space-y-4">
                <p class="text-sm text-ink-muted">
                    {{ $minor ? __('This student is under :age. Brazilian law (LGPD) requires the consent of a parent or legal guardian.', ['age' => App\Models\Student::ADULT_AGE]) : __('KronoFit will store health information about this student, such as injuries and restrictions. Brazilian law (LGPD) requires their consent.') }}
                </p>

                <flux:checkbox
                    wire:model="consent"
                    :label="$minor ? __('The legal guardian agreed to have the student\'s health information recorded') : __('The student agreed to have their health information recorded')"
                    data-test="student-consent"
                />

                <x-kronofit.form-actions>
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit" data-test="consent-save">{{ __('Record consent') }}</flux:button>
                </x-kronofit.form-actions>
            </form>
        </x-kronofit.dialog>
    @endif
</div>
