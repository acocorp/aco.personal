<?php

use App\Actions\Students\UpdateStudent;
use App\Concerns\StudentValidationRules;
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

<x-kronofit.page width="form" :title="__('Edit :name', ['name' => $student->name])">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <flux:link :href="route('students.show', $student)" wire:navigate variant="subtle" class="truncate text-sm">{{ $student->name }}</flux:link>
    </x-slot:context>

    <form wire:submit="save">
        @include('pages.students.form-fields', ['withStatus' => true])

        <x-kronofit.form-actions divided>
            <flux:button variant="ghost" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Save changes') }}</flux:button>
        </x-kronofit.form-actions>
    </form>

    <x-kronofit.form-section :title="__('Remove student')" :description="__('The student disappears from your lists. Their history is kept.')" class="mt-10">
        <div>
            <flux:button
                variant="danger"
                size="sm"
                wire:click="delete"
                wire:kf-confirm="{{ __('Remove :name?', ['name' => $student->name]) }}"
                data-confirm-body="{{ __('The student disappears from your lists. Their history is kept.') }}"
                data-confirm-label="{{ __('Remove') }}"
                data-test="student-delete"
            >{{ __('Remove') }}</flux:button>
        </div>
    </x-kronofit.form-section>
</x-kronofit.page>
