<?php

use App\Actions\Programs\CreateProgram;
use App\Models\Program;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

new class extends Component {
    public Student $student;

    public string $name = '';

    public string $startsOn = '';

    public string $validity = 'days';

    public int $days = 30;

    public string $endsOn = '';

    public function mount(Student $student): void
    {
        Gate::authorize('update', $student);

        $this->student = $student;
        $this->startsOn = now()->toDateString();
        $this->endsOn = now()->addDays(29)->toDateString();
    }

    public function save(CreateProgram $createProgram): void
    {
        Gate::authorize('update', $this->student);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'startsOn' => ['required', 'date'],
            'validity' => ['required', 'in:days,date'],
            'days' => ['required_if:validity,days', 'integer', 'min:1', 'max:365'],
            'endsOn' => ['required_if:validity,date', 'nullable', 'date', 'after_or_equal:startsOn'],
        ]);

        $program = $createProgram->handle($this->student, $validated);

        Flux::toast(variant: 'success', text: __('Program created. Add the exercises to workout A.'));

        $this->redirectRoute('programs.show', ['student' => $this->student, 'program' => $program], navigate: true);
    }

    public function render()
    {
        return $this->view()->title(__('New program for :name', ['name' => $this->student->name]));
    }
}; ?>

<section class="w-full max-w-2xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('New program') }}</flux:heading>
        <flux:subheading>{{ __('For :name. You can add more workouts (B, C...) after creating it.', ['name' => $student->name]) }}</flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="name" :label="__('Name')" :placeholder="__('e.g., Hypertrophy, Adaptation, Return from injury')" required autofocus data-test="program-name" />

        <flux:input wire:model="startsOn" :label="__('Starts on')" type="date" required />

        <flux:field>
            <flux:label>{{ __('Valid') }}</flux:label>
            <x-lab.segmented-control
                wire:model.live="validity"
                :label="__('Valid')"
                :options="['days' => __('For a number of days'), 'date' => __('Until a date')]"
            />
        </flux:field>

        @if ($validity === 'days')
            <flux:field>
                <flux:label>{{ __('Days') }}</flux:label>
                <x-lab.number-stepper wire:model="days" :label="__('Days')" :min="1" :max="365" />
                <flux:error name="days" />
            </flux:field>
        @else
            <flux:input wire:model="endsOn" :label="__('Ends on')" type="date" required />
        @endif

        <div class="flex justify-end gap-2">
            <flux:button variant="filled" :href="route('students.show', $student)" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:button variant="primary" type="submit" data-test="program-save">{{ __('Create program') }}</flux:button>
        </div>
    </form>
</section>
