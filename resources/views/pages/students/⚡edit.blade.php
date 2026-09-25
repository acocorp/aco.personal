<?php

use App\Actions\Students\UpdateStudent;
use App\Concerns\StudentValidationRules;
use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component {
    use InteractsWithTeamPersonals, StudentValidationRules;

    public Student $student;

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    public string $goal = '';

    public ?int $personalId = null;

    public string $status = '';

    public function mount(Student $student): void
    {
        Gate::authorize('update', $student);

        $this->student = $student;
        $this->name = $student->name;
        $this->phone = (string) $student->phone;
        $this->birthDate = (string) $student->birth_date?->toDateString();
        $this->goal = (string) $student->goal;
        $this->personalId = $student->personal_id;
        $this->status = $student->status->value;
    }

    public function save(UpdateStudent $updateStudent): void
    {
        Gate::authorize('update', $this->student);

        $validated = $this->validate([
            ...$this->studentRules($this->student->team_id),
            'status' => $this->studentStatusRules(),
        ]);

        $updateStudent->handle(Auth::user(), $this->student, $validated);

        Flux::toast(variant: 'success', text: __('Student updated.'));

        $this->redirectRoute('students.show', $this->student, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('delete', $this->student);

        $this->student->delete();

        Flux::toast(variant: 'success', text: __('Student removed.'));

        $this->redirectRoute('students.index', navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('Edit :name', ['name' => $this->student->name]));
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Edit :name', ['name' => $student->name]) }}</flux:heading>
    </div>

    <form wire:submit="save" class="space-y-6">
        @include('pages.students.form-fields')

        <flux:select wire:model="status" :label="__('Status')">
            @foreach (StudentStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <div class="flex justify-end gap-2">
            <flux:button variant="filled" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Save changes') }}</flux:button>
        </div>
    </form>

    <flux:separator />

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading>{{ __('Remove student') }}</flux:heading>
            <flux:text>{{ __('The student disappears from your lists. Their history is kept.') }}</flux:text>
        </div>

        <flux:modal.trigger name="delete-student">
            <flux:button variant="danger" data-test="student-delete">{{ __('Remove') }}</flux:button>
        </flux:modal.trigger>
    </div>

    <flux:modal name="delete-student" focusable class="max-w-lg">
        <form wire:submit="delete" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Remove :name?', ['name' => $student->name]) }}</flux:heading>
                <flux:subheading>{{ __('The student disappears from your lists. Their history is kept.') }}</flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit" data-test="student-delete-confirm">{{ __('Remove') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
