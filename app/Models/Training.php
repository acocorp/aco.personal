<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $client_id
 * @property int $workout_id
 * @property array<int|string, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}> $log
 * @property int|null $current
 * @property Carbon $started_at
 * @property-read Client $client
 * @property-read Workout $workout
 */
#[Fillable(['workout_id', 'log', 'current', 'started_at'])]
class Training extends Model
{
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

    protected function casts(): array
    {
        return [
            'log' => 'array',
            'current' => 'integer',
            'started_at' => 'datetime',
        ];
    }
}
