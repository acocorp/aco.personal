<?php

use App\Actions\Students\AccessLink;
use App\Actions\Students\Create;
use App\Concerns\StudentValidationRules;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Livewire\Concerns\WithSteps;
use App\Livewire\Forms;
use App\Models\ProfileTemplate;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New student')] class extends Component {
    use InteractsWithTrainers, StudentValidationRules, WithSteps;

    public Forms\Student $form;

    public ?int $responsibleId = null;

    public string $templateId = '';

    #[Locked]
    public string $backUrl = '';

    #[Locked]
    public ?int $createdId = null;

    #[Locked]
    public ?string $link = null;

    public function mount(): void
    {
        Gate::authorize('create', Student::class);

        $this->responsibleId = Auth::id();

        $fallback = route('students.index');
        $previous = url()->previous($fallback);
        $this->backUrl = str_starts_with($previous, url('/').'/') && $previous !== url()->current() ? $previous : $fallback;
    }

    /**
     * @return array<string, list<string>>
     */
    protected function steps(): array
    {
        return [
            'who' => ['name', 'birthDate', 'phone', 'whatsapp', 'email', 'responsibleId'],
            'context' => ['goals', 'goal', 'templateId'],
        ];
    }

    /**
     * @return Collection<int, ProfileTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProfileTemplate::orderBy('name')->get(['id', 'name', 'tags']);
    }

    #[Computed]
    public function created(): ?Student
    {
        return $this->createdId === null ? null : Student::find($this->createdId);
    }

    protected function rules(): array
    {
        $teamId = Auth::user()->current_team_id;

        return [
            'responsibleId' => $this->responsibleRules($teamId),
            'templateId' => $this->profileTemplateRules($teamId),
        ];
    }

    public function next(): void
    {
        $this->advance();
    }

    public function save(Create $createStudent, AccessLink $accessLink): void
    {
        Gate::authorize('create', Student::class);

        try {
            $validated = $this->validate();
        } catch (ValidationException $e) {
            $this->backTo($e);

            throw $e;
        }

        $student = $createStudent->handle(Auth::user(), [
            ...$validated,
            'templateId' => filled($validated['templateId'] ?? null) ? (int) $validated['templateId'] : null,
        ]);

        $this->createdId = $student->id;
        $this->link = $accessLink->handle($student);
    }
}; ?>

@php
    $created = $this->created;
@endphp

<x-aco.page width="form" :title="__('New student')" :description="__('The basics and a contact. The student checks it and fills in the rest on their link.')">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="text-ink-muted">{{ __('New student') }}</span>
    </x-slot:context>

    <x-aco.steps :current="$created ? 3 : $this->stepNumber()" :total="3" />

    @if ($created)
        <section class="mt-8 space-y-6" data-test="student-created">
            <header class="space-y-1.5">
                <span class="mb-4 grid size-12 place-items-center rounded-full bg-selected text-success">
                    <flux:icon.check-circle />
                </span>
                <h2 class="headline text-[1.75rem] leading-8 text-ink">{{ __(':name added', ['name' => $created->name]) }}</h2>
                <p class="text-sm text-ink-muted">{{ __('Send the link: they check their details, authorize the health information and create a password.') }}</p>
            </header>

            <x-student.share-link :student="$created" :link="$link" size="sm" variant="filled" />

            <x-aco.form-actions>
                <flux:button variant="ghost" icon="plus" :href="route('students.create')" wire:navigate class="me-auto" data-test="student-another">{{ __('Add another') }}</flux:button>
                <flux:button variant="primary" icon-trailing="arrow-right" :href="route('students.show', $created)" wire:navigate data-test="student-open">{{ __('Open profile') }}</flux:button>
            </x-aco.form-actions>
        </section>
    @elseif ($step === 'who')
        <x-aco.step class="mt-8" name="who" :title="__('Who they are')" :description="__('How to find and reach the student.')" :back="false" :cancel="$backUrl">
            <div class="space-y-5">
                @include('pages.students.fields.who')
                @include('pages.students.fields.follow-up')
            </div>
        </x-aco.step>
    @else
        <x-aco.step class="mt-8" name="context" action="save" :title="__('Initial context')" :description="__('Optional. The student checks the goals on their link.')" :label="__('Add student')">
            <div class="space-y-5">
                @include('pages.students.fields.context', ['withTemplate' => true])
            </div>

            <p class="flex items-start gap-2 text-xs text-ink-subtle">
                <flux:icon.shield-check variant="micro" class="mt-px size-3.5 shrink-0" />
                {{ __('By adding the student, you confirm they (or their legal guardian, when a minor) agreed to have health information, such as injuries and restrictions, recorded here.') }}
            </p>
        </x-aco.step>
    @endif
</x-aco.page>
