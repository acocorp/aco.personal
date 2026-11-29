<?php

use App\Enums\StudentStatus;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The personal's students as a working list: find one fast, see where each one
 * stands (phase, last workout, next session) and act from the row. The attention
 * filters are the same lists the dashboard counts.
 */
new #[Title('Students')] class extends Component {
    use InteractsWithTeamPersonals, WithPagination;

    /** Attention filter => the Student scope behind it. */
    public const ATTENTION = [
        'renovar' => 'withPhaseToRenew',
        'sem-fase' => 'withoutPhase',
        'ausentes' => 'absent',
    ];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(as: 'atencao', except: '')]
    public string $attention = '';

    #[Url(as: 'personal', except: null)]
    public ?int $personalFilter = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Student::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'attention', 'personalFilter'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Student>
     */
    #[Computed]
    public function students(): LengthAwarePaginator
    {
        $status = StudentStatus::tryFrom($this->status);
        $scope = self::ATTENTION[$this->attention] ?? null;

        return $this->visible()
            ->with([
                'personal:id,name',
                'programs' => fn ($query) => $query->select(['id', 'ulid', 'student_id', 'name', 'starts_on', 'ends_on']),
            ])
            ->withMax('sessions', 'performed_on')
            ->withMin(['appointments as next_session_at' => fn (Builder $query) => $query
                ->where('starts_at', '>=', now())
                ->where('status', App\Enums\AppointmentStatus::Scheduled)], 'starts_at')
            ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.trim($this->search).'%'))
            // Invited students are on their way in: they show with the active ones, with a badge.
            ->when($status, fn ($query) => $status === StudentStatus::Active
                ? $query->whereIn('status', [StudentStatus::Active, StudentStatus::Invited])
                : $query->where('status', $status))
            ->when($scope, fn ($query) => $query->{$scope}())
            ->orderBy('name')
            ->paginate(20);
    }

    /**
     * How many active students each attention filter holds.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function attentionCounts(): array
    {
        return collect(self::ATTENTION)
            ->map(fn (string $scope) => $this->visible()->where('status', StudentStatus::Active)->{$scope}()->count())
            ->all();
    }

    /**
     * A session scheduled from a row changes that student's next session.
     */
    #[On('appointments-scheduled')]
    public function refreshStudents(): void
    {
        unset($this->students, $this->attentionCounts);
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'attention', 'personalFilter');
        $this->status = 'active';
        $this->resetPage();
    }

    /**
     * @return Builder<Student>
     */
    private function visible(): Builder
    {
        return Student::query()
            ->visibleTo(Auth::user())
            ->when($this->managesTeam && $this->personalFilter, fn ($query) => $query->where('personal_id', $this->personalFilter));
    }
}; ?>

@php
    $filtered = trim($search) !== '' || $attention !== '' || $status !== 'active' || $personalFilter;
    $showsPersonals = $this->managesTeam && $this->personals->count() > 1;
@endphp

<x-aco.page :title="__('Students')" :description="__('Everyone you train, with their context in one place.')">
    <x-slot:actions>
        @can('create', App\Models\Student::class)
            <flux:button variant="primary" icon="plus" size="sm" :href="route('students.create')" wire:navigate data-test="new-student-button">
                {{ __('New student') }}
            </flux:button>
        @endcan
    </x-slot:actions>

    <div class="space-y-4">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <x-aco.search wire:model.live.debounce.300ms="search" shortcut :placeholder="__('Search by name')" class="sm:max-w-xs sm:flex-1" data-test="student-search" />

            <x-aco.segmented wire:model.live="status" :label="__('Status')" :options="['active' => __('Active'), 'inactive' => __('Inactive'), 'all' => __('All')]" />

            @if ($showsPersonals)
                <flux:select wire:model.live="personalFilter" size="sm" class="sm:max-w-48" :aria-label="__('Personal trainer')">
                    <flux:select.option value="">{{ __('All personals') }}</flux:select.option>
                    @foreach ($this->personals as $personal)
                        <flux:select.option :value="$personal->id">{{ $personal->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>

        <div class="-mx-4 flex gap-1.5 overflow-x-auto px-4 scrollbar-none sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Needs you') }}">
            <x-aco.filter-chip :active="$attention === ''" wire:click="$set('attention', '')">{{ __('Everyone') }}</x-aco.filter-chip>
            @foreach (['renovar' => __('Phase to renew'), 'sem-fase' => __('No phase'), 'ausentes' => __('Absent')] as $value => $label)
                <x-aco.filter-chip :active="$attention === $value" wire:click="$set('attention', '{{ $value }}')" :count="$this->attentionCounts[$value] ?: null" data-test="attention-{{ $value }}">{{ $label }}</x-aco.filter-chip>
            @endforeach
            <x-aco.loading target="search,status,attention,personalFilter" class="ms-2" />
        </div>

        @if ($this->students->isEmpty())
            <x-aco.empty-state
                :icon="$filtered ? 'magnifying-glass' : 'users'"
                :title="$filtered ? __('No students match your search.') : __('No students yet.')"
                :description="$filtered ? __('Try another name, or clear the filters.') : __('Add your first student to start tracking their context and workouts.')"
                data-test="students-empty"
            >
                <x-slot:actions>
                    @if ($filtered)
                        <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                    @else
                        @can('create', App\Models\Student::class)
                            <flux:button size="sm" variant="primary" icon="plus" :href="route('students.create')" wire:navigate>{{ __('New student') }}</flux:button>
                        @endcan
                    @endif
                </x-slot:actions>
            </x-aco.empty-state>
        @else
            <div class="overflow-hidden rounded-lg border border-line bg-surface">
                <div aria-hidden="true" class="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1.2fr)_7.5rem_8.5rem_auto] gap-x-4 border-b border-line bg-surface-2 px-4 py-2 lg:grid">
                    <span class="eyebrow truncate">{{ __('Student') }}</span>
                    <span class="eyebrow truncate">{{ __('Current phase') }}</span>
                    <span class="eyebrow truncate">{{ __('Last workout') }}</span>
                    <span class="eyebrow truncate">{{ __('Next session') }}</span>
                    <span class="w-26"></span>
                </div>

                <ul role="list" class="divide-y divide-line transition-opacity duration-150" wire:loading.class="opacity-60" wire:target="search,status,attention,personalFilter,gotoPage,nextPage,previousPage">
                    @foreach ($this->students as $student)
                        <x-student.row :student="$student" :personal="$showsPersonals" wire:key="student-{{ $student->ulid }}" />
                    @endforeach
                </ul>
            </div>

            <flux:pagination :paginator="$this->students" />
        @endif
    </div>
</x-aco.page>
