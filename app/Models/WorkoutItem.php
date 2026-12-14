<?php

namespace App\Models;

use App\Data\CatalogExercise;
use App\Enums\Measure;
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
 * @property Measure $measure
 * @property int|null $seconds
 * @property int|null $technique_id
 * @property-read Technique|null $technique
 */
#[Fillable(['exercise_key', 'snapshot', 'sets', 'reps', 'load', 'rest_seconds', 'notes', 'position', 'linked', 'measure', 'seconds', 'technique_id'])]
class WorkoutItem extends Model
{
    protected $attributes = [
        'measure' => 'reps',
        'linked' => false,
    ];

    /**
     * @return BelongsTo<Workout, $this>
     */
    public function workout(): BelongsTo
    {
        return $this->belongsTo(Workout::class);
    }

    /**
     * @return BelongsTo<Technique, $this>
     */
    public function technique(): BelongsTo
    {
        return $this->belongsTo(Technique::class);
    }

    public function exercise(): CatalogExercise
    {
        return CatalogExercise::fromSnapshot($this->snapshot);
    }

    public function prescription(bool $rest = true): string
    {
        $volume = match (true) {
            $this->measure === Measure::Time && $this->seconds !== null => $this->sets.' × '.Measure::duration($this->seconds),
            filled($this->reps) => $this->sets.' × '.$this->reps,
            default => trans_choice(':count set|:count sets', $this->sets),
        };

        return collect([
            $volume,
            $this->load,
            $rest && $this->rest_seconds && ! $this->linked ? __(':seconds s rest', ['seconds' => $this->rest_seconds]) : null,
        ])->filter()->implode(' · ');
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'sets' => 'integer',
            'rest_seconds' => 'integer',
            'linked' => 'boolean',
            'measure' => Measure::class,
            'seconds' => 'integer',
        ];
    }
}
