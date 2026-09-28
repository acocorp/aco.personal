<?php

namespace App\Actions\Agenda;

use App\Data\AgendaEvent;
use App\Enums\AgendaLayer;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListAgendaEvents
{
    /**
     * Everything on the agenda between two days (both included), for what the
     * user can see: sessions, phases starting or ending, and students joining.
     * Sorted by day, day markers first, then sessions by time.
     *
     * @param  list<AgendaLayer>  $layers
     * @return Collection<int, AgendaEvent>
     */
    public function handle(User $user, CarbonInterface $from, CarbonInterface $to, array $layers, ?int $personalId = null): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $visibleStudents = fn (Builder $student) => $this->visibleStudents($student, $user, $personalId);

        return collect()
            ->concat(in_array(AgendaLayer::Sessions, $layers, true) ? $this->sessions($user, $from, $to, $personalId) : [])
            ->concat($this->phases($visibleStudents, $from, $to, $layers))
            ->concat(in_array(AgendaLayer::NewStudents, $layers, true) ? $this->newStudents($visibleStudents, $from, $to) : [])
            ->sort(fn (AgendaEvent $a, AgendaEvent $b) => [$a->day, $a->isTimed(), $a->startsAt, $a->title] <=> [$b->day, $b->isTimed(), $b->startsAt, $b->title])
            ->values();
    }

    /**
     * Students the user can see, optionally only one personal's.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    private function visibleStudents(Builder $query, User $user, ?int $personalId): Builder
    {
        return $query->visibleTo($user)->when($personalId, fn (Builder $query) => $query->where('personal_id', $personalId));
    }

    /**
     * @return Collection<int, AgendaEvent>
     */
    private function sessions(User $user, CarbonInterface $from, CarbonInterface $to, ?int $personalId): Collection
    {
        return Appointment::query()
            ->visibleTo($user)
            // Full student: the policy behind the session modal needs its team and personal.
            ->with(['student', 'personal:id,name'])
            ->when($personalId, fn (Builder $query) => $query->where('personal_id', $personalId))
            ->whereBetween('starts_at', [$from, $to])
            ->get()
            ->map(fn (Appointment $appointment) => new AgendaEvent(
                layer: AgendaLayer::Sessions,
                key: 'appointment-'.$appointment->ulid,
                day: $appointment->starts_at->copy()->startOfDay(),
                title: (string) $appointment->student?->name,
                startsAt: $appointment->starts_at,
                endsAt: $appointment->ends_at,
                appointment: $appointment,
            ));
    }

    /**
     * @param  Closure(Builder<Student>): Builder<Student>  $visibleStudents
     * @param  list<AgendaLayer>  $layers
     * @return Collection<int, AgendaEvent>
     */
    private function phases(Closure $visibleStudents, CarbonInterface $from, CarbonInterface $to, array $layers): Collection
    {
        $starts = in_array(AgendaLayer::PhaseStarts, $layers, true);
        $ends = in_array(AgendaLayer::PhaseEnds, $layers, true);

        if (! $starts && ! $ends) {
            return collect();
        }

        $range = [$from->toDateString(), $to->toDateString()];

        $programs = Program::query()
            ->whereHas('student', $visibleStudents)
            // Whole student and team: the policy behind "renew" reads both.
            ->with('student.team')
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
                    title: (string) $program->student?->name,
                    program: $program,
                    student: $program->student,
                );
            }

            if ($ends && $program->ends_on->betweenIncluded($from, $to)) {
                $events[] = new AgendaEvent(
                    layer: AgendaLayer::PhaseEnds,
                    key: 'phase-end-'.$program->ulid,
                    day: $program->ends_on,
                    title: (string) $program->student?->name,
                    program: $program,
                    student: $program->student,
                    attention: $toRenew->has($program->id),
                );
            }

            return $events;
        });
    }

    /**
     * @param  Closure(Builder<Student>): Builder<Student>  $visibleStudents
     * @return Collection<int, AgendaEvent>
     */
    private function newStudents(Closure $visibleStudents, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $visibleStudents(Student::query())
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'ulid', 'name', 'created_at'])
            ->map(fn (Student $student) => new AgendaEvent(
                layer: AgendaLayer::NewStudents,
                key: 'student-'.$student->ulid,
                day: $student->created_at->copy()->startOfDay(),
                title: $student->name,
                student: $student,
            ));
    }
}
