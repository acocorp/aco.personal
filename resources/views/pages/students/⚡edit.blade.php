<?php

use App\Actions\Students\Update;
use App\Concerns\StudentValidationRules;
use App\Enums\StudentGoal;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Livewire\Forms;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use InteractsWithTrainers, StudentValidationRules;

    public Student $student;

    public Forms\Student $form;

    public ?int $responsibleId = null;

    public string $status = '';

    public function mount(Student $student): void
    {
        Gate::authorize('update', $student);

        $this->student = $student;
        $this->form->name = $student->name;
        $this->form->phone = (string) $student->phone;
        $this->form->whatsapp = $student->whatsapp;
        $this->form->email = (string) $student->email;
        $this->form->birthDate = (string) $student->birth_date?->toDateString();
        $this->form->goal = (string) $student->goal;
        $this->form->goals = $student->goals->map(fn (StudentGoal $goal) => $goal->value)->values()->all();
        $this->responsibleId = $student->responsible_id;
        $this->status = $student->status->value;
    }

    #[Computed]
    public function choosesResponsible(): bool
    {
        return $this->managesStudents && ($this->trainers->count() > 1 || $this->student->responsible_id === null);
    }

    protected function rules(): array
    {
        return [
            'responsibleId' => $this->responsibleRules($this->student->team_id),
            'status' => $this->studentStatusRules(),
        ];
    }

    public function save(Update $updateStudent): void
    {
        Gate::authorize('update', $this->student);

        $validated = $this->validate();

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

<x-aco.page width="form" :title="__('Edit :name', ['name' => $student->name])">
    <x-slot:context>
        <flux:link :href="route('students.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Students') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <flux:link :href="route('students.show', $student)" wire:navigate variant="subtle" class="truncate text-sm">{{ $student->name }}</flux:link>
    </x-slot:context>

    <form wire:submit="save">
        @include('pages.students.form-fields', ['withStatus' => true])

        <x-aco.form-actions divided>
            <flux:button variant="ghost" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="student-save">{{ __('Save changes') }}</flux:button>
        </x-aco.form-actions>
    </form>

    <x-aco.form-section :title="__('Remove student')" :description="__('The student disappears from your lists. Their history is kept.')" class="mt-10">
        <div>
            <flux:button
                variant="danger"
                size="sm"
                wire:click="delete"
                wire:aco-confirm="{{ __('Remove :name?', ['name' => $student->name]) }}"
                data-confirm-body="{{ __('The student disappears from your lists. Their history is kept.') }}"
                data-confirm-label="{{ __('Remove') }}"
                data-test="student-delete"
            >{{ __('Remove') }}</flux:button>
        </div>
    </x-aco.form-section>
</x-aco.page>
