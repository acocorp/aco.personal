<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Enums\DurationUnit;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Scopes\TeamScope;
use Carbon\CarbonInterface;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something the team has to do: a title and a description, who does it and until
 * when, how urgent it is, and what it is about (a student, and maybe one of their
 * phases or workouts). A recurring task, once done, comes back as a new one.
 *
 * Every member of the team sees and handles every task (TaskPolicy). The
 * description may hold health details, so it is encrypted and kept out of the
 * activity log, which records the rest of its history.
 *
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property string $title
 * @property string $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property int $position
 * @property int|null $assignee_id
 * @property Carbon|null $due_on
 * @property DurationUnit|null $recurrence_unit
 * @property int|null $recurrence_every
 * @property int|null $student_id
 * @property int|null $program_id
 * @property int|null $workout_id
 * @property int|null $recurred_from_id
 * @property int|null $task_rule_id
 * @property bool $resolved_automatically
 * @property int|null $created_by
 * @property Carbon|null $completed_at
 * @property int|null $completed_by
 * @property Carbon $created_at
 */
#[Fillable([
    'title', 'description', 'status', 'priority', 'position', 'assignee_id', 'due_on',
    'recurrence_unit', 'recurrence_every', 'student_id', 'program_id', 'workout_id',
    'recurred_from_id', 'task_rule_id', 'created_by', 'completed_at', 'completed_by', 'resolved_automatically',
])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToTeam, HasFactory, HasUlids, LogsActivity;

    protected static function booted(): void
    {
        // Files live on disk, outside the database cascade: they go with the task.
        static::deleting(function (Task $task) {
            $task->attachments()->get()->each->delete();
        });
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * The description stays out: it may hold health details.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'status', 'priority', 'assignee_id', 'due_on'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Marks the history of tasks the system opened or closed, so it reads as such.
     */
    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        if ($eventName === 'created' && $this->task_rule_id !== null) {
            $activity->properties = $activity->properties->put('rule', $this->rule()->withoutGlobalScope(TeamScope::class)->value('title'));
        }

        if ($eventName === 'updated' && $this->resolved_automatically && $this->wasChanged('resolved_automatically')) {
            $activity->properties = $activity->properties->put('resolved', true);
        }
    }

    /**
     * The automation that opened it, while it exists.
     *
     * @return BelongsTo<TaskRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(TaskRule::class, 'task_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<Workout, $this>
     */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    /**
     * The next one of a recurring task, once this one is done.
     *
     * @return HasOne<Task, $this>
     */
    public function next(): HasOne
    {
        return $this->hasOne(self::class, 'recurred_from_id');
    }

    /**
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->oldest()->oldest('id');
    }

    /**
     * @return HasMany<TaskAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->oldest('id');
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), '!=', TaskStatus::Done->value);
    }

    /**
     * Open tasks past their due date.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeOverdue(Builder $query, ?CarbonInterface $today = null): void
    {
        $query->open()->where($this->qualifyColumn('due_on'), '<', ($today ?? now())->toDateString());
    }

    /**
     * Tasks about a student: linked to them, or to one of their phases or workouts.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeAbout(Builder $query, Student $student): void
    {
        $query->where($this->qualifyColumn('student_id'), $student->id);
    }

    public function isDone(): bool
    {
        return $this->status === TaskStatus::Done;
    }

    public function isOverdue(?CarbonInterface $today = null): bool
    {
        return ! $this->isDone() && $this->due_on !== null && $this->due_on->lt(($today ?? now())->copy()->startOfDay());
    }

    public function recurs(): bool
    {
        return $this->recurrence_unit !== null && $this->recurrence_every !== null && $this->recurrence_every > 0;
    }

    /**
     * "Every 2 weeks", "Every month"; null when it does not recur.
     */
    public function recurrenceLabel(): ?string
    {
        if (! $this->recurs()) {
            return null;
        }

        return match ($this->recurrence_unit) {
            DurationUnit::Days => trans_choice('Every day|Every :count days', (int) $this->recurrence_every),
            DurationUnit::Weeks => trans_choice('Every week|Every :count weeks', (int) $this->recurrence_every),
            DurationUnit::Months => trans_choice('Every month|Every :count months', (int) $this->recurrence_every),
            default => null,
        };
    }

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_on' => 'date',
            'recurrence_unit' => DurationUnit::class,
            'recurrence_every' => 'integer',
            'completed_at' => 'datetime',
            'resolved_automatically' => 'boolean',
        ];
    }
}
