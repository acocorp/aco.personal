<?php

namespace App\Models;

use App\Enums\ProgramStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A training program: a set of workouts (A, B, C...) valid between two dates.
 *
 * Programs have no team_id; they are visible only through a student the current
 * user can see, so the student's team scope covers them too.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int|null $renewed_from_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $duration_days
 */
#[Fillable(['name', 'starts_on', 'ends_on', 'duration_days', 'renewed_from_id'])]
class Program extends Model
{
    use HasUlids;

    /** A program shows as "expiring" this many days before it ends. */
    public const EXPIRING_DAYS = 7;

    protected static function booted(): void
    {
        static::addGlobalScope('student', fn (Builder $query) => $query->whereHas('student'));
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return HasMany<Workout, $this>
     */
    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class)->orderBy('position')->orderBy('label');
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function status(?CarbonInterface $today = null): ProgramStatus
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return match (true) {
            $this->starts_on->gt($today) => ProgramStatus::Scheduled,
            $this->ends_on->lt($today) => ProgramStatus::Expired,
            $this->ends_on->lte($today->copy()->addDays(self::EXPIRING_DAYS)) => ProgramStatus::Expiring,
            default => ProgramStatus::Active,
        };
    }

    /**
     * Whole days left until the end date, zero once it has passed.
     */
    public function daysLeft(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return max(0, (int) $today->diffInDays($this->ends_on, false));
    }

    /**
     * Length in days, from the stored duration or the date span.
     */
    public function lengthInDays(): int
    {
        return $this->duration_days ?? (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'duration_days' => 'integer',
        ];
    }
}
