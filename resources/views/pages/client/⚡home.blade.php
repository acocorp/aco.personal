<?php

use App\Actions\Clients\SummarizeFrequency;
use App\Actions\Sessions\SuggestWorkout;
use App\Enums\AppointmentStatus;
use App\Enums\SessionStatus;
use App\Livewire\Concerns\StartsTraining;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Scopes\TeamScope;
use App\Models\Training;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    use StartsTraining;

    public const NEXT_SESSIONS = 5;

    public const THUMBNAILS = 6;

    #[Computed]
    public function client(): Client
    {
        /** @var Client */
        return auth('client')->user();
    }

    #[Computed]
    public function program(): ?Program
    {
        return $this->client->currentProgram()?->load(['workouts' => fn ($query) => $query->withCount('items')]);
    }

    #[Computed]
    public function today(): ?Workout
    {
        $suggested = $this->program ? app(SuggestWorkout::class)->handle($this->program, now()) : null;

        return $suggested ? $this->program->workouts->firstWhere('id', $suggested->id)?->load('items') : null;
    }

    #[Computed]
    public function training(): ?Training
    {
        return $this->client->training()->first();
    }

    /**
     * @return Collection<int, WorkoutSession>
     */
    #[Computed]
    public function week(): Collection
    {
        return $this->client->sessions()->reorder()
            ->whereBetween('performed_on', [now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(), now()->endOfWeek(CarbonInterface::SUNDAY)->toDateString()])
            ->where('status', '!=', SessionStatus::Skipped)
            ->orderBy('performed_on')
            ->get(['id', 'workout_id', 'performed_on']);
    }

    #[Computed]
    public function streak(): int
    {
        $weeks = array_reverse(app(SummarizeFrequency::class)->handle($this->client, 12)['weeks']);

        if ($weeks[0]['count'] === 0) {
            array_shift($weeks);
        }

        $streak = 0;

        foreach ($weeks as $week) {
            if ($week['count'] === 0) {
                break;
            }

            $streak++;
        }

        return $streak;
    }

    /**
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function sessions(): Collection
    {
        return Appointment::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('team_id', $this->client->team_id)
            ->where('client_id', $this->client->id)
            ->where('status', AppointmentStatus::Scheduled)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(self::NEXT_SESSIONS)
            ->get(['id', 'starts_at', 'ends_at']);
    }

    public function render()
    {
        return $this->view()->layout('layouts::client')->title(__('Your workouts'));
    }
}; ?>

@php
    $client = $this->client;
    $program = $this->program;
    $today = $this->today;
    $training = $this->training;
    $firstName = Illuminate\Support\Str::before($client->name, ' ') ?: $client->name;
    $trainer = Illuminate\Support\Str::before((string) $client->responsible?->name, ' ');
    $letters = $program ? $program->workouts->values()->mapWithKeys(fn ($workout, $index) => [$workout->id => ProgramTemplate::letter($index)]) : collect();
    $done = $this->week->whereNotNull('workout_id')->keyBy('workout_id');
    $planned = $program ? $program->workouts->sum(fn ($workout) => $workout->weekdays->count()) : 0;
    $ordered = $program ? $program->workouts->sortBy(fn ($workout) => $workout->id === $today?->id ? 0 : 1)->values() : collect();
    $next = $training?->workout_id ? $program?->workouts->firstWhere('id', $training->workout_id) : null;
    $doneToday = $today !== null && $this->week->contains(fn ($session) => $session->workout_id === $today->id && $session->performed_on->isToday());
    $cta = $next ?? ($doneToday ? null : $today);
@endphp

<div @class(['space-y-7', 'pb-24' => $cta])>
    <header class="flex items-center justify-between gap-4">
        <div class="min-w-0 space-y-2">
            <div class="eyebrow first-letter:uppercase">{{ now()->translatedFormat('l, d/m') }}</div>
            <h1 class="headline text-[2.25rem] leading-none text-ink" data-test="client-greeting">{{ __('Hi, :name!', ['name' => $firstName]) }}</h1>
            @if ($this->streak >= 2)
                <x-aco.badge data-test="client-streak"><flux:icon.fire variant="micro" class="size-3.5" />{{ __(':count weeks in a row', ['count' => $this->streak]) }}</x-aco.badge>
            @endif
        </div>

        @if ($planned > 0)
            <x-aco.ring :value="$this->week->count() / $planned * 100" tone="solid" :label="__(':done of :total workouts this week', ['done' => $this->week->count(), 'total' => $planned])" class="size-17" data-test="client-week">
                <span class="relative grid justify-items-center gap-0.5">
                    <span class="headline text-[1.375rem] leading-none text-ink">{{ $this->week->count() }}/{{ $planned }}</span>
                    <span class="text-[9px] font-semibold tracking-wider text-ink-subtle uppercase">{{ __('week') }}</span>
                </span>
            </x-aco.ring>
        @endif
    </header>

    @if ($program === null)
        <x-aco.empty-state
            icon="clipboard-document-list"
            :title="__('Your phase is not ready yet')"
            :description="__(':trainer sets up your workouts, and they show up here.', ['trainer' => $client->responsible?->name ?: __('Your personal trainer')])"
            data-test="client-no-phase"
        />
    @else
        <section class="space-y-2.5" data-test="client-phase">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="eyebrow truncate">{{ $program->name }}</h2>
                <span class="shrink-0 text-xs text-ink-subtle tabular-nums">{{ __('week :week of :weeks', ['week' => $program->week(), 'weeks' => $program->weeks()]) }}</span>
            </div>

            @if ($program->workouts->isEmpty())
                <p class="text-sm text-ink-subtle">{{ __('The workouts of this phase are on their way.') }}</p>
            @else
                <div class="space-y-2" data-test="client-workouts">
                    @foreach ($ordered as $workout)
                        @php
                            $last = $done->get($workout->id);
                            $going = $training?->workout_id === $workout->id;
                            $meta = [
                                match (true) {
                                    $going => __('In progress'),
                                    (bool) $last?->performed_on->isToday() => __('Done today'),
                                    $workout->id === $today?->id => __('Today'),
                                    $last !== null => __('Done :day', ['day' => $last->performed_on->translatedFormat('l')]),
                                    default => null,
                                },
                                trans_choice(':count exercise|:count exercises', $workout->items_count),
                                $workout->days(),
                            ];
                        @endphp

                        @if ($workout->id === $today?->id)
                            <a href="{{ route('client.workout', $workout->label) }}" wire:navigate wire:key="workout-{{ $workout->id }}" class="block space-y-3.5 card dark p-3.5 transition-opacity duration-150 ease-fluid hover:opacity-95 focus-ring" data-test="client-today">
                                <span class="flex items-center gap-3">
                                    <span class="grid size-13 shrink-0 place-items-center rounded-xl bg-ink headline text-[2rem] leading-none text-surface" aria-hidden="true">{{ $letters[$workout->id] }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="sr-only">{{ $letters[$workout->id] }} · </span>
                                        <span class="block truncate headline text-2xl leading-7 tracking-wide text-ink uppercase">{{ $workout->title() }}</span>
                                        <x-aco.meta class="text-[12.5px] text-ink-subtle tabular-nums" :items="$meta" />
                                    </span>
                                    @if ($doneToday && ! $going)
                                        <x-aco.badge data-test="client-today-done"><flux:icon.check variant="micro" class="size-3.5" />{{ __('Done') }}</x-aco.badge>
                                    @endif
                                    <flux:icon.chevron-right variant="micro" class="size-4 text-ink-subtle" />
                                </span>
                                @if ($workout->items->isNotEmpty())
                                    <span class="grid grid-cols-6 gap-1.5" aria-hidden="true">
                                        @foreach ($workout->items->take(self::THUMBNAILS) as $item)
                                            <x-exercise.thumb :exercise="$item->exercise()" :interactive="false" size="square" />
                                        @endforeach
                                    </span>
                                @endif
                            </a>
                        @else
                            <a href="{{ route('client.workout', $workout->label) }}" wire:navigate wire:key="workout-{{ $workout->id }}" class="flex items-center gap-3 card p-3.5 transition-colors duration-150 ease-fluid hover:bg-hover focus-ring" data-test="client-workout">
                                <span @class(['grid size-13 shrink-0 place-items-center rounded-xl headline text-[2rem] leading-none', 'bg-selected text-ink-muted' => $last, 'bg-ink text-surface' => ! $last]) aria-hidden="true">{{ $letters[$workout->id] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="sr-only">{{ $letters[$workout->id] }} · </span>
                                    <span @class(['block truncate headline text-2xl leading-7 tracking-wide uppercase', 'text-ink-muted' => $last, 'text-ink' => ! $last])>{{ $workout->title() }}</span>
                                    <x-aco.meta class="text-[12.5px] text-ink-subtle tabular-nums" :items="$meta" />
                                </span>
                                @if ($going)
                                    <x-aco.badge tone="solid">{{ __('In progress') }}</x-aco.badge>
                                @elseif ($last)
                                    <x-aco.badge><flux:icon.check variant="micro" class="size-3.5" />{{ __('Done') }}</x-aco.badge>
                                @endif
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($this->sessions->isNotEmpty() || $client->responsible?->whatsappUrl())
        <section class="space-y-2.5" data-test="client-sessions">
            <h2 class="eyebrow">{{ $trainer !== '' ? __('With :name', ['name' => $trainer]) : __('Next sessions') }}</h2>
            @if ($this->sessions->isNotEmpty())
                <x-aco.rows>
                    @foreach ($this->sessions as $appointment)
                        <x-aco.row wire:key="session-{{ $appointment->id }}">
                            <x-slot:leading><x-aco.date-tile :date="$appointment->starts_at" /></x-slot:leading>
                            <span class="tabular-nums">{{ $appointment->starts_at->format('H:i') }}–{{ $appointment->ends_at->format('H:i') }}</span>
                            <x-slot:meta>
                                <span class="first-letter:uppercase">{{ $appointment->starts_at->isToday() ? __('Today') : ($appointment->starts_at->isTomorrow() ? __('Tomorrow') : $appointment->starts_at->translatedFormat('l')) }}</span>
                            </x-slot:meta>
                        </x-aco.row>
                    @endforeach
                </x-aco.rows>
            @endif
            @if ($whatsapp = $client->responsible?->whatsappUrl())
                <flux:button icon="chat-bubble-left-ellipsis" :href="$whatsapp" target="_blank" rel="noopener" class="w-full" data-test="client-trainer-whatsapp">{{ __('Talk to :trainer on WhatsApp', ['trainer' => $trainer]) }}</flux:button>
            @endif
        </section>
    @endif

    @if ($cta)
        <x-aco.dock fixed>
            @if ($next)
                <flux:button variant="primary" icon="play" :href="route('client.training')" wire:navigate class="min-h-14 w-full tracking-wide uppercase" data-test="client-continue">
                    {{ __('Continue workout :label', ['label' => $letters[$next->id] ?? $next->label]) }}
                </flux:button>
            @else
                <flux:button variant="primary" icon="play" wire:click="start({{ $cta->id }})" class="min-h-14 w-full tracking-wide uppercase" data-test="client-start">
                    {{ __('Start workout :label', ['label' => $letters[$cta->id] ?? $cta->label]) }}
                </flux:button>
            @endif
        </x-aco.dock>
    @endif
</div>
