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
 * @property int $id
 * @property string $ulid
 * @property int $client_id
 * @property int|null $workout_id
 * @property int|null $appointment_id
 * @property int|null $logged_by
 * @property string $workout_label
 * @property Carbon $performed_on
 * @property SessionStatus $status
 * @property SessionDifficulty|null $difficulty
 * @property string|null $feedback
 * @property bool $by_client
 * @property int|null $duration
 */
#[Fillable(['workout_id', 'appointment_id', 'logged_by', 'workout_label', 'performed_on', 'status', 'difficulty', 'feedback', 'by_client', 'duration'])]
class WorkoutSession extends Model
{
    use HasUlids;

    protected static function booted(): void
    {
        static::addGlobalScope('client', fn (Builder $query) => $query->whereHas('client'));
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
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

    public function volume(): float
    {
        return (float) $this->items->sum(fn (SessionItemLog $item) => $item->sets->sum(fn (SessionSet $set) => (float) $set->load_kg * (int) $set->reps));
    }

    protected function casts(): array
    {
        return [
            'performed_on' => 'date',
            'status' => SessionStatus::class,
            'difficulty' => SessionDifficulty::class,
            'feedback' => 'encrypted',
            'by_client' => 'boolean',
            'duration' => 'integer',
        ];
    }
}
