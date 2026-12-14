<?php

use App\Actions\Clients\AddNote;
use App\Actions\Clients\SummarizeHighlights;
use App\Models\Client;
use App\Models\WorkoutSession;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Client $client;

    public string $note = '';

    /**
     * @return array{planned: list<int>, done: list<int>, missed: list<int>, streak: int, adherence: ?int, record: ?array{name: string, max: float, gain: float}}
     */
    #[Computed]
    public function highlights(): array
    {
        return app(SummarizeHighlights::class)->handle($this->client, $this->client->currentProgram());
    }

    /**
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return $this->client->sessions()->limit(3)->get();
    }

    public function addNote(AddNote $addNote): void
    {
        Gate::authorize('update', $this->client);

        $this->validate(['note' => ['required', 'string', 'max:2000']]);

        $addNote->handle(Auth::user(), $this->client, $this->note);

        $this->reset('note');
        $this->dispatch('aco-note-added');

        Flux::toast(variant: 'success', text: __('Note saved.'));
    }
}; ?>

@php
    $highlights = $this->highlights;
    $phone = $client->phone ? preg_replace('/[^\d+]/', '', $client->phone) : null;
    $whatsapp = $client->whatsappUrl();
    $link = 'inline-flex items-center gap-0.5 text-[13px] font-medium text-ink-muted hover:text-ink focus-ring';
@endphp

<div class="space-y-3 text-sm" data-test="client-summary">
    <section class="dark card space-y-5 p-5">
        <div class="flex items-center gap-3.5">
            <x-aco.ring :value="$highlights['adherence'] ?? 0" :label="__('Frequency :value%', ['value' => $highlights['adherence'] ?? 0])" :stroke="2.4" class="size-16">
                <flux:avatar :name="$client->name" size="lg" circle />
            </x-aco.ring>
            <div class="min-w-0">
                <a href="{{ route('clients.show', $client) }}" wire:navigate class="headline block truncate text-[1.875rem] leading-8 text-ink hover:underline focus-ring">{{ $client->name }}</a>
                <p class="mt-0.5 truncate text-xs text-ink-subtle"><x-aco.meta :items="[$client->status->label(), $client->goalSummary()]" /></p>
            </div>
        </div>

        <div class="flex items-end justify-between gap-3" data-test="summary-week">
            <div>
                <div class="headline text-[1.875rem] leading-none text-ink">{{ count($highlights['done']) }}@if ($highlights['planned'] !== [])<span class="text-lg text-ink-subtle">/{{ count($highlights['planned']) }}</span>@endif</div>
                <div class="mt-1 text-xs text-ink-muted">{{ __('This week') }}</div>
            </div>
            <x-aco.week :planned="$highlights['planned']" :done="$highlights['done']" :missed="$highlights['missed']" />
        </div>

        @if ($phone || $client->email)
            <div class="flex gap-2 *:flex-1">
                @if ($whatsapp)
                    <flux:button size="sm" variant="primary" icon="chat-bubble-left-right" :href="$whatsapp" target="_blank" rel="noopener" data-test="summary-whatsapp">WhatsApp</flux:button>
                @endif
                @if ($phone)
                    <flux:button size="sm" icon="phone" href="tel:{{ $phone }}" :title="$client->phone" data-test="summary-call">{{ __('Call') }}</flux:button>
                @else
                    <flux:button size="sm" icon="envelope" href="mailto:{{ $client->email }}" :title="$client->email" data-test="summary-email">{{ __('E-mail') }}</flux:button>
                @endif
            </div>
        @endif
    </section>

    <section class="card space-y-5 p-5">
        @if ($client->restrictions->isNotEmpty())
            <div class="space-y-2" data-test="summary-restrictions">
                @foreach ($client->restrictions as $restriction)
                    <x-aco.alert :tone="$restriction->severity->tone()" :title="$restriction->target_name" wire:key="summary-restriction-{{ $restriction->id }}">
                        <x-aco.meta :items="[$restriction->severity->label(), $restriction->note]" />
                    </x-aco.alert>
                @endforeach
            </div>
        @endif

        @if ($this->sessions->isNotEmpty())
            <div class="space-y-2.5" data-test="summary-sessions">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="headline text-[1.1875rem] leading-6 text-ink">{{ __('Latest workouts') }}</h3>
                    <a href="{{ route('clients.show', $client).'#historico' }}" wire:navigate class="{{ $link }}">{{ __('History') }}<flux:icon.chevron-right variant="micro" class="size-3.5" /></a>
                </div>
                <ul class="space-y-2">
                    @foreach ($this->sessions as $session)
                        <li wire:key="summary-session-{{ $session->ulid }}" class="flex items-center gap-2.5">
                            <x-aco.status-icon :status="$session->status" class="size-4.5" />
                            <span class="min-w-0 flex-1 truncate font-medium text-ink">{{ $session->workout_label }}</span>
                            <span class="shrink-0 text-ink-muted tabular-nums">{{ $session->performed_on->translatedFormat('D, d/m') }}</span>
                            <span class="sr-only">{{ $session->status->label() }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div
            x-data="{ open: false, write() { this.open = true; setTimeout(() => this.$refs.composer?.querySelector('textarea')?.focus(), 60); } }"
            x-on:aco-note-added.window="open = false"
            @class(['space-y-3', 'border-t border-line pt-4' => $client->restrictions->isNotEmpty() || $this->sessions->isNotEmpty()])
        >
            @can('update', $client)
                <x-client.note-form x-show="open" x-cloak wire:submit="addNote" x-ref="composer" model="note" :consent="(bool) $client->consent_at" test="summary-note" />
            @endcan

            <div class="flex items-center gap-2">
                @can('update', $client)
                    <flux:button size="sm" icon="plus" x-show="! open" x-on:click="write()" data-test="summary-note-new">{{ __('New note') }}</flux:button>
                @endcan
                <a href="{{ route('clients.show', $client) }}" wire:navigate class="{{ $link }} ms-auto">{{ __('Open profile') }}<flux:icon.chevron-right variant="micro" class="size-3.5" /></a>
            </div>
        </div>
    </section>
</div>
