<?php

namespace App\Models;

use App\Enums\DurationUnit;
use App\Enums\ProgramStatus;
use App\Enums\StudentStatus;
use App\Enums\Weekday;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int|null $renewed_from_id
 * @property int|null $user_id
 * @property int|null $program_template_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $duration_days
 */
#[Fillable(['name', 'starts_on', 'ends_on', 'duration_days', 'renewed_from_id', 'user_id', 'program_template_id'])]
class Program extends Model
{
    use HasUlids;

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

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<ProgramTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ProgramTemplate::class, 'program_template_id');
    }

    public function source(): ?string
    {
        return match (true) {
            $this->renewed_from_id !== null => (string) __('Cloned'),
            $this->program_template_id === null => null,
            $this->template !== null => (string) __('From the schedule :name', ['name' => $this->template->name]),
            default => (string) __('From a schedule'),
        };
    }

    /**
     * @param  Builder<Program>  $query
     */
    public function scopeNeedsRenewal(Builder $query, ?CarbonInterface $today = null): void
    {
        $today = ($today ?? now())->copy()->startOfDay();

        $query->where($this->qualifyColumn('ends_on'), '<=', $today->copy()->addDays(self::EXPIRING_DAYS)->toDateString())
            ->whereHas('student', fn (Builder $student) => $student->where('status', StudentStatus::Active))
            ->whereNotExists(fn ($newer) => $newer->selectRaw('1')
                ->from('programs as newer')
                ->whereColumn('newer.student_id', 'programs.student_id')
                ->whereColumn('newer.starts_on', '>', 'programs.starts_on'));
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

    public function daysLeft(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return max(0, (int) $today->diffInDays($this->ends_on, false));
    }

    public function lengthLabel(): string
    {
        [$unit, $amount] = DurationUnit::fit($this->starts_on, $this->ends_on);

        return $unit->count($amount);
    }

    public function lengthInDays(): int
    {
        return $this->duration_days ?? (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    public function weeks(): int
    {
        return max(1, (int) ceil($this->lengthInDays() / 7));
    }

    public function week(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return max(1, min($this->weeks(), intdiv((int) $this->starts_on->diffInDays($today, false), 7) + 1));
    }

    /**
     * @return list<int>
     */
    public function weekdays(): array
    {
        return array_values($this->workouts
            ->flatMap(fn (Workout $workout) => $workout->weekdays)
            ->map(fn (Weekday $day) => $day->value)
            ->unique()
            ->sort()
            ->all());
    }

    public function adherence(int $sessions, int $weeks = 4): ?int
    {
        $planned = count($this->weekdays()) * $weeks;

        return $planned === 0 ? null : min(100, (int) round($sessions / $planned * 100));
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
