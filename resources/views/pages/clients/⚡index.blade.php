<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Enums\ClientStatus;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Models\Client;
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

new #[Title('Clients')] class extends Component {
    use InteractsWithTrainers, WithPagination;

    public const ATTENTION = [
        'renovar' => 'withPhaseToRenew',
        'sem-fase' => 'withoutPhase',
        'ausentes' => 'absent',
        'sem-responsavel' => 'unassigned',
    ];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(as: 'atencao', except: '')]
    public string $attention = '';

    #[Url(as: 'responsavel', except: null)]
    public ?int $responsibleFilter = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Client::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'attention', 'responsibleFilter'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        $status = ClientStatus::tryFrom($this->status);
        $scope = self::ATTENTION[$this->attention] ?? null;

        return $this->visible()
            ->with([
                'responsible:id,name',
                'programs' => fn ($query) => $query->select(['id', 'ulid', 'client_id', 'name', 'starts_on', 'ends_on', 'duration_days']),
                'programs.workouts:id,program_id,weekdays',
                'sessions' => fn ($query) => $query->select(['id', 'client_id', 'performed_on'])
                    ->where('performed_on', '>=', now()->startOfWeek()->toDateString())
                    ->where('status', '!=', SessionStatus::Skipped),
                'appointments' => fn ($query) => $query->select(['id', 'client_id', 'starts_at', 'status'])
                    ->whereBetween('starts_at', [now()->startOfWeek(), now()])
                    ->where('status', AppointmentStatus::Missed),
            ])
            ->withCount(['sessions as recent_sessions' => fn (Builder $query) => $query
                ->where('performed_on', '>=', now()->subDays(27)->toDateString())
                ->where('status', '!=', SessionStatus::Skipped)])
            ->withMax('sessions', 'performed_on')
            ->withMin(['appointments as next_session_at' => fn (Builder $query) => $query
                ->where('starts_at', '>=', now())
                ->where('status', AppointmentStatus::Scheduled)], 'starts_at')
            ->when(trim($this->search) !== '', fn ($query) => $query->whereLike('name', '%'.trim($this->search).'%'))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($scope, fn ($query) => $query->{$scope}())
            ->orderBy('name')
            ->paginate(20);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function attentionCounts(): array
    {
        return collect(self::ATTENTION)
            ->map(fn (string $scope) => $this->visible()->where('status', ClientStatus::Active)->{$scope}()->count())
            ->all();
    }

    #[On('appointments-scheduled')]
    public function refreshClients(): void
    {
        unset($this->clients, $this->attentionCounts);
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'attention', 'responsibleFilter');
        $this->status = 'active';
        $this->resetPage();
    }

    /**
     * @return Builder<Client>
     */
    private function visible(): Builder
    {
        return Client::query()
            ->visibleTo(Auth::user())
            ->when($this->managesClients && $this->responsibleFilter, fn ($query) => $query->where('responsible_id', $this->responsibleFilter));
    }
}; ?>

@php
    $filtered = trim($search) !== '' || $attention !== '' || $status !== 'active' || $responsibleFilter;
    $showsResponsible = $this->managesClients && $this->trainers->count() > 1;
@endphp

<x-aco.page :title="__('Clients')" :description="__('Everyone you train, with their context in one place.')">
    <x-slot:actions>
        @can('create', App\Models\Client::class)
            <flux:button variant="primary" icon="plus" size="sm" :href="route('clients.create')" wire:navigate data-test="new-client-button">
                {{ __('Add client') }}
            </flux:button>
        @endcan
    </x-slot:actions>

    <div class="space-y-4">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <x-aco.search wire:model.live.debounce.300ms="search" shortcut :placeholder="__('Search by name')" class="sm:max-w-xs sm:flex-1" data-test="client-search" />

            <x-aco.segmented wire:model.live="status" :label="__('Status')" :options="['active' => __('Active'), 'inactive' => __('Inactive'), 'all' => __('All')]" />

            @if ($showsResponsible)
                <flux:select wire:model.live="responsibleFilter" size="sm" class="sm:max-w-48" :aria-label="__('Responsible')" data-test="client-responsible-filter">
                    <flux:select.option value="">{{ __('All trainers') }}</flux:select.option>
                    @foreach ($this->trainers as $trainer)
                        <flux:select.option :value="$trainer->id">{{ $trainer->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>

        <div class="-mx-4 flex gap-1.5 overflow-x-auto px-4 scrollbar-none sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Needs you') }}">
            <x-aco.filter-chip :active="$attention === ''" wire:click="$set('attention', '')">{{ __('Everyone') }}</x-aco.filter-chip>
            @foreach (array_filter(['renovar' => __('Phase to renew'), 'sem-fase' => __('No phase'), 'ausentes' => __('Absent'), 'sem-responsavel' => $this->managesClients ? __('No responsible') : null]) as $value => $label)
                <x-aco.filter-chip :active="$attention === $value" wire:click="$set('attention', '{{ $value }}')" :count="$this->attentionCounts[$value] ?: null" data-test="attention-{{ $value }}">{{ $label }}</x-aco.filter-chip>
            @endforeach
            <x-aco.loading target="search,status,attention,responsibleFilter" class="ms-2" />
        </div>

        @if ($this->clients->isEmpty())
            <x-aco.empty-state
                :icon="$filtered ? 'magnifying-glass' : 'users'"
                :title="$filtered ? __('No clients match your search.') : __('No clients yet.')"
                :description="$filtered ? __('Try another name, or clear the filters.') : __('Add your first client, then send them their link to finish the sign-up.')"
                data-test="clients-empty"
            >
                <x-slot:actions>
                    @if ($filtered)
                        <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                    @else
                        @can('create', App\Models\Client::class)
                            <flux:button size="sm" variant="primary" icon="plus" :href="route('clients.create')" wire:navigate>{{ __('Add client') }}</flux:button>
                        @endcan
                    @endif
                </x-slot:actions>
            </x-aco.empty-state>
        @else
            <div class="overflow-hidden card">
                <div aria-hidden="true" class="dark hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1.1fr)_10rem_6.5rem_6.5rem_auto] gap-x-5 bg-surface px-5 py-3 lg:grid">
                    <span class="eyebrow truncate">{{ __('Client') }}</span>
                    <span class="eyebrow truncate">{{ __('Current phase') }}</span>
                    <span class="eyebrow truncate">{{ __('This week') }}</span>
                    <span class="eyebrow truncate">{{ __('Last workout') }}</span>
                    <span class="eyebrow truncate">{{ __('Next session') }}</span>
                    <span class="w-26"></span>
                </div>

                <ul role="list" class="divide-y divide-line transition-opacity duration-150" wire:loading.class="opacity-60" wire:target="search,status,attention,responsibleFilter,gotoPage,nextPage,previousPage">
                    @foreach ($this->clients as $client)
                        <x-client.row :client="$client" :responsible="$showsResponsible" wire:key="client-{{ $client->ulid }}" />
                    @endforeach
                </ul>
            </div>

            <flux:pagination :paginator="$this->clients" />
        @endif
    </div>
</x-aco.page>
