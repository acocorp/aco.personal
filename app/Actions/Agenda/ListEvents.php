<?php

namespace App\Actions\Agenda;

use App\Data\AgendaEvent;
use App\Enums\AgendaLayer;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Program;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListEvents
{
    /**
     * @param  list<AgendaLayer>  $layers
     * @return Collection<int, AgendaEvent>
     */
    public function handle(User $user, CarbonInterface $from, CarbonInterface $to, array $layers, ?int $trainerId = null): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $visibleClients = fn (Builder $client) => $this->visibleClients($client, $user, $trainerId);

        return collect()
            ->concat(in_array(AgendaLayer::Sessions, $layers, true) ? $this->sessions($user, $from, $to, $trainerId) : [])
            ->concat($this->phases($visibleClients, $from, $to, $layers))
            ->concat(in_array(AgendaLayer::NewClients, $layers, true) ? $this->newClients($visibleClients, $from, $to) : [])
            ->sort(fn (AgendaEvent $a, AgendaEvent $b) => [$a->day, $a->isTimed(), $a->startsAt, $a->title] <=> [$b->day, $b->isTimed(), $b->startsAt, $b->title])
            ->values();
    }

    /**
     * @param  Builder<Client>  $query
     * @return Builder<Client>
     */
    private function visibleClients(Builder $query, User $user, ?int $trainerId): Builder
    {
        return $query->visibleTo($user)->when($trainerId, fn (Builder $query) => $query->where('responsible_id', $trainerId));
    }

    /**
     * @return Collection<int, AgendaEvent>
     */
    private function sessions(User $user, CarbonInterface $from, CarbonInterface $to, ?int $trainerId): Collection
    {
        return Appointment::query()
            ->visibleTo($user)
            ->with(['client', 'trainer:id,name'])
            ->when($trainerId, fn (Builder $query) => $query->where('trainer_id', $trainerId))
            ->whereBetween('starts_at', [$from, $to])
            ->get()
            ->map(fn (Appointment $appointment) => new AgendaEvent(
                layer: AgendaLayer::Sessions,
                key: 'appointment-'.$appointment->ulid,
                day: $appointment->starts_at->copy()->startOfDay(),
                title: (string) $appointment->client?->name,
                startsAt: $appointment->starts_at,
                endsAt: $appointment->ends_at,
                appointment: $appointment,
            ));
    }

    /**
     * @param  Closure(Builder<Client>): Builder<Client>  $visibleClients
     * @param  list<AgendaLayer>  $layers
     * @return Collection<int, AgendaEvent>
     */
    private function phases(Closure $visibleClients, CarbonInterface $from, CarbonInterface $to, array $layers): Collection
    {
        $starts = in_array(AgendaLayer::PhaseStarts, $layers, true);
        $ends = in_array(AgendaLayer::PhaseEnds, $layers, true);

        if (! $starts && ! $ends) {
            return collect();
        }

        $range = [$from->toDateString(), $to->toDateString()];

        $programs = Program::query()
            ->whereHas('client', $visibleClients)
            ->with('client.team')
            ->where(function (Builder $query) use ($starts, $ends, $range) {
                $query->when($starts, fn (Builder $query) => $query->orWhereBetween('starts_on', $range))
                    ->when($ends, fn (Builder $query) => $query->orWhereBetween('ends_on', $range));
            })
            ->get();

        $toRenew = $ends ? Program::query()->needsRenewal()->whereKey($programs->modelKeys())->pluck('id')->flip() : collect();

        return $programs->flatMap(function (Program $program) use ($starts, $ends, $from, $to, $toRenew) {
            $events = [];

            if ($starts && $program->starts_on->betweenIncluded($from, $to)) {
                $events[] = new AgendaEvent(
                    layer: AgendaLayer::PhaseStarts,
                    key: 'phase-start-'.$program->ulid,
                    day: $program->starts_on,
                    title: (string) $program->client?->name,
                    program: $program,
                    client: $program->client,
                );
            }

            if ($ends && $program->ends_on->betweenIncluded($from, $to)) {
                $events[] = new AgendaEvent(
                    layer: AgendaLayer::PhaseEnds,
                    key: 'phase-end-'.$program->ulid,
                    day: $program->ends_on,
                    title: (string) $program->client?->name,
                    program: $program,
                    client: $program->client,
                    attention: $toRenew->has($program->id),
                );
            }

            return $events;
        });
    }

    /**
     * @param  Closure(Builder<Client>): Builder<Client>  $visibleClients
     * @return Collection<int, AgendaEvent>
     */
    private function newClients(Closure $visibleClients, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $visibleClients(Client::query())
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'ulid', 'name', 'created_at'])
            ->map(fn (Client $client) => new AgendaEvent(
                layer: AgendaLayer::NewClients,
                key: 'client-'.$client->ulid,
                day: $client->created_at->copy()->startOfDay(),
                title: $client->name,
                client: $client,
            ));
    }
}
