<?php

use App\Actions\Sessions\FindLastPerformances;
use App\Actions\Sessions\ParseLoad;
use App\Actions\Training\Finish;
use App\Actions\Training\Start;
use App\Data\Sequence;
use App\Enums\Feeling;
use App\Enums\SessionDifficulty;
use App\Models\Client;
use App\Models\ProgramTemplate;
use App\Models\SessionItemLog;
use App\Models\Training;
use App\Models\WorkoutItem;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    /** @var array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}> */
    public array $log = [];

    #[Locked]
    public ?int $focus = null;

    #[Locked]
    public bool $finishing = false;

    public ?int $difficulty = null;

    public string $feedback = '';

    public function mount(): void
    {
        if ($this->training === null) {
            $this->redirectRoute('client.home', navigate: true);

            return;
        }

        $this->log = $this->training->log;
        $this->focus = $this->training->current;
    }

    #[Computed]
    public function client(): Client
    {
        /** @var Client */
        return auth('client')->user();
    }

    #[Computed]
    public function training(): ?Training
    {
        return $this->client->training()->with('workout.program')->first();
    }

    /**
     * @return Collection<int, WorkoutItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->training?->workout->items()->get() ?? collect();
    }

    #[Computed]
    public function sequence(): Sequence
    {
        return Sequence::of($this->items, $this->log, $this->focus);
    }

    /**
     * @return Collection<string, SessionItemLog>
     */
    #[Computed]
    public function last(): Collection
    {
        return app(FindLastPerformances::class)->handle($this->client, $this->items->pluck('exercise_key')->unique()->values()->all());
    }

    public function done(): void
    {
        $this->validate();

        $sequence = $this->sequence;

        if ($sequence->next() === null) {
            $this->advance();

            return;
        }

        $this->log = $sequence->tick();
        $after = $this->refreshed();
        $open = $after->open();

        if ($open !== null && $after->closed($open)) {
            $this->focus = $after->following()?->items[0]->id ?? $this->focus;
        }

        $this->keep();
    }

    public function advance(): void
    {
        $this->validate();

        $this->focus = $this->sequence->following()?->items[0]->id ?? $this->focus;
        $this->keep();
    }

    public function undo(int $itemId, int $index): void
    {
        $this->validate();

        $this->log = $this->sequence->untick($itemId, $index);
        $this->focus = $itemId;
        $this->keep();
    }

    public function open(int $itemId): void
    {
        $this->validate();
        abort_unless($this->items->contains('id', $itemId), 404);

        $this->focus = $itemId;
        $this->keep();
    }

    public function skip(): void
    {
        $this->advance();

        Flux::modal('training-options')->close();
    }

    public function feel(): void
    {
        $this->validate();
        $this->keep();

        Flux::modal('training-feeling')->close();
    }

    public function restart(Start $start): void
    {
        $training = $this->training;
        abort_if($training === null, 404);

        $this->log = $start->fill($this->client, $training->workout);
        $this->focus = null;
        $this->finishing = false;
        $training->update(['log' => $this->log, 'current' => null, 'started_at' => now()]);
        unset($this->training, $this->sequence);

        Flux::modals()->close();
        $this->dispatch('training-restarted');
    }

    public function cancel(): void
    {
        $this->training?->delete();

        Flux::toast(text: __('Workout cancelled. Nothing was logged.'));
        $this->redirectRoute('client.home', navigate: true);
    }

    public function review(): void
    {
        $this->validate();
        $this->keep();
        $this->finishing = true;

        Flux::modals()->close();
    }

    public function resume(): void
    {
        $this->finishing = false;
    }

    public function save(Finish $finish): void
    {
        $this->validate();
        $this->keep();

        $training = $this->training;
        abort_if($training === null, 404);

        $finish->handle($training, $this->difficulty, blank($this->feedback) ? null : trim($this->feedback));

        Flux::toast(variant: 'success', text: __('Workout logged. :name sees it too.', ['name' => Illuminate\Support\Str::before((string) $this->client->responsible?->name, ' ') ?: __('Your personal trainer')]));
        $this->redirectRoute('client.home', navigate: true);
    }

    public function render()
    {
        return $this->view()->layout('layouts::client', ['bare' => true])->title($this->training?->workout->title() ?? __('Workout'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'log' => ['array'],
            'log.*.sets' => ['array'],
            'log.*.sets.*.kg' => ['nullable', 'string', 'max:10', function (string $attribute, mixed $value, Closure $fail) {
                if (! blank($value) && ParseLoad::kilograms((string) $value) === null) {
                    $fail(__('Use a number of kilograms, e.g., 22.5.'));
                }
            }],
            'log.*.sets.*.reps' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'log.*.sets.*.done' => ['boolean'],
            'log.*.kg' => ['nullable', 'string', 'max:10'],
            'log.*.feeling' => ['nullable', Rule::enum(Feeling::class)],
            'log.*.note' => ['nullable', 'string', 'max:500'],
            'difficulty' => ['nullable', Rule::enum(SessionDifficulty::class)],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function refreshed(): Sequence
    {
        unset($this->sequence);

        return $this->sequence;
    }

    private function keep(): void
    {
        $this->training?->update(['log' => $this->log, 'current' => $this->focus]);
        unset($this->sequence);
    }
}; ?>

@php
    $training = $this->training;
    $workout = $training->workout;
    $sequence = $this->sequence;
    $blocks = $sequence->blocks;
    $open = $sequence->open();
    $active = $sequence->next();
    $rest = $sequence->rest();
    $shown = $active ?? collect($open?->items ?? [])->firstWhere('id', $focus) ?? $open?->items[0];
    $index = $workout->program?->workouts()->pluck('id')->search($workout->id);
    $letter = ProgramTemplate::letter(is_int($index) ? $index : 0);
    $title = $workout->name ? __('Workout :label', ['label' => $letter]).' · '.$workout->name : __('Workout :label', ['label' => $letter]);
    $closed = collect($blocks)->filter(fn ($block) => $sequence->closed($block))->count();
    [$doneSets, $totalSets] = $sequence->counts();
    $trainer = Illuminate\Support\Str::before((string) $this->client->responsible?->name, ' ') ?: __('Your personal trainer');
@endphp

<div
    class="mx-auto flex min-h-dvh w-full max-w-xl flex-col"
    x-data="acoTimer({ key: 'aco-rest-{{ $training->id }}', event: 'rest-ended' })"
    x-on:rest.window="start($event.detail.seconds); if ($event.detail.seconds) $flux.modal('training-rest').show()"
    x-on:rest-ended="$flux.modal('training-rest').close()"
    x-on:training-restarted.window="stop()"
>
    <header class="sticky top-0 z-20 space-y-2.5 border-b border-line bg-canvas/95 px-3 pt-2 pb-3 backdrop-blur">
        <div class="grid grid-cols-[2.5rem_minmax(0,1fr)_2.5rem] items-center gap-2">
            <x-aco.icon-button icon="x-mark" :label="__('Leave for now')" :href="route('client.home')" wire:navigate data-test="training-leave" />
            <div class="min-w-0 text-center" x-data="acoClock({{ $training->started_at->getTimestampMs() }})">
                <div class="eyebrow truncate" data-test="training-title">{{ $title }}</div>
                <div class="headline text-[1.375rem] leading-6 text-ink" x-text="clock" wire:ignore>0:00</div>
            </div>
            <x-aco.icon-button icon="ellipsis-horizontal" :label="__('Workout options')" x-on:click="$flux.modal('training-options').show()" data-test="training-options" />
        </div>
        <x-aco.segments :done="$closed" :total="count($blocks)" tone="solid" :label="__(':done of :total exercises done', ['done' => $closed, 'total' => count($blocks)])" />
    </header>

    @if ($finishing)
        @include('pages.client.training-summary')
    @else
        <div class="flex-1 space-y-2.5 px-4 pt-4 pb-6">
            @if ($blocks === [])
                <x-aco.empty-state icon="queue-list" :title="__('This workout has no exercises yet.')" />
            @endif

            @foreach ($blocks as $position => $block)
                @php
                    $first = $block->items[0];
                    $names = collect($block->items)->map(fn ($item) => $item->exercise()->name)->implode(' + ');
                @endphp

                @if ($block === $open && $shown)
                    @php
                        $exercise = $shown->exercise();
                        $timed = $shown->measure === App\Enums\Measure::Time;
                        $unit = $timed ? __('sec') : __('reps');
                        $sets = $sequence->sets($shown);
                        $current = $active?->id === $shown->id ? $sequence->done($shown) : null;
                        $previous = $this->last->get($shown->exercise_key);
                        $setLabel = $block->superset()
                            ? __(':label done', ['label' => $block->label(array_search($shown, $block->items, true))])
                            : __('Set :number done', ['number' => $sequence->done($shown) + 1]);
                    @endphp

                    <article class="card dark scroll-mt-24 space-y-4 p-4" wire:key="block-{{ $first->id }}" x-init="$el.getBoundingClientRect().top > window.innerHeight * 0.6 || $el.getBoundingClientRect().top < 0 ? $el.scrollIntoView({ block: 'start', behavior: 'smooth' }) : null" data-test="training-current">
                        <div class="flex items-start gap-3">
                            <x-exercise.thumb :exercise="$exercise" :interactive="false" size="lg" />
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="eyebrow">{{ __(':position of :total', ['position' => $position + 1, 'total' => count($blocks)]) }}@if ($active) · {{ __('now') }}@endif</div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h1 class="headline text-[1.75rem] leading-7 tracking-wide text-ink uppercase">{{ $exercise->name }}</h1>
                                    @if ($shown->technique)
                                        <x-aco.badge tone="solid">{{ $shown->technique->name }}</x-aco.badge>
                                        <x-aco.info :label="__('What :name is', ['name' => $shown->technique->name])">
                                            <p class="font-medium">{{ $shown->technique->name }}</p>
                                            <p class="mt-1 text-[13px] text-ink-muted">{{ $shown->technique->description }}</p>
                                        </x-aco.info>
                                    @endif
                                </div>
                                <x-aco.meta class="text-[13px] tabular-nums text-ink-muted" :items="[$shown->prescription(), $shown->notes]" />
                            </div>
                        </div>

                        @if ($block->superset())
                            <ol class="divide-y divide-line overflow-hidden rounded-xl ring-1 ring-line" data-test="training-superset">
                                @foreach ($block->items as $place => $item)
                                    @php
                                        $now = $item->id === $shown->id;
                                        $finished = $sequence->finished($item);
                                    @endphp
                                    <li wire:key="pair-{{ $item->id }}">
                                        <button type="button" wire:click="open({{ $item->id }})" @disabled($active !== null) @class([
                                            'flex w-full items-center gap-3 px-3 py-2.5 text-start transition-colors duration-150 ease-fluid focus-ring',
                                            'bg-ink text-surface' => $now,
                                            'enabled:hover:bg-hover' => ! $now,
                                        ])>
                                            <span @class([
                                                'grid size-9 shrink-0 place-items-center rounded-lg headline text-base',
                                                'bg-surface text-ink' => $now,
                                                'bg-ink text-surface' => ! $now && $finished,
                                                'text-ink ring-1 ring-line-strong ring-inset' => ! $now && ! $finished,
                                            ])>{{ $block->label($place) }}</span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-semibold">{{ $item->exercise()->name }}</span>
                                                <span @class(['block text-xs tabular-nums', 'opacity-70' => $now, 'text-ink-subtle' => ! $now])>{{ __(':done of :total', ['done' => $sequence->done($item), 'total' => $sequence->total($item)]) }}</span>
                                            </span>
                                            @if ($now && $active)
                                                <span class="eyebrow text-surface opacity-70">{{ __('Now') }}</span>
                                            @elseif ($finished)
                                                <flux:icon.check variant="micro" class="size-4 text-ink-subtle" />
                                            @endif
                                        </button>
                                    </li>
                                @endforeach
                            </ol>
                            <p class="flex items-center gap-1.5 text-xs text-ink-subtle">
                                <flux:icon.link variant="micro" class="size-3.5" />
                                {{ $block->items[count($block->items) - 1]->rest_seconds ? __('No rest inside the superset; rest after :label.', ['label' => $block->label(count($block->items) - 1)]) : __('No rest inside the superset.') }}
                            </p>
                        @endif

                        <div class="flex items-center justify-between gap-3">
                            <span class="flex gap-1.5" role="img" aria-label="{{ __(':done of :total sets', ['done' => $sequence->done($shown), 'total' => count($sets)]) }}">
                                @foreach ($sets as $set)
                                    <span aria-hidden="true" @class(['size-3.5 rounded-full', 'bg-ink' => $set['done'], 'ring-[1.5px] ring-line-strong ring-inset' => ! $set['done']])></span>
                                @endforeach
                            </span>
                            <flux:button size="xs" icon="chat-bubble-left-ellipsis" x-on:click="$flux.modal('training-feeling').show()" data-test="training-feeling-open">
                                {{ ($feeling = Feeling::tryFrom((string) ($log[$shown->id]['feeling'] ?? ''))) ? $feeling->label() : __('How was it?') }}
                            </flux:button>
                        </div>

                        <div class="space-y-1.5">
                            @foreach ($sets as $number => $set)
                                <x-workout.set
                                    wire:key="set-{{ $shown->id }}-{{ $number }}"
                                    :number="$number + 1"
                                    :kg="'log.'.$shown->id.'.sets.'.$number.'.kg'"
                                    :reps="'log.'.$shown->id.'.sets.'.$number.'.reps'"
                                    :unit="$unit"
                                    :state="$set['done'] ? 'done' : ($current !== null && collect($sets)->search(fn ($row) => ! $row['done']) === $number ? 'current' : 'pending')"
                                    :undo="$set['done'] ? 'undo('.$shown->id.', '.$number.')' : null"
                                />
                            @endforeach
                            @error('log.*')
                                <p class="px-1.5 text-xs text-danger">{{ $message }}</p>
                            @enderror
                            @if ($previous)
                                <p class="flex items-center gap-1.5 px-1.5 pt-1 text-xs text-ink-subtle tabular-nums" data-test="training-last">
                                    <flux:icon.clock variant="micro" class="size-3.5" />
                                    {{ __('Last time (:date): :summary', ['date' => $previous->session->performed_on->format('d/m'), 'summary' => $previous->summary()]) }}
                                </p>
                            @endif
                        </div>

                        @if ($timed && $active?->id === $shown->id && $shown->seconds)
                            <div class="grid justify-items-center gap-3 pt-1" x-data="acoTimer({ event: 'set-ended' })" x-on:set-ended="$wire.done(); $dispatch('rest', { seconds: {{ $rest ?? 0 }} })" data-test="training-countdown">
                                <x-aco.ring live="running ? percent : 100" tone="solid" :label="__('Set timer')" stroke="2.5" class="size-40">
                                    <span class="relative headline text-5xl text-ink" x-text="running ? clock : '{{ App\Enums\Measure::duration($shown->seconds) }}'">{{ App\Enums\Measure::duration($shown->seconds) }}</span>
                                </x-aco.ring>
                                <div class="flex gap-2">
                                    <flux:button size="sm" variant="primary" icon="play" x-show="! running" x-on:click="start({{ (int) ($sets[$sequence->done($shown)]['reps'] ?? $shown->seconds) ?: $shown->seconds }})">{{ __('Start :time', ['time' => App\Enums\Measure::duration($shown->seconds)]) }}</flux:button>
                                    <flux:button size="sm" icon="arrow-path" x-show="running" x-cloak x-on:click="reset()">{{ __('Restart') }}</flux:button>
                                    <flux:button size="sm" icon="stop" x-show="running" x-cloak x-on:click="stop()">{{ __('Stop') }}</flux:button>
                                </div>
                            </div>
                        @endif
                    </article>
                @else
                    @php
                        $finished = $sequence->closed($block);
                        $started = collect($block->items)->sum(fn ($item) => $sequence->done($item));
                        $feelings = collect($block->items)->map(fn ($item) => Feeling::tryFrom((string) ($log[$item->id]['feeling'] ?? '')))->filter();
                    @endphp
                    <button
                        type="button"
                        wire:click="open({{ $first->id }})"
                        wire:key="block-{{ $first->id }}"
                        class="flex w-full items-center gap-3 card px-3.5 py-3 text-start transition-colors duration-150 ease-fluid hover:bg-hover focus-ring"
                        data-test="training-block"
                    >
                        <span @class([
                            'grid size-8 shrink-0 place-items-center rounded-full headline text-sm',
                            'bg-ink text-surface' => $finished,
                            'text-ink-muted ring-1 ring-line-strong ring-inset' => ! $finished,
                        ])>
                            @if ($finished)
                                <flux:icon.check variant="micro" class="size-4" />
                            @else
                                {{ $block->superset() ? $block->letter : $position + 1 }}
                            @endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span @class(['block truncate text-sm font-medium', 'text-ink-muted' => $finished, 'text-ink' => ! $finished])>{{ $names }}</span>
                            <span class="block truncate text-xs text-ink-subtle tabular-nums">
                                @if ($finished)
                                    {{ collect($block->items)->map(fn ($item) => $sequence->summary($item))->implode(' + ') }}{{ $feelings->isNotEmpty() ? ' · '.$feelings->map->label()->implode(', ') : '' }}
                                @elseif ($started > 0)
                                    {{ __(':done of :total sets', ['done' => $started, 'total' => collect($block->items)->sum(fn ($item) => $sequence->total($item))]) }}
                                @elseif ($block->superset())
                                    {{ __('Superset') }} · {{ trans_choice(':count round|:count rounds', max(collect($block->items)->map(fn ($item) => $sequence->total($item))->all())) }}
                                @else
                                    {{ $first->prescription() }}
                                @endif
                            </span>
                        </span>
                        @if ($block->superset())
                            <x-aco.badge>{{ collect($block->items)->keys()->map(fn ($place) => $block->label($place))->implode(' ') }}</x-aco.badge>
                        @elseif ($first->measure === App\Enums\Measure::Time)
                            <flux:icon.clock variant="micro" class="size-4 text-ink-subtle" />
                        @endif
                    </button>
                @endif
            @endforeach
        </div>

        <x-aco.dock>
            <button
                type="button"
                x-show="running"
                x-cloak
                x-on:click="$flux.modal('training-rest').show()"
                class="flex h-14 shrink-0 items-center gap-2 rounded-full border-2 border-ink bg-surface ps-3.5 pe-4 text-ink transition-colors duration-150 ease-fluid hover:bg-hover focus-ring"
                aria-label="{{ __('Rest') }}"
                data-test="training-rest-chip"
            >
                <flux:icon.clock class="size-5" />
                <span class="headline text-2xl leading-none" x-text="clock"></span>
            </button>

            @if ($sequence->complete())
                <flux:button variant="primary" icon="check" wire:click="review" class="min-h-14 flex-1 tracking-wide uppercase" data-test="training-finish">{{ __('Finish workout') }}</flux:button>
            @elseif ($active)
                <flux:button
                    variant="primary"
                    icon="check"
                    x-on:click="$wire.done(); $dispatch('rest', { seconds: {{ $rest ?? 0 }} })"
                    class="min-h-14 flex-1 tracking-wide uppercase"
                    data-test="training-done"
                >{{ $setLabel ?? __('Set done') }}</flux:button>
            @else
                <flux:button variant="primary" icon-trailing="arrow-right" wire:click="advance" class="min-h-14 flex-1 tracking-wide uppercase" data-test="training-next">{{ __('Next exercise') }}</flux:button>
            @endif
        </x-aco.dock>
    @endif

    <x-aco.drawer name="training-rest" position="bottom" class="dark" :title="__('Rest')">
        <div class="grid justify-items-center gap-5 pb-2 text-center" data-test="training-rest">
            <x-aco.ring live="percent" tone="solid" :label="__('Rest left')" stroke="2.5" class="size-56">
                <span class="relative headline text-7xl leading-none text-ink" x-text="clock">0:00</span>
            </x-aco.ring>
            @if ($active)
                <div class="space-y-1">
                    <div class="eyebrow">{{ __('Next') }} · {{ __('set :number of :total', ['number' => $sequence->done($active) + 1, 'total' => $sequence->total($active)]) }}</div>
                    <div class="headline text-2xl leading-7 tracking-wide text-ink uppercase">{{ $active->exercise()->name }}</div>
                </div>
            @endif
            <div class="grid w-full grid-cols-3 gap-2">
                <flux:button x-on:click="add(-15)">−15s</flux:button>
                <flux:button icon="arrow-path" x-on:click="reset()">{{ __('Restart') }}</flux:button>
                <flux:button x-on:click="add(15)">+15s</flux:button>
            </div>
            <flux:button variant="primary" icon="forward" x-on:click="stop(); $flux.modal('training-rest').close()" class="min-h-14 w-full tracking-wide uppercase" data-test="training-rest-skip">{{ __('Skip rest') }}</flux:button>
        </div>
    </x-aco.drawer>

    <x-aco.drawer name="training-feeling" position="bottom" :title="__('How was it?')" :description="$shown ? $shown->exercise()->name : null">
        @if ($shown)
            <form wire:submit="feel" class="space-y-5" data-test="training-feeling">
                <p class="text-sm text-ink-muted">{{ __(':name sees it with your loads.', ['name' => $trainer]) }}</p>
                <div class="grid grid-cols-4 gap-2" role="radiogroup" aria-label="{{ __('How was it?') }}">
                    @foreach (Feeling::cases() as $option)
                        <x-aco.filter-chip as="radio" size="lg" name="feeling-{{ $shown->id }}" value="{{ $option->value }}" wire:model="log.{{ $shown->id }}.feeling" wire:key="feeling-{{ $shown->id }}-{{ $option->value }}">
                            <x-slot:figure><x-workout.feeling :feeling="$option" /></x-slot:figure>
                            {{ $option->label() }}
                        </x-aco.filter-chip>
                    @endforeach
                </div>
                <flux:textarea wire:model="log.{{ $shown->id }}.note" :label="__('Note for :name', ['name' => $trainer])" :placeholder="__('Optional')" rows="3" maxlength="500" />
                <div class="grid grid-cols-2 gap-2">
                    <flux:modal.close><flux:button class="w-full">{{ __('Not now') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="training-feeling-save">{{ __('Save') }}</flux:button>
                </div>
            </form>
        @endif
    </x-aco.drawer>

    <x-aco.drawer name="training-options" position="bottom" :title="__('Options')" :description="$title">
        <div class="divide-y divide-line" data-test="training-menu">
            @if ($sequence->following())
                <x-aco.menu-item icon="forward" :label="__('Skip this exercise')" :description="__('Goes to the next one; it comes back at the end.')" wire:click="skip" data-test="training-skip" />
            @endif
            @if ($doneSets > 0)
                <x-aco.menu-item icon="check" :label="__('Finish now')" :description="__('Saves what you did as a partial workout.')" wire:click="review" data-test="training-review" />
            @endif
            <x-aco.menu-item
                icon="arrow-uturn-left"
                :label="__('Start over')"
                :description="__('Clears every set and starts from the first exercise.')"
                wire:click="restart"
                wire:aco-confirm="{{ __('Start the workout over?') }}"
                data-confirm-body="{{ __('Every set marked so far is cleared.') }}"
                data-confirm-label="{{ __('Start over') }}"
                data-test="training-restart"
            />
            <x-aco.menu-item
                icon="x-mark"
                danger
                :label="__('Cancel workout')"
                :description="__('Throws everything away; nothing is logged.')"
                wire:click="cancel"
                wire:aco-confirm="{{ __('Cancel this workout?') }}"
                data-confirm-body="{{ __('Nothing from today is logged.') }}"
                data-confirm-label="{{ __('Cancel workout') }}"
                data-test="training-cancel"
            />
        </div>
    </x-aco.drawer>
</div>
