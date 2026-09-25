<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One exercise as performed in a session. The name is a snapshot, and the
 * numeric load feeds the load progression chart.
 *
 * @property int $id
 * @property int $workout_session_id
 * @property int|null $workout_item_id
 * @property string $exercise_key
 * @property string $exercise_name
 * @property bool $done
 * @property int|null $sets_done
 * @property string|null $reps_done
 * @property string|null $load_kg
 * @property int $position
 */
#[Fillable(['workout_item_id', 'exercise_key', 'exercise_name', 'done', 'sets_done', 'reps_done', 'load_kg', 'position'])]
class SessionItemLog extends Model
{
    /**
     * @return BelongsTo<WorkoutSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    protected function casts(): array
    {
        return [
            'done' => 'boolean',
            'sets_done' => 'integer',
            'load_kg' => 'decimal:2',
        ];
    }
}
