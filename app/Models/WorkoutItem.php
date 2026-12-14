<?php

namespace App\Models;

use App\Data\CatalogExercise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $workout_id
 * @property string $exercise_key
 * @property array<string, mixed> $snapshot
 * @property int $sets
 * @property string|null $reps
 * @property string|null $load
 * @property int|null $rest_seconds
 * @property string|null $notes
 * @property int $position
 * @property bool $linked
 */
#[Fillable(['exercise_key', 'snapshot', 'sets', 'reps', 'load', 'rest_seconds', 'notes', 'position', 'linked'])]
class WorkoutItem extends Model
{
    /**
     * @return BelongsTo<Workout, $this>
     */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    public function exercise(): CatalogExercise
    {
        return CatalogExercise::fromSnapshot($this->snapshot);
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'sets' => 'integer',
            'rest_seconds' => 'integer',
            'linked' => 'boolean',
        ];
    }
}
