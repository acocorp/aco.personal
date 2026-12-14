<?php

use App\Actions\Clients\SummarizeHighlights;
use App\Enums\AppointmentStatus;
use App\Enums\ClientStatus;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Client;
use App\Services\ClientContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use InteractsWithTrainers;

    public Client $client;

    public function mount(Client $client): void
    {
        Gate::authorize('view', $client);

        $this->client = $client->load(['responsible:id,name', 'profileTemplate:id,name']);
    }

    #[Computed]
    public function context(): ClientContext
    {
        return ClientContext::for($this->client, Auth::user());
    }

    #[Computed]
    public function phase(): ?Program
    {
        return $this->client->currentProgram()?->load('workouts.items');
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function lastByWorkout(): Collection
    {
        return $this->client->sessions()
            ->reorder()
            ->whereIn('workout_id', $this->phase?->workouts->pluck('id') ?? [])
            ->groupBy('workout_id')
            ->selectRaw('workout_id, max(performed_on) as last_on')
            ->pluck('last_on', 'workout_id');
    }

    /**
     * @return array{planned: list<int>, done: list<int>, missed: list<int>, streak: int, adherence: ?int, record: ?array{name: string, max: float, gain: float}}
     */
    #[Computed]
    public function highlights(): array
    {
        return app(SummarizeHighlights::class)->handle($this->client, $this->phase);
    }

    #[Computed]
    public function phasesOnCount(): int
    {
        return $this->client->programs()->where('ends_on', '>=', now()->toDateString())->count();
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function past(): Collection
    {
        return $this->client->appointments()
            ->reorder()
            ->whereBetween('starts_at', [now()->subDays(30), now()->startOfDay()])
            ->with('session:id,appointment_id,workout_label,status')
            ->orderByDesc('starts_at')
            ->get();
    }

    public function render()
    {
        return $this->view()->title($this->client->name);
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $client);
    $highlights = $this->highlights;
    $today = $this->context->current()['today'];
    $facts = array_values(array_filter([
        $client->age() !== null ? trans_choice(':count year|:count years', $client->age()) : null,
        $client->responsible === null ? __('No responsible') : ($this->choosesResponsible ? __('With :name', ['name' => $client->responsible->name]) : null),
        $client->profileTemplate?->name,
    ]));
@endphp

<x-aco.page width="wide" :title="$client->name" hero>
    <x-slot:context>
        <flux:link :href="route('clients.index')" wire:navigate variant="subtle" class="text-sm">{{ __('Clients') }}</flux:link>
        <flux:icon.chevron-right variant="micro" class="size-3.5" />
        <span class="truncate text-ink-muted">{{ $client->name }}</span>
    </x-slot:context>

    <x-slot:leading>
        <x-aco.ring :value="$highlights['adherence'] ?? 0" :label="__('Frequency :value%', ['value' => $highlights['adherence'] ?? 0])" :stroke="2.4" class="size-22 max-sm:hidden">
            <flux:avatar :name="$client->name" size="xl" circle />
        </x-aco.ring>
    </x-slot:leading>

    <x-slot:stats>
        <x-aco.stat :label="__('This week')" :value="count($highlights['done']).'/'.count($highlights['planned'])">
            <x-aco.week :planned="$highlights['planned']" :done="$highlights['done']" :missed="$highlights['missed']" class="mt-2.5" />
        </x-aco.stat>
        <x-aco.stat :label="__('Streak')" :value="$highlights['streak']" :hint="trans_choice('week in a row|weeks in a row', $highlights['streak'])" />
        <x-aco.stat :label="__('Phase frequency')" :value="$highlights['adherence'] !== null ? $highlights['adherence'].'%' : '—'" :hint="$this->phase?->name ?? __('No phase yet')" />
        <x-aco.stat :label="__('Record')" :value="$highlights['record'] ? Illuminate\Support\Number::format($highlights['record']['max'], maxPrecision: 1).' kg' : '—'" :hint="$highlights['record'] ? $highlights['record']['name'].($highlights['record']['gain'] > 0 ? ' · +'.Illuminate\Support\Number::format($highlights['record']['gain'], maxPrecision: 1).' kg' : '') : __('No loads logged yet')" />
    </x-slot:stats>

    @if ($client->status !== ClientStatus::Active)
        <x-slot:badges>
            <x-aco.status :value="$client->status" data-test="client-status" />
        </x-slot:badges>
    @endif

    <x-slot:meta>
        <span data-test="client-meta">
            <x-aco.meta :items="$facts" />
            @if ($client->phone)
                @if ($facts !== [])
                    <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                @endif
                <a href="tel:{{ preg_replace('/[^\d+]/', '', $client->phone) }}" class="tabular-nums whitespace-nowrap hover:text-ink hover:underline focus-ring">{{ $client->phone }}</a>
                @if ($whatsapp = $client->whatsappUrl())
                    <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="hover:text-ink hover:underline focus-ring">WhatsApp</a>
                @endif
            @endif
        </span>
    </x-slot:meta>

    @if ($canEdit)
        <x-slot:actions>
            <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('sessions.create', array_filter(['client' => $client, 'agenda' => $today?->ulid]))" wire:navigate data-test="client-log">{{ __('Log workout') }}</flux:button>
            <flux:button size="sm" icon="calendar" wire:click="$dispatch('new-appointment', { client: '{{ $client->ulid }}' })" data-test="client-schedule">{{ __('Schedule') }}</flux:button>
            <flux:dropdown align="end">
                <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More actions')" data-test="client-more" />
                <flux:menu>
                    <flux:menu.item icon="plus" :href="route('programs.create', $client)" wire:navigate data-test="program-new">{{ __('New program') }}</flux:menu.item>
                    <flux:menu.item icon="chat-bubble-bottom-center-text" x-on:click="window.location.hash = 'acompanhamento'; $dispatch('aco-new-note')" data-test="client-new-note">{{ __('New note') }}</flux:menu.item>
                    <flux:menu.item icon="pencil" :href="route('clients.edit', $client)" wire:navigate data-test="client-edit">{{ __('Edit details') }}</flux:menu.item>
                    <flux:menu.item icon="calendar-days" :href="route('agenda.index')" wire:navigate>{{ __('Open agenda') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:actions>
    @endif

    <x-aco.tabs
        :label="__('Client')"
        :live="['acompanhamento']"
        :tabs="[
            'acompanhamento' => [__('Follow-up'), $this->context->actionCount()],
            'fases' => [__('Phases'), $this->phasesOnCount],
            'historico' => __('History'),
            'evolucao' => __('Progress'),
            'dados' => __('Data'),
        ]"
    >
        <x-aco.tab-panel name="acompanhamento" first>
            <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div class="min-w-0 space-y-8">
                    @if ($this->phase)
                        <x-client.phase :program="$this->phase" :client="$client" :last="$this->lastByWorkout" />
                    @endif
                    <livewire:pages::clients.follow-up :client="$client" :key="'follow-up-'.$client->ulid" />
                    <livewire:pages::clients.tasks-panel :client="$client" :key="'tasks-'.$client->ulid" />
                </div>
                <livewire:pages::clients.memory :client="$client" :key="'memory-'.$client->ulid" />
            </div>
        </x-aco.tab-panel>

        <x-aco.tab-panel name="fases">
            <livewire:pages::clients.phases-panel :client="$client" :key="'phases-'.$client->ulid" />
        </x-aco.tab-panel>

        <x-aco.tab-panel name="historico">
            <div class="grid items-start gap-8 lg:grid-cols-2">
                <div class="min-w-0 space-y-8">
                    <livewire:pages::clients.sessions-panel :client="$client" />

                    @php
                        $attended = $this->past->where('status', AppointmentStatus::Done)->count();
                        $missed = $this->past->where('status', AppointmentStatus::Missed)->count();
                    @endphp
                    <x-aco.section :title="__('Sessions')" :description="__('Last 30 days')" data-test="client-past-sessions">
                        @if ($this->past->isNotEmpty())
                            <x-slot:actions>
                                <x-aco.badge tone="success" size="md">{{ trans_choice(':count attended|:count attended', $attended) }}</x-aco.badge>
                                @if ($missed)
                                    <x-aco.badge tone="danger" size="md">{{ trans_choice(':count missed|:count missed', $missed) }}</x-aco.badge>
                                @endif
                            </x-slot:actions>
                        @endif

                        @if ($this->past->isEmpty())
                            <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle">{{ __('No sessions in the last 30 days.') }}</p>
                        @else
                            <x-aco.rows>
                                @foreach ($this->past as $appointment)
                                    <x-aco.row :href="route('agenda.index', ['visao' => 'dia', 'data' => $appointment->starts_at->toDateString(), 'atendimento' => $appointment->ulid])" wire:key="past-{{ $appointment->ulid }}">
                                        <x-slot:leading><x-aco.date-tile :date="$appointment->starts_at" /></x-slot:leading>
                                        {{ $appointment->status->label() }}
                                        <x-slot:meta>
                                            <x-aco.meta :items="[$appointment->starts_at->format('H:i').'–'.$appointment->ends_at->format('H:i'), $appointment->session?->workout_label]" />
                                        </x-slot:meta>
                                        <x-slot:trailing>
                                            <x-aco.status-icon :status="$appointment->status" />
                                            <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                                        </x-slot:trailing>
                                    </x-aco.row>
                                @endforeach
                            </x-aco.rows>
                        @endif
                    </x-aco.section>
                </div>

                <livewire:pages::clients.timeline-panel :client="$client" />
            </div>
        </x-aco.tab-panel>

        <x-aco.tab-panel name="evolucao">
            <livewire:pages::clients.progress-panel :client="$client" lazy />
        </x-aco.tab-panel>

        <x-aco.tab-panel name="dados">
            <div class="grid items-start gap-8 lg:grid-cols-2">
                <div class="min-w-0 space-y-8">
                    <x-aco.section :title="__('Details')">
                        @if ($canEdit)
                            <x-slot:actions>
                                <flux:button size="sm" icon="pencil" :href="route('clients.edit', $client)" wire:navigate>{{ __('Edit') }}</flux:button>
                            </x-slot:actions>
                        @endif

                        @php
                            $field = 'grid gap-1 px-4 py-3 sm:grid-cols-[9rem_minmax(0,1fr)] sm:gap-4';
                            $link = 'underline-offset-2 hover:underline focus-ring';
                        @endphp
                        <dl class="divide-y divide-line overflow-hidden card text-sm" data-test="client-details">
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Goal') }}</dt>
                                <dd class="min-w-0 text-ink">
                                    @if ($client->goals->isNotEmpty())
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($client->goals as $goal)
                                                <x-aco.chip>{{ $goal->label() }}</x-aco.chip>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if (filled($client->goal))
                                        <p @class(['whitespace-pre-line', 'mt-2' => $client->goals->isNotEmpty()])>{{ $client->goal }}</p>
                                    @elseif ($client->goals->isEmpty())
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Phone') }}</dt>
                                <dd class="text-ink">
                                    @if ($client->phone)
                                        <a href="tel:{{ preg_replace('/[^\d+]/', '', $client->phone) }}" class="tabular-nums {{ $link }}">{{ $client->phone }}</a>
                                        @if ($whatsapp = $client->whatsappUrl())
                                            <span aria-hidden="true" class="mx-1.5 text-ink-subtle/70">·</span>
                                            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="text-ink-muted hover:text-ink {{ $link }}">WhatsApp</a>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Birth date') }}</dt>
                                <dd class="tabular-nums text-ink">
                                    @if ($client->birth_date)
                                        {{ $client->birth_date->format('d/m/Y') }}
                                        <span class="text-ink-subtle">· {{ trans_choice(':count year|:count years', $client->age()) }}</span>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            @if ($this->managesClients)
                                <div class="{{ $field }}">
                                    <dt class="text-ink-subtle">{{ __('Responsible') }}</dt>
                                    <dd class="text-ink">{{ $client->responsible?->name ?? __('No responsible') }}</dd>
                                </div>
                            @endif
                            <div class="{{ $field }}">
                                <dt class="text-ink-subtle">{{ __('Client since') }}</dt>
                                <dd class="tabular-nums text-ink">{{ $client->created_at->format('d/m/Y') }}</dd>
                            </div>
                        </dl>
                    </x-aco.section>

                    <livewire:pages::clients.profile-panel :client="$client" />

                    <livewire:pages::clients.access-panel :client="$client" />
                </div>

                <livewire:pages::clients.restrictions-panel :client="$client" />
            </div>
        </x-aco.tab-panel>
    </x-aco.tabs>

    <livewire:pages::clients.session-drawer :client="$client" />
    <livewire:pages::tasks.task-drawer />
</x-aco.page>
