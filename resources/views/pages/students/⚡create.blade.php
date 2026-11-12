<?php

use App\Actions\Students\CreateStudent;
use App\Actions\Students\InviteStudent;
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
 * profile, where the first steps are offered. Or the personal sends the sign-up
 * link and the student fills in the rest, health and consent included.
 */
new #[Title('New student')] class extends Component {
    use InteractsWithTeamPersonals, StudentValidationRules;

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    public string $goal = '';

    /** @var list<string> Ticked StudentGoal values. */
    public array $goals = [];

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
            ...$this->studentRules($teamId, $this->goals),
            'templateId' => $this->profileTemplateRules($teamId),
        ], $this->studentMessages());

        $student = $createStudent->handle(Auth::user(), [
            ...$validated,
            'templateId' => filled($validated['templateId'] ?? null) ? (int) $validated['templateId'] : null,
        ]);

        Flux::toast(variant: 'success', text: __('Student created.'));

        $this->redirectRoute('students.show', $student, navigate: true);
    }

    /**
     * Instead of filling everything in: create the student as Invited with what is
     * typed so far (only the name is required) and go to the profile, which shows
     * the sign-up link to send.
     */
    public function invite(InviteStudent $inviteStudent): void
    {
        Gate::authorize('create', Student::class);

        $teamId = Auth::user()->current_team_id;

        $validated = $this->validate([
            ...$this->studentRules($teamId, $this->goals),
            'templateId' => $this->profileTemplateRules($teamId),
        ], $this->studentMessages());

        $student = $inviteStudent->handle(Auth::user(), [
            ...$validated,
            'templateId' => filled($validated['templateId'] ?? null) ? (int) $validated['templateId'] : null,
        ]);

        Flux::toast(variant: 'success', text: __('Sign-up link created. Copy it and send it to the student.'));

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
            {{ __('Health information, such as injuries and restrictions, is recorded later on the profile, with the student\'s consent.') }}
        </p>
        <p class="mt-2 flex items-start gap-2 text-xs text-ink-subtle">
            <flux:icon.link variant="micro" class="mt-px size-3.5 shrink-0" />
            {{ __('Or send a sign-up link: with only the name typed, the student fills in the rest, including health and consent.') }}
        </p>

        <x-aco.form-actions divided>
            <flux:button variant="ghost" :href="$backUrl" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button icon="link" wire:click="invite" data-test="student-invite">{{ __('Send link to the student') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Add student') }}</flux:button>
        </x-aco.form-actions>
    </form>
</x-aco.page>
