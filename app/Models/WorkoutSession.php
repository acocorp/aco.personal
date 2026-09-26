<?php

namespace App\Models;

use App\Enums\SessionDifficulty;
use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a student actually did on a day, against a planned workout.
 * Visible only through a student the current user can see.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int|null $workout_id
 * @property int|null $appointment_id
 * @property int|null $logged_by
 * @property string $workout_label
 * @property Carbon $performed_on
 * @property SessionStatus $status
 * @property SessionDifficulty|null $difficulty
 * @property string|null $feedback
 */
#[Fillable(['workout_id', 'appointment_id', 'logged_by', 'workout_label', 'performed_on', 'status', 'difficulty', 'feedback'])]
class WorkoutSession extends Model
{
    use HasUlids;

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

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Workout, $this>
     */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    /**
     * @return HasMany<SessionItemLog, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SessionItemLog::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return [
            'performed_on' => 'date',
            'status' => SessionStatus::class,
            'difficulty' => SessionDifficulty::class,
            'feedback' => 'encrypted',
        ];
    }
}
