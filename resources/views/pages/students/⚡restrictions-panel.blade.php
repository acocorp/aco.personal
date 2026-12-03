<?php

use App\Actions\Students\CreateConsentLink;
use App\Actions\Students\RevokeHealthConsent;
use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Models\ShareLink;
use App\Models\Student;
use App\Models\StudentRestriction;
use App\Services\AcoApi;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

new class extends Component {
    public Student $student;

    public string $target = '';

    public string $severity = 'avoid';

    public string $note = '';

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    #[On('student-consent-changed')]
    public function refreshConsent(): void
    {
        $this->student->refresh();
        unset($this->consentRecord, $this->consentLink);
    }

    public function createConsentLink(CreateConsentLink $createConsentLink): void
    {
        Gate::authorize('update', $this->student);

        if ($this->student->consent_at !== null) {
            return;
        }

        $createConsentLink->handle($this->student, Auth::user());

        unset($this->consentLink);
        Flux::toast(variant: 'success', text: __('Link created. Copy it and send it to the student.'));
    }

    public function revokeConsent(RevokeHealthConsent $revokeConsent): void
    {
        Gate::authorize('update', $this->student);

        $revokeConsent->handle(Auth::user(), $this->student);

        unset($this->consentRecord);
        $this->dispatch('student-history-changed');
        $this->dispatch('student-consent-changed');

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
     * @return Collection<string, string>
     */
    #[Computed]
    public function targets(): Collection
    {
        $api = app(AcoApi::class);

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

    #[Computed]
    public function consentRecord(): ?Activity
    {
        return Activity::query()->forSubject($this->student)->where('event', 'consent_recorded')->with('causer')->latest('id')->first();
    }

    #[Computed]
    public function consentLink(): ?ShareLink
    {
        return $this->student->consentLinks()->active()->latest('id')->first();
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $student);
    $minor = $student->isMinor();
    $record = $student->consent_at ? $this->consentRecord : null;
    $consentDate = $student->consent_at?->format('d/m/Y');
    $byStudent = $record !== null && ($record->getProperty('at_signup') || $record->getProperty('through_link'));
    $consentLine = match (true) {
        $record === null => __('Consent recorded on :date.', ['date' => $consentDate]),
        $byStudent => $record->getProperty('by_guardian')
            ? __('Consent given by the legal guardian on :date.', ['date' => $consentDate])
            : __('Consent given by the student on :date.', ['date' => $consentDate]),
        $record->getProperty('at_creation') && $record->causer !== null => __('Consent confirmed by :name when adding the student, on :date.', ['name' => $record->causer->name, 'date' => $consentDate]),
        $record->causer !== null => __('Consent recorded on :date by :name.', ['date' => $consentDate, 'name' => $record->causer->name]),
        default => __('Consent recorded on :date.', ['date' => $consentDate]),
    };
    $byGuardian = $record?->getProperty('by_guardian') && ! $byStudent;
    $consentLink = $canEdit && ! $student->consent_at ? $this->consentLink : null;
@endphp

<x-aco.section :title="__('Health and restrictions')" :description="__('Checked when you build a workout.')">
    @unless ($student->consent_at)
        <x-aco.alert tone="neutral" icon="shield-check" :title="__('No consent for health information')" data-test="health-consent">
            {{ $minor ? __('This student is under :age: only a parent or legal guardian can authorize it. Without it, Brazilian law (LGPD) does not allow recording injuries and restrictions.', ['age' => App\Models\Student::ADULT_AGE]) : __('Only the student can authorize it. Without it, Brazilian law (LGPD) does not allow recording injuries and restrictions.') }}

            @if ($consentLink)
                <div class="mt-3 space-y-2" data-test="consent-link">
                    <flux:input :value="$consentLink->url()" :aria-label="__('Authorization link')" readonly copyable data-test="consent-link-url" />
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="flex items-center gap-1.5 text-xs text-ink-subtle" data-test="consent-link-expires">
                            <flux:icon.clock variant="micro" class="size-3.5 shrink-0" />
                            {{ __('Send it to the student. Opens until :date at :time, once.', ['date' => $consentLink->expires_at->format('d/m'), 'time' => $consentLink->expires_at->format('H:i')]) }}
                        </p>
                        @if ($whatsapp = $student->whatsappUrl())
                            <flux:button
                                size="xs"
                                variant="ghost"
                                icon="chat-bubble-left-ellipsis"
                                :href="$whatsapp.'?text='.rawurlencode(__('Hi, :name! To record your health information (injuries, pain and limitations) and take it into account in your workouts, I need your authorization: :url', ['name' => Illuminate\Support\Str::before($student->name, ' ') ?: $student->name, 'url' => $consentLink->url()]))"
                                target="_blank"
                                rel="noopener"
                                data-test="consent-link-whatsapp"
                            >{{ __('Send on WhatsApp') }}</flux:button>
                        @endif
                    </div>
                </div>
            @endif

            @if ($canEdit && ! $consentLink)
                <x-slot:actions>
                    <flux:button size="sm" icon="link" wire:click="createConsentLink" data-test="consent-link-create">{{ __('Create authorization link') }}</flux:button>
                </x-slot:actions>
            @endif
        </x-aco.alert>
    @endunless

    @if ($student->consent_at || $this->restrictions->isNotEmpty())
        <div class="divide-y divide-line overflow-hidden rounded-lg border border-line bg-surface" x-data="{ adding: false }">
            @if ($this->restrictions->isEmpty())
                <p class="px-4 py-3 text-sm text-ink-subtle" data-test="student-restrictions">{{ __('No restrictions recorded.') }}</p>
            @else
                <x-aco.rows flush data-test="student-restrictions">
                    @foreach ($this->restrictions as $restriction)
                        <x-aco.row wire:key="restriction-{{ $restriction->id }}">
                            <x-slot:leading><x-aco.status :value="$restriction->severity" /></x-slot:leading>
                            {{ $restriction->target_name }}@if ($restriction->target_type === App\Enums\RestrictionTarget::MuscleGroup) <span class="font-normal text-ink-subtle">· {{ __('whole region') }}</span>@endif
                            @if ($restriction->note)
                                <x-slot:meta><span class="whitespace-normal">{{ $restriction->note }}</span></x-slot:meta>
                            @endif
                            @if ($canEdit)
                                <x-slot:trailing>
                                    <x-aco.icon-button
                                        icon="x-mark"
                                        :label="__('Remove :name', ['name' => $restriction->target_name])"
                                        wire:click="remove({{ $restriction->id }})"
                                        wire:aco-confirm="{{ __('Remove the restriction on :name?', ['name' => $restriction->target_name]) }}"
                                        data-confirm-label="{{ __('Remove') }}"
                                    />
                                </x-slot:trailing>
                            @endif
                        </x-aco.row>
                    @endforeach
                </x-aco.rows>
            @endif

            @can('recordHealth', $student)
                @if ($this->targets->isEmpty())
                    <div class="p-3">
                        <x-aco.alert tone="warning">{{ __('The muscle list is unavailable right now. Try again in a few minutes.') }}</x-aco.alert>
                    </div>
                @else
                    <div x-show="! adding" class="px-2 py-2">
                        <flux:button size="sm" variant="ghost" icon="plus" x-on:click="adding = true" data-test="restriction-new">{{ __('Add restriction') }}</flux:button>
                    </div>

                    <form x-show="adding" x-cloak wire:submit="add" class="space-y-4 p-4">
                        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                            <flux:select wire:model="target" :label="__('Muscle or region')" :placeholder="__('Choose')" data-test="restriction-target">
                                @foreach ($this->targets as $key => $label)
                                    <flux:select.option :value="$key">{{ str_starts_with($key, 'muscle_group:') ? __('Region: :name', ['name' => $label]) : $label }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:field>
                                <flux:label>{{ __('Severity') }}</flux:label>
                                <x-aco.segmented wire:model="severity" size="base" :label="__('Severity')" :options="collect(App\Enums\RestrictionSeverity::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
                            </flux:field>
                        </div>

                        <flux:input wire:model="note" :label="__('Note')" :placeholder="__('e.g., herniated disc L4-L5, cleared by the doctor for light load')" />

                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" x-on:click="adding = false">{{ __('Cancel') }}</flux:button>
                            <flux:button type="submit" icon="plus" size="sm" data-test="restriction-add">{{ __('Add restriction') }}</flux:button>
                        </div>
                    </form>
                @endif
            @endcan

            @if ($student->consent_at)
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 bg-surface-2 px-4 py-2 text-xs text-ink-subtle" data-test="health-consent">
                    <p class="flex items-start gap-1.5">
                        <flux:icon.shield-check variant="micro" class="mt-px size-3.5 shrink-0 text-success" />
                        <span>
                            {{ $consentLine }}
                            @if ($byGuardian)
                                {{ __('Given by the legal guardian.') }}
                            @endif
                        </span>
                    </p>
                    @if ($canEdit)
                        <flux:button
                            size="xs"
                            variant="ghost"
                            wire:click="revokeConsent"
                            wire:aco-confirm="{{ __('Withdraw the health consent?') }}"
                            data-confirm-body="{{ __('You will not be able to record new health information until the student authorizes again, on a new link. What is already recorded stays until you remove it.') }}"
                            data-confirm-label="{{ __('Withdraw') }}"
                            data-test="consent-revoke"
                        >{{ __('Withdraw consent') }}</flux:button>
                    @endif
                </div>
            @endif
        </div>
    @endif
</x-aco.section>
