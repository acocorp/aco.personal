<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Enums\AppointmentStatus;
use App\Enums\TeamPermission;
use Carbon\CarbonInterface;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property int $trainer_id
 * @property int $student_id
 * @property string|null $series_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property AppointmentStatus $status
 * @property string|null $notes
 */
#[Fillable(['trainer_id', 'student_id', 'series_id', 'starts_at', 'ends_at', 'status', 'notes'])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BelongsToTeam, HasFactory, HasUlids;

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
     * @return BelongsTo<User, $this>
     */
    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    /**
     * @return HasOne<WorkoutSession, $this>
     */
    public function session(): HasOne
    {
        return $this->hasOne(WorkoutSession::class);
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $team = $user->currentTeam;

        if ($team !== null && $user->hasTeamPermission($team, TeamPermission::ManageStudents)) {
            return;
        }

        $query->where($this->qualifyColumn('trainer_id'), $user->id);
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    public function scopeAwaitingAttendance(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), AppointmentStatus::Scheduled)
            ->where($this->qualifyColumn('ends_at'), '<', now());
    }

    /**
     * @param  Builder<Appointment>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function durationInMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => AppointmentStatus::class,
            'notes' => 'encrypted',
        ];
    }
}
