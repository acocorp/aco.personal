<?php

use App\Actions\Students\CreateStudent;
use App\Concerns\StudentValidationRules;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New student')] class extends Component {
    use InteractsWithTeamPersonals, StudentValidationRules;

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    public string $goal = '';

    public ?int $personalId = null;

    public bool $consent = false;

    public function mount(): void
    {
        Gate::authorize('create', Student::class);

        $this->personalId = Auth::id();
    }

    public function save(CreateStudent $createStudent): void
    {
        Gate::authorize('create', Student::class);

        $validated = $this->validate([
            ...$this->studentRules(Auth::user()->current_team_id),
            'consent' => ['accepted'],
        ]);

        $student = $createStudent->handle(Auth::user(), $validated);

        Flux::toast(variant: 'success', text: __('Student created.'));

        $this->redirectRoute('students.show', $student, navigate: true);
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('New student') }}</flux:heading>
        <flux:subheading>{{ __('Basic details now; profile, restrictions and workouts come next.') }}</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6">
        @include('pages.students.form-fields')

        <flux:callout icon="shield-check" color="zinc">
            <flux:callout.text>
                {{ __('KronoFit will store health information about this student, such as injuries and restrictions. Brazilian law (LGPD) requires their consent.') }}
            </flux:callout.text>
        </flux:callout>

        <flux:checkbox wire:model="consent" :label="__('The student agreed to have their health information recorded')" data-test="student-consent" />

        <div class="flex justify-end gap-2">
            <flux:button variant="filled" :href="route('students.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Save student') }}</flux:button>
        </div>
    </form>
</section>
