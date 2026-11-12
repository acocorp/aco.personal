<?php

namespace App\Services;

use App\Actions\Sessions\SuggestWorkout;
use App\Actions\Students\DescribeActivity;
use App\Actions\Students\SummarizeFrequency;
use App\Data\AttentionItem;
use App\Data\RecentItem;
use App\Enums\AppointmentStatus;
use App\Enums\AttentionLevel;
use App\Enums\ProgramStatus;
use App\Enums\RecentWeight;
use App\Enums\SessionStatus;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Models\Appointment;
use App\Models\ProfileTemplate;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentNote;
use App\Models\StudentRestriction;
use App\Models\StudentTag;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;

/**
 * Everything the student's follow-up shows, from one place: what needs the
 * personal (attention), what the student is doing (current), whether they keep
 * the pace (rhythm), what happened lately (recent) and what to keep in mind
 * (memory). The rules come from the scopes and actions the dashboard already
 * uses, so the profile and the dashboard never disagree.
 *
 * One instance per student and viewer; each part is read once and kept.
 */
final class StudentContext
{
    /** Students signed up within this many days get the first steps; older ones without a phase need one. */
    public const NEW_STUDENT_DAYS = 30;

    public const RECENT_LIMIT = 5;

    /** Entries read from each source before picking the recent ones. */
    private const RECENT_SCAN = 10;

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(private readonly Student $student, private readonly User $viewer)
    {
        //
    }

    public static function for(Student $student, User $viewer): self
    {
        return new self($student, $viewer);
    }

    public function canEdit(): bool
    {
        return $this->remember('can-edit', fn () => Gate::forUser($this->viewer)->allows('update', $this->student));
    }

    public function isNew(): bool
    {
        return $this->student->created_at !== null && $this->student->created_at->gte(now()->subDays(self::NEW_STUDENT_DAYS));
    }

    /**
     * "Needs you": the actions first, then what deserves attention, each in a fixed order.
     *
     * @return Collection<int, AttentionItem>
     */
    public function attention(): Collection
    {
        return $this->remember('attention', function () {
            /** @var Collection<int, AttentionItem> $items */
            $items = collect();

            // The same visibility the marking uses (MarksAppointments), so every listed session can be marked.
            $unmarked = Appointment::visibleTo($this->viewer)
                ->where('student_id', $this->student->id)
                ->awaitingAttendance()
                ->orderBy('starts_at')
                ->get();

            if ($unmarked->isNotEmpty()) {
                $items->push(new AttentionItem(AttentionItem::ATTENDANCE, AttentionLevel::Action, 'attendance', appointments: $unmarked));
            }

            // An inactive student is off the plan (the dashboard leaves them out too): only the attendance to record matters.
            if ($this->student->status !== StudentStatus::Active) {
                return $items;
            }

            $renewal = $this->student->programs()->needsRenewal()->withCount('workouts')->first();
            $renewalStatus = $renewal?->status();

            [$running, $upcoming] = Workout::query()
                ->awaitingExercises()
                ->whereHas('program', fn (Builder $program) => $program->where('student_id', $this->student->id))
                ->with('program')
                ->get()
                ->sortBy(fn (Workout $workout) => [$workout->program->starts_on->toDateString(), $workout->position])
                ->partition(fn (Workout $workout) => $workout->program->starts_on->lte(today()));

            if ($renewal && $renewalStatus === ProgramStatus::Expired) {
                $items->push(new AttentionItem(AttentionItem::PHASE_EXPIRED, AttentionLevel::Action, 'phase-'.$renewal->ulid, program: $renewal));
            }

            foreach ($running as $workout) {
                $items->push(new AttentionItem(AttentionItem::WORKOUT_EMPTY, AttentionLevel::Action, 'workout-'.$workout->id, program: $workout->program, workout: $workout));
            }

            if (! $this->isNew() && Student::query()->whereKey($this->student->id)->withoutPhase()->exists()) {
                $items->push(new AttentionItem(AttentionItem::WITHOUT_PHASE, AttentionLevel::Action, 'without-phase', since: $this->student->created_at));
            }

            if ($renewal && $renewalStatus === ProgramStatus::Expiring) {
                $items->push(new AttentionItem(AttentionItem::PHASE_EXPIRING, AttentionLevel::Attention, 'phase-'.$renewal->ulid, program: $renewal));
            }

            if (Student::query()->whereKey($this->student->id)->absent()->exists()) {
                $items->push(new AttentionItem(AttentionItem::ABSENT, AttentionLevel::Attention, 'absent', since: $this->lastWorkoutOn()));
            }

            foreach ($upcoming as $workout) {
                $items->push(new AttentionItem(AttentionItem::WORKOUT_EMPTY_UPCOMING, AttentionLevel::Attention, 'workout-'.$workout->id, program: $workout->program, workout: $workout));
            }

            if ($this->isNew() && $this->canEdit()) {
                $steps = [
                    'phase' => $this->student->programs()->exists(),
                    'session' => $this->student->appointments()->where('status', '!=', AppointmentStatus::Canceled)->exists(),
                    'health' => $this->student->consent_at !== null,
                ];

                if (in_array(false, $steps, true)) {
                    $items->push(new AttentionItem(AttentionItem::FIRST_STEPS, AttentionLevel::Attention, 'first-steps', steps: $steps));
                }
            }

            return $items;
        });
    }

    /**
     * What the tab counts: the actions only, each session without attendance on its own.
     */
    public function actionCount(): int
    {
        return (int) $this->attention()
            ->filter(fn (AttentionItem $item) => $item->level === AttentionLevel::Action)
            ->sum(fn (AttentionItem $item) => $item->size());
    }

    /**
     * The phase the student trains with, the workout suggested next (SuggestWorkout),
     * when that workout was last done, today's session still to log, the next
     * sessions and the workouts logged this week.
     *
     * @return array{program: ?Program, workout: ?Workout, lastRun: ?WorkoutSession, today: ?Appointment, next: Collection<int, Appointment>, doneThisWeek: list<int>}
     */
    public function current(): array
    {
        return $this->remember('current', function () {
            $program = $this->student->currentProgram()?->load(['workouts' => fn ($query) => $query->withCount('items')]);
            $suggested = $program ? app(SuggestWorkout::class)->handle($program, now()) : null;
            // The same workout, with its exercise count.
            $workout = $program && $suggested ? $program->workouts->firstWhere('id', $suggested->id) : null;

            $today = $this->student->appointments()
                ->where('status', AppointmentStatus::Scheduled)
                ->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()])
                ->whereDoesntHave('session')
                ->first();

            $next = $this->student->appointments()
                ->where('status', AppointmentStatus::Scheduled)
                ->where('starts_at', '>', now())
                ->when($today, fn (Builder $query) => $query->whereKeyNot($today->id))
                ->limit(2)
                ->get();

            /** @var list<int> $doneThisWeek */
            $doneThisWeek = $program ? $this->student->sessions()->reorder()
                ->whereBetween('performed_on', [now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(), now()->endOfWeek(CarbonInterface::SUNDAY)->toDateString()])
                ->where('status', '!=', SessionStatus::Skipped)
                ->whereNotNull('workout_id')
                ->pluck('workout_id')
                ->unique()
                ->values()
                ->all() : [];

            return [
                'program' => $program,
                'workout' => $workout,
                'lastRun' => $workout ? $this->student->sessions()->where('workout_id', $workout->id)->first() : null,
                'today' => $today,
                'next' => $next,
                'doneThisWeek' => $doneThisWeek,
            ];
        });
    }

    /**
     * Whether the student keeps the pace: workouts and attendance of the last 30
     * days (SummarizeFrequency), the last workout and the average effort logged
     * in those 30 days, the only figure computed here.
     *
     * @return array{workouts: int, attended: int, missed: int, lastOn: ?CarbonInterface, effort: ?float}
     */
    public function rhythm(): array
    {
        return $this->remember('rhythm', function () {
            $frequency = app(SummarizeFrequency::class)->handle($this->student, 1);

            $effort = $this->student->sessions()
                ->reorder()
                ->where('performed_on', '>=', now()->subDays(29)->toDateString())
                ->whereNotNull('difficulty')
                ->avg('difficulty');

            return [
                'workouts' => $frequency['last30'],
                'attended' => $frequency['attended'],
                'missed' => $frequency['missed'],
                'lastOn' => $this->lastWorkoutOn(),
                'effort' => $effort === null ? null : round((float) $effort, 1),
            ];
        });
    }

    /**
     * The latest events worth remembering, newest first: highlight and normal ones,
     * discreet ones only to fill the list. A session with a logged workout is one
     * event (the workout), session_logged never shows and restriction notes stay out.
     *
     * @return Collection<int, RecentItem>
     */
    public function recent(int $limit = self::RECENT_LIMIT): Collection
    {
        return $this->remember('recent-'.$limit, function () use ($limit) {
            $events = $this->sessionEvents()
                ->concat($this->appointmentEvents())
                ->concat($this->noteEvents())
                ->concat($this->activityEvents())
                ->concat($this->phaseEvents())
                ->sortByDesc(fn (RecentItem $item) => $item->at->getTimestamp())
                ->values();

            $relevant = $events->reject(fn (RecentItem $item) => $item->weight === RecentWeight::Discreet)->take($limit);
            $filling = $events->filter(fn (RecentItem $item) => $item->weight === RecentWeight::Discreet)->take($limit - $relevant->count());

            return $relevant->concat($filling)->sortByDesc(fn (RecentItem $item) => $item->at->getTimestamp())->values();
        });
    }

    /**
     * What to keep in mind: goal, profile and tags, restrictions, the latest notes and the consent.
     *
     * @return array{goal: ?string, goals: Collection<int, StudentGoal>, template: ?ProfileTemplate, tags: Collection<int, StudentTag>, restrictions: Collection<int, StudentRestriction>, notes: Collection<int, StudentNote>, consent: bool}
     */
    public function memory(int $notes = 3): array
    {
        return $this->remember('memory-'.$notes, function () use ($notes) {
            $this->student->loadMissing(['profileTemplate:id,name', 'tags', 'restrictions']);

            return [
                'goal' => $this->student->goal,
                'goals' => $this->student->goals,
                'template' => $this->student->profileTemplate,
                'tags' => $this->student->tags,
                'restrictions' => $this->student->restrictions,
                'notes' => $this->student->notes()->with('author:id,name')->limit($notes)->get(),
                'consent' => $this->student->consent_at !== null,
            ];
        });
    }

    /**
     * The day of the latest logged workout, whatever its status: the same sessions the absence rule looks at.
     */
    private function lastWorkoutOn(): ?CarbonInterface
    {
        return $this->remember('last-workout', function () {
            $last = $this->student->sessions()->reorder()->max('performed_on');

            return $last === null ? null : Date::parse($last)->startOfDay();
        });
    }

    /**
     * Authors show when the team has more than one member.
     */
    private function showsAuthors(): bool
    {
        return $this->remember('shows-authors', fn () => ($this->student->team?->members()->count() ?? 0) > 1);
    }

    /**
     * @return Collection<int, RecentItem>
     */
    private function sessionEvents(): Collection
    {
        return $this->student->sessions()
            ->with(['appointment:id,starts_at', 'logger:id,name'])
            ->withCount(['items', 'items as done_count' => fn ($query) => $query->where('done', true)])
            ->limit(self::RECENT_SCAN)
            ->get()
            ->map(function (WorkoutSession $session) {
                /** @var int $itemsCount */
                $itemsCount = $session->getAttribute('items_count');
                /** @var int $doneCount */
                $doneCount = $session->getAttribute('done_count');

                return new RecentItem(
                    kind: RecentItem::SESSION,
                    weight: filled($session->feedback) || ($session->difficulty->value ?? 0) >= 4 ? RecentWeight::Highlight : RecentWeight::Normal,
                    at: $this->sessionMoment($session),
                    key: 'session-'.$session->ulid,
                    title: $session->status === SessionStatus::Done ? $session->workout_label : $session->workout_label.' · '.$session->status->label(),
                    context: collect([
                        $session->difficulty ? __('effort :value/5', ['value' => $session->difficulty->value]) : null,
                        $itemsCount ? __(':done of :total exercises', ['done' => $doneCount, 'total' => $itemsCount]) : null,
                        $session->appointment ? __('session at :time', ['time' => $session->appointment->starts_at->format('H:i')]) : null,
                    ])->filter()->implode(' · ') ?: null,
                    quote: $session->feedback,
                    author: $this->showsAuthors() ? $session->logger?->name : null,
                    session: $session,
                );
            });
    }

    /**
     * When a workout happened: its session's time, the moment it was logged on the day, or midday.
     */
    private function sessionMoment(WorkoutSession $session): CarbonInterface
    {
        if ($session->appointment) {
            return $session->appointment->starts_at;
        }

        return $session->created_at !== null && $session->performed_on->isSameDay($session->created_at)
            ? $session->created_at
            : $session->performed_on->copy()->setTime(12, 0);
    }

    /**
     * Past sessions with an attendance and no logged workout (those show as the workout).
     *
     * @return Collection<int, RecentItem>
     */
    private function appointmentEvents(): Collection
    {
        return $this->student->appointments()
            ->reorder()
            ->where('starts_at', '<', now())
            ->whereIn('status', [AppointmentStatus::Done, AppointmentStatus::Missed, AppointmentStatus::Canceled])
            ->whereDoesntHave('session')
            ->orderByDesc('starts_at')
            ->limit(self::RECENT_SCAN)
            ->get()
            ->map(function (Appointment $appointment) {
                // The policy reads the student; it is this one.
                $appointment->setRelation('student', $this->student);

                return new RecentItem(
                    kind: RecentItem::APPOINTMENT,
                    weight: match ($appointment->status) {
                        AppointmentStatus::Missed => RecentWeight::Highlight,
                        AppointmentStatus::Done => RecentWeight::Normal,
                        default => RecentWeight::Discreet,
                    },
                    at: $appointment->starts_at,
                    key: 'appointment-'.$appointment->ulid,
                    title: $appointment->status === AppointmentStatus::Done ? __('Present') : $appointment->status->label(),
                    context: $appointment->starts_at->format('H:i').'–'.$appointment->ends_at->format('H:i'),
                    quote: Gate::forUser($this->viewer)->allows('view', $appointment) ? $appointment->notes : null,
                    appointment: $appointment,
                );
            });
    }

    /**
     * @return Collection<int, RecentItem>
     */
    private function noteEvents(): Collection
    {
        return $this->student->notes()
            ->with('author:id,name')
            ->limit(self::RECENT_SCAN)
            ->get()
            ->map(fn (StudentNote $note) => new RecentItem(
                kind: RecentItem::NOTE,
                weight: RecentWeight::Highlight,
                at: $note->created_at ?? now(),
                key: 'note-'.$note->id,
                title: '',
                quote: $note->body,
                author: $note->author?->name,
            ));
    }

    /**
     * Events of the activity log, written as in the history. Restriction changes of
     * the same day by the same person become one line.
     *
     * @return Collection<int, RecentItem>
     */
    private function activityEvents(): Collection
    {
        /** @var list<array{activity: Activity, text: string, count: int, added: bool}> $entries */
        $entries = [];

        $activities = Activity::query()
            ->forSubject($this->student)
            ->where('event', '!=', 'session_logged')
            ->with('causer')
            ->latest('id')
            ->limit(self::RECENT_SCAN * 2)
            ->get();

        foreach ($activities as $activity) {
            $text = app(DescribeActivity::class)->handle($activity);

            if ($text === '') {
                continue;
            }

            $restriction = str_starts_with((string) $activity->event, 'restriction_');
            $last = array_key_last($entries);

            if ($restriction && $last !== null
                && str_starts_with((string) $entries[$last]['activity']->event, 'restriction_')
                && $entries[$last]['activity']->causer_id === $activity->causer_id
                && $entries[$last]['activity']->created_at?->isSameDay($activity->created_at)) {
                $entries[$last]['count']++;
                $entries[$last]['added'] = $entries[$last]['added'] || $activity->event === 'restriction_added';

                continue;
            }

            $entries[] = ['activity' => $activity, 'text' => $text, 'count' => 1, 'added' => $activity->event === 'restriction_added'];
        }

        return collect($entries)->map(function (array $entry) {
            $activity = $entry['activity'];
            $event = (string) $activity->event;
            $health = str_starts_with($event, 'restriction_') || str_starts_with($event, 'consent_');

            return new RecentItem(
                kind: $health ? RecentItem::HEALTH : RecentItem::CHANGE,
                weight: match (true) {
                    $entry['added'] => RecentWeight::Highlight,
                    $health => RecentWeight::Normal,
                    default => RecentWeight::Discreet,
                },
                at: $activity->created_at ?? now(),
                key: 'activity-'.$activity->id,
                title: $entry['count'] > 1 ? trans_choice(':count restriction updated|:count restrictions updated', $entry['count']) : $entry['text'],
                author: $this->showsAuthors() && $activity->causer instanceof User ? $activity->causer->name : null,
            );
        });
    }

    /**
     * Phases created or renewed, from the phases themselves.
     *
     * @return Collection<int, RecentItem>
     */
    private function phaseEvents(): Collection
    {
        return $this->student->programs()
            ->reorder()
            ->latest('created_at')
            ->limit(self::RECENT_SCAN)
            ->get()
            ->map(fn (Program $program) => new RecentItem(
                kind: RecentItem::PHASE,
                weight: RecentWeight::Normal,
                at: $program->created_at ?? now(),
                key: 'phase-'.$program->ulid,
                title: $program->renewed_from_id ? __('Phase cloned: :name', ['name' => $program->name]) : __('Phase created: :name', ['name' => $program->name]),
                context: $program->starts_on->format('d/m').'–'.$program->ends_on->format('d/m/Y'),
                program: $program,
            ));
    }

    /**
     * @template TValue
     *
     * @param  callable(): TValue  $callback
     * @return TValue
     */
    private function remember(string $key, callable $callback): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $callback();
        }

        return $this->memo[$key];
    }
}
