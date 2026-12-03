<?php

use App\Actions\Students\Create;
use App\Concerns\StudentValidationRules;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Livewire\Forms;
use App\Models\ProfileTemplate;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New student')] class extends Component {
    use InteractsWithTrainers, StudentValidationRules;

    public Forms\Student $form;

    public ?int $trainerId = null;

    public string $templateId = '';

    #[Locked]
    public string $backUrl = '';

    public function mount(): void
    {
        Gate::authorize('create', Student::class);

        $this->trainerId = Auth::id();

        $fallback = route('students.index');
        $previous = url()->previous($fallback);
        $this->backUrl = str_starts_with($previous, url('/').'/') && $previous !== url()->current() ? $previous : $fallback;
    }

    /**
     * @return Collection<int, ProfileTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProfileTemplate::orderBy('name')->get(['id', 'name', 'tags']);
    }

    protected function rules(): array
    {
        $teamId = Auth::user()->current_team_id;

        return [
            'trainerId' => $this->trainerRules($teamId),
            'templateId' => $this->profileTemplateRules($teamId),
        ];
    }

    public function save(Create $createStudent): void
    {
        Gate::authorize('create', Student::class);

        $validated = $this->validate();

        $student = $createStudent->handle(Auth::user(), [
            ...$validated,
            'templateId' => filled($validated['templateId'] ?? null) ? (int) $validated['templateId'] : null,
        ]);

        Flux::toast(variant: 'success', text: __('Student created.'));

        $this->redirectRoute('students.show', $student, navigate: true);
    }
}; ?>

<x-aco.page width="form" :title="__('New student')" :description="__('Just the basics. You fill in the rest on the student\'s profile.')">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="text-ink-muted">{{ __('New student') }}</span>
    </x-slot:context>

    <form wire:submit="save">
        @include('pages.students.form-fields', ['withTemplate' => true])

        <p class="mt-6 flex items-start gap-2 text-xs text-ink-subtle">
            <flux:icon.shield-check variant="micro" class="mt-px size-3.5 shrink-0" />
            {{ __('By adding the student, you confirm they (or their legal guardian, when a minor) agreed to have health information, such as injuries and restrictions, recorded here.') }}
        </p>

        <x-aco.form-actions divided>
            <flux:button variant="ghost" :href="$backUrl" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Add student') }}</flux:button>
        </x-aco.form-actions>
    </form>
</x-aco.page>
