<?php

use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Models\Student;
use App\Models\StudentRestriction;
use App\Services\KronoGymApi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Student $student;

    /** Option key in the form "{target_type}:{slug}". */
    public string $target = '';

    public string $severity = 'avoid';

    public string $note = '';

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    public function add(): void
    {
        Gate::authorize('update', $this->student);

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

    /**
     * Timeline entry on the student. The free-text note stays out of the log.
     */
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
     * Selectable targets: muscle groups first, then individual muscles.
     *
     * @return Collection<string, string>
     */
    #[Computed]
    public function targets(): Collection
    {
        $api = app(KronoGymApi::class);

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
}; ?>

<flux:card class="space-y-5">
    <div>
        <flux:heading>{{ __('Restrictions') }}</flux:heading>
        <flux:text>{{ __('Muscles or regions to avoid or train with caution. They are checked when you build a workout.') }}</flux:text>
    </div>

    <div class="space-y-2" data-test="student-restrictions">
        @forelse ($this->restrictions as $restriction)
            <div wire:key="restriction-{{ $restriction->id }}" class="flex items-start justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:badge size="sm" :color="$restriction->severity->color()">{{ $restriction->severity->label() }}</flux:badge>
                        <span class="font-medium">{{ $restriction->target_name }}</span>
                        @if ($restriction->target_type === App\Enums\RestrictionTarget::MuscleGroup)
                            <flux:text class="text-xs">{{ __('whole region') }}</flux:text>
                        @endif
                    </div>
                    @if ($restriction->note)
                        <flux:text class="whitespace-normal text-sm">{{ $restriction->note }}</flux:text>
                    @endif
                </div>

                @can('update', $student)
                    <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="remove({{ $restriction->id }})" :aria-label="__('Remove :name', ['name' => $restriction->target_name])" />
                @endcan
            </div>
        @empty
            <flux:text>{{ __('No restrictions recorded.') }}</flux:text>
        @endforelse
    </div>

    @can('update', $student)
        @if ($this->targets->isEmpty())
            <flux:callout icon="exclamation-triangle" color="amber">
                <flux:callout.text>{{ __('The muscle list is unavailable right now. Try again in a few minutes.') }}</flux:callout.text>
            </flux:callout>
        @else
            <form wire:submit="add" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="target" :label="__('Muscle or region')" :placeholder="__('Choose')" data-test="restriction-target">
                        @foreach ($this->targets as $key => $label)
                            <flux:select.option :value="$key">{{ str_starts_with($key, 'muscle_group:') ? __('Region: :name', ['name' => $label]) : $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select wire:model="severity" :label="__('Severity')">
                        @foreach (App\Enums\RestrictionSeverity::cases() as $case)
                            <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:input wire:model="note" :label="__('Note')" :placeholder="__('e.g., herniated disc L4-L5, cleared by the doctor for light load')" />

                <div class="flex justify-end">
                    <flux:button type="submit" icon="plus" data-test="restriction-add">{{ __('Add restriction') }}</flux:button>
                </div>
            </form>
        @endif
    @endcan
</flux:card>
