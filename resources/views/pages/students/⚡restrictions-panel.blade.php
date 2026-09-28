<?php

use App\Actions\Students\RecordHealthConsent;
use App\Actions\Students\RevokeHealthConsent;
use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Models\Student;
use App\Models\StudentRestriction;
use App\Services\KronoGymApi;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * The student's health area: the consent on record, then the restrictions. New
 * health information needs the consent first (StudentPolicy::recordHealth), so
 * the consent is asked here, where health information comes in, not at sign-up.
 */
new class extends Component {
    public Student $student;

    public bool $consent = false;

    /** Option key in the form "{target_type}:{slug}". */
    public string $target = '';

    public string $severity = 'avoid';

    public string $note = '';

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    public function recordConsent(RecordHealthConsent $recordConsent): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['consent' => ['accepted']]);

        $recordConsent->handle(Auth::user(), $this->student);

        $this->reset('consent');
        unset($this->consentRecord);
        $this->dispatch('student-history-changed');

        Flux::modal('health-consent')->close();
        Flux::toast(variant: 'success', text: __('Consent recorded.'));
    }

    public function revokeConsent(RevokeHealthConsent $revokeConsent): void
    {
        Gate::authorize('update', $this->student);

        $revokeConsent->handle(Auth::user(), $this->student);

        unset($this->consentRecord);
        $this->dispatch('student-history-changed');

        Flux::toast(text: __('Consent withdrawn.'));
    }

    public function add(): void
    {
        Gate::authorize('recordHealth', $this->student);

        $this->validate([
            'target' => ['required', Rule::in($this->targets->keys()->all())],
            'severity' => ['required', Rule::enum(RestrictionSeverity::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        [$type, $slug] = explode(':', $this->target, 2);

        $restriction = $this->student->restrictions()->updateOrCreate(
            ['target_type' => $type, 'target_slug' => $slug],
            [
                'target_name' => $this->targets[$this->target],
                'severity' => $this->severity,
                'note' => blank($this->note) ? null : $this->note,
            ],
        );

        $this->logRestriction($restriction->wasRecentlyCreated ? 'restriction_added' : 'restriction_updated', $restriction);

        $this->reset('target', 'note');
        $this->severity = RestrictionSeverity::Avoid->value;
        unset($this->restrictions);
    }

    public function remove(int $restrictionId): void
    {
        Gate::authorize('update', $this->student);

        $restriction = $this->student->restrictions()->findOrFail($restrictionId);
        $restriction->delete();

        $this->logRestriction('restriction_removed', $restriction);

        unset($this->restrictions);
    }

    /**
     * Timeline entry on the student. The free-text note stays out of the log.
     */
    private function logRestriction(string $event, StudentRestriction $restriction): void
    {
        activity()
            ->performedOn($this->student)
            ->causedBy(Auth::user())
            ->event($event)
            ->withProperties([
                'target_name' => $restriction->target_name,
                'severity' => $restriction->severity->value,
            ])
            ->log($event);

        $this->dispatch('student-history-changed');
    }

    /**
     * Selectable targets: muscle groups first, then individual muscles.
     *
     * @return Collection<string, string>
     */
    #[Computed]
    public function targets(): Collection
    {
        $api = app(KronoGymApi::class);

        $groups = $api->muscleGroups()
            ->mapWithKeys(fn (string $label, string $slug) => [RestrictionTarget::MuscleGroup->value.':'.$slug => $label]);

        $muscles = $api->muscles()
            ->mapWithKeys(fn (array $muscle) => [RestrictionTarget::Muscle->value.':'.$muscle['slug'] => $muscle['name']]);

        return $groups->merge($muscles);
    }

    #[Computed]
    public function restrictions(): Collection
    {
        return $this->student->restrictions()->get();
    }

    /**
     * The latest consent recorded in the student's history: who recorded it, and
     * whether a legal guardian gave it. Students signed up before the consent moved
     * here have none; their consent came with the sign-up.
     */
    #[Computed]
    public function consentRecord(): ?Activity
    {
        return Activity::query()->forSubject($this->student)->where('event', 'consent_recorded')->with('causer')->latest('id')->first();
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $student);
    $minor = $student->isMinor();
    $record = $student->consent_at ? $this->consentRecord : null;
@endphp

<x-kronofit.section :title="__('Health and restrictions')" :description="__('Muscles or regions to avoid or train with caution. They are checked when you build a workout.')">
    @if ($student->consent_at)
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-ink-subtle" data-test="health-consent">
            <p class="flex items-start gap-1.5">
                <flux:icon.shield-check variant="micro" class="mt-px size-3.5 shrink-0 text-success" />
                <span>
                    {{ $record?->causer ? __('Consent recorded on :date by :name.', ['date' => $student->consent_at->format('d/m/Y'), 'name' => $record->causer->name]) : __('Consent recorded on :date.', ['date' => $student->consent_at->format('d/m/Y')]) }}
                    @if ($record?->getProperty('by_guardian'))
                        {{ __('Given by the legal guardian.') }}
                    @endif
                </span>
            </p>
            @if ($canEdit)
                <flux:button
                    size="xs"
                    variant="ghost"
                    wire:click="revokeConsent"
                    wire:kf-confirm="{{ __('Withdraw the health consent?') }}"
                    data-confirm-body="{{ __('You will not be able to record new health information. What is already recorded stays until you remove it.') }}"
                    data-confirm-label="{{ __('Withdraw') }}"
                    data-test="consent-revoke"
                >{{ __('Withdraw consent') }}</flux:button>
            @endif
        </div>
    @else
        <x-kronofit.alert tone="neutral" icon="shield-check" :title="__('No consent for health information yet')" data-test="health-consent">
            {{ $minor ? __('This student is under :age. Brazilian law (LGPD) requires the consent of a parent or legal guardian before recording injuries and restrictions.', ['age' => App\Models\Student::ADULT_AGE]) : __('Brazilian law (LGPD) requires the student\'s consent before recording injuries and restrictions.') }}
            @if ($canEdit)
                <x-slot:actions>
                    <flux:modal.trigger name="health-consent">
                        <flux:button size="sm" data-test="consent-open">{{ __('Record consent') }}</flux:button>
                    </flux:modal.trigger>
                </x-slot:actions>
            @endif
        </x-kronofit.alert>
    @endif

    @if ($this->restrictions->isEmpty())
        <p class="text-sm text-ink-subtle" data-test="student-restrictions">{{ __('No restrictions recorded.') }}</p>
    @else
        <x-kronofit.rows data-test="student-restrictions">
            @foreach ($this->restrictions as $restriction)
                <x-kronofit.row dense wire:key="restriction-{{ $restriction->id }}">
                    <x-slot:leading><x-kronofit.status :value="$restriction->severity" /></x-slot:leading>
                    {{ $restriction->target_name }}@if ($restriction->target_type === App\Enums\RestrictionTarget::MuscleGroup) <span class="font-normal text-ink-subtle">· {{ __('whole region') }}</span>@endif
                    @if ($restriction->note)
                        <x-slot:meta><span class="whitespace-normal">{{ $restriction->note }}</span></x-slot:meta>
                    @endif
                    @can('update', $student)
                        <x-slot:trailing>
                            <x-kronofit.icon-button
                                icon="x-mark"
                                :label="__('Remove :name', ['name' => $restriction->target_name])"
                                wire:click="remove({{ $restriction->id }})"
                                wire:kf-confirm="{{ __('Remove the restriction on :name?', ['name' => $restriction->target_name]) }}"
                                data-confirm-label="{{ __('Remove') }}"
                            />
                        </x-slot:trailing>
                    @endcan
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    @endif

    @can('recordHealth', $student)
        @if ($this->targets->isEmpty())
            <x-kronofit.alert tone="warning">{{ __('The muscle list is unavailable right now. Try again in a few minutes.') }}</x-kronofit.alert>
        @else
            <x-kronofit.panel>
                <form wire:submit="add" class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                        <flux:select wire:model="target" :label="__('Muscle or region')" :placeholder="__('Choose')" data-test="restriction-target">
                            @foreach ($this->targets as $key => $label)
                                <flux:select.option :value="$key">{{ str_starts_with($key, 'muscle_group:') ? __('Region: :name', ['name' => $label]) : $label }}</flux:select.option>
                            @endforeach
                        </flux:select>

                        <flux:field>
                            <flux:label>{{ __('Severity') }}</flux:label>
                            <x-kronofit.segmented wire:model="severity" size="base" :label="__('Severity')" :options="collect(App\Enums\RestrictionSeverity::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
                        </flux:field>
                    </div>

                    <flux:input wire:model="note" :label="__('Note')" :placeholder="__('e.g., herniated disc L4-L5, cleared by the doctor for light load')" />

                    <div class="flex justify-end">
                        <flux:button type="submit" icon="plus" size="sm" data-test="restriction-add">{{ __('Add restriction') }}</flux:button>
                    </div>
                </form>
            </x-kronofit.panel>
        @endif
    @endcan

    @if ($canEdit && ! $student->consent_at)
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
</x-kronofit.section>
