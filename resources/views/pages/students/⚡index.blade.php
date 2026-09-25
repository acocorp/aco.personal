<?php

use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Students')] class extends Component {
    use InteractsWithTeamPersonals, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    public function mount(): void
    {
        Gate::authorize('viewAny', Student::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Student>
     */
    #[Computed]
    public function students(): LengthAwarePaginator
    {
        $status = StudentStatus::tryFrom($this->status);

        return Student::query()
            ->visibleTo(Auth::user())
            ->with('personal:id,name')
            ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.trim($this->search).'%'))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('name')
            ->paginate(20);
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Students') }}</flux:heading>
            <flux:subheading>{{ __('Everyone you train, with their context in one place.') }}</flux:subheading>
        </div>

        @can('create', App\Models\Student::class)
            <flux:button variant="primary" icon="plus" :href="route('students.create')" wire:navigate data-test="new-student-button">
                {{ __('New student') }}
            </flux:button>
        @endcan
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name')" class="sm:max-w-xs" />

        <flux:select wire:model.live="status" class="sm:max-w-44">
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
            <flux:select.option value="all">{{ __('All') }}</flux:select.option>
        </flux:select>
    </div>

    <div class="space-y-3">
        @forelse ($this->students as $student)
            <a
                href="{{ route('students.show', $student) }}"
                wire:navigate
                wire:key="student-{{ $student->ulid }}"
                class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 bg-white p-4 transition hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600"
                data-test="student-row"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <flux:avatar :name="$student->name" size="sm" />

                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $student->name }}</div>
                        <flux:text class="truncate text-sm">
                            {{ collect([
                                $student->age() !== null ? trans_choice(':count year|:count years', $student->age()) : null,
                                $this->managesTeam ? $student->personal?->name : null,
                            ])->filter()->implode(' · ') ?: __('No details yet') }}
                        </flux:text>
                    </div>
                </div>

                <flux:badge size="sm" :color="$student->status === App\Enums\StudentStatus::Active ? 'lime' : 'zinc'">
                    {{ $student->status->label() }}
                </flux:badge>
            </a>
        @empty
            <div class="rounded-lg border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700" data-test="students-empty">
                <flux:heading>{{ trim($search) !== '' ? __('No students match your search.') : __('No students yet.') }}</flux:heading>
                @if (trim($search) === '')
                    <flux:text class="mt-1">{{ __('Add your first student to start tracking their context and workouts.') }}</flux:text>
                @endif
            </div>
        @endforelse
    </div>

    <flux:pagination :paginator="$this->students" />
</section>
