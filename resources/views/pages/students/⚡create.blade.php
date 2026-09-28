<?php

use App\Actions\Students\CreateStudent;
use App\Concerns\StudentValidationRules;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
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

/**
 * A quick sign-up: who the student is, how to reach them and what the personal
 * already knows. Health, restrictions, phases and the agenda come later, on the
 * profile, where the first steps are offered.
 */
new #[Title('New student')] class extends Component {
    use InteractsWithTeamPersonals, StudentValidationRules;

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    public string $goal = '';

    public ?int $personalId = null;

    /** Starting profile template, '' for none. */
    public string $templateId = '';

    /** Where Cancel goes: the page the personal came from. */
    #[Locked]
    public string $backUrl = '';

    public function mount(): void
    {
        Gate::authorize('create', Student::class);

        $this->personalId = Auth::id();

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

    public function save(CreateStudent $createStudent): void
    {
        Gate::authorize('create', Student::class);

        $teamId = Auth::user()->current_team_id;

        $validated = $this->validate([
            ...$this->studentRules($teamId),
            'templateId' => $this->profileTemplateRules($teamId),
        ]);

        $student = $createStudent->handle(Auth::user(), [
            ...$validated,
            'templateId' => filled($validated['templateId'] ?? null) ? (int) $validated['templateId'] : null,
        ]);

        Flux::toast(variant: 'success', text: __('Student created.'));

        $this->redirectRoute('students.show', $student, navigate: true);
    }
}; ?>

<x-kronofit.page width="form" :title="__('New student')" :description="__('Just the basics. You fill in the rest on the student\'s profile.')">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="text-ink-muted">{{ __('New student') }}</span>
    </x-slot:context>

    <form wire:submit="save">
        @include('pages.students.form-fields', ['withTemplate' => true])

        <p class="mt-6 flex items-start gap-2 text-xs text-ink-subtle">
            <flux:icon.shield-check variant="micro" class="mt-px size-3.5 shrink-0" />
            {{ __('Health information, such as injuries and restrictions, is recorded later on the profile, with the student\'s consent.') }}
        </p>

        <x-kronofit.form-actions divided>
            <flux:button variant="ghost" :href="$backUrl" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Add student') }}</flux:button>
        </x-kronofit.form-actions>
    </form>
</x-kronofit.page>
