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

    /** @var list<string> */
    #[Url(as: 'atencao', except: [])]
    public array $attention = [];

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
        $scopes = array_values(array_intersect_key(self::ATTENTION, array_flip($this->attention)));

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
            ->when($scopes !== [], fn ($query) => $query->where(function (Builder $query) use ($scopes) {
                foreach ($scopes as $scope) {
                    $query->orWhere(fn (Builder $query) => $query->{$scope}());
                }
            }))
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

    public function dropAttention(string $value): void
    {
        $this->attention = array_values(array_diff($this->attention, [$value]));
        $this->resetPage();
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
    $statuses = ['active' => __('Active'), 'inactive' => __('Inactive'), 'all' => __('All')];
    $scopes = ['inactive' => __('Inactive clients'), 'all' => __('Active and inactive')];
    $attentions = array_filter(['renovar' => __('Phase to renew'), 'sem-fase' => __('No phase'), 'ausentes' => __('Absent'), 'sem-responsavel' => $this->managesClients ? __('No responsible') : null]);
    $picked = array_intersect_key($attentions, array_flip($attention));
    $showsResponsible = $this->managesClients && $this->trainers->count() > 1;
    $responsible = $responsibleFilter ? $this->trainers->firstWhere('id', $responsibleFilter) : null;
    $chosen = (int) ($status !== 'active') + count($picked) + (int) ($responsible !== null);
    $filtered = trim($search) !== '' || $chosen > 0;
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
        <div class="flex items-center gap-3">
            <x-aco.search
                wire:model.live.debounce.300ms="search"
                shortcut
                :placeholder="__('Search by name')"
                :count="$chosen"
                :clear="$filtered ? 'clearFilters' : null"
                :result="trans_choice('See :count client|See :count clients', $this->clients->total())"
                class="max-w-2xl flex-1"
                data-test="client-search"
            >
                <x-slot:applied>
                    @if ($status !== 'active')
                        <x-aco.chip remove="$set('status', 'active')">{{ $scopes[$status] ?? $status }}</x-aco.chip>
                    @endif
                    @foreach ($picked as $value => $label)
                        <x-aco.chip remove="dropAttention('{{ $value }}')" wire:key="picked-{{ $value }}">{{ $label }}</x-aco.chip>
                    @endforeach
                    @if ($responsible)
                        <x-aco.chip remove="$set('responsibleFilter', null)">{{ $responsible->name }}</x-aco.chip>
                    @endif
                </x-slot:applied>

                <x-slot:filters>
                    <x-aco.filter-group :title="__('Status')">
                        <x-aco.segmented wire:model.live="status" :label="__('Status')" :options="$statuses" full class="*:flex-1" />
                    </x-aco.filter-group>

                    <x-aco.filter-group :title="__('Needs you')">
                        <flux:checkbox.group wire:model.live="attention" class="space-y-1">
                            @foreach ($attentions as $value => $label)
                                <x-aco.filter-option :value="$value" :label="$label" :count="$this->attentionCounts[$value] ?: null" data-test="attention-{{ $value }}" />
                            @endforeach
                        </flux:checkbox.group>
                    </x-aco.filter-group>

                    @if ($showsResponsible)
                        <x-aco.filter-group :title="__('Responsible')">
                            <flux:select wire:model.live="responsibleFilter" size="sm" :aria-label="__('Responsible')" data-test="client-responsible-filter">
                                <flux:select.option value="">{{ __('All trainers') }}</flux:select.option>
                                @foreach ($this->trainers as $trainer)
                                    <flux:select.option :value="$trainer->id">{{ $trainer->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </x-aco.filter-group>
                    @endif
                </x-slot:filters>
            </x-aco.search>

            <x-aco.loading target="search,status,attention,responsibleFilter" />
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
