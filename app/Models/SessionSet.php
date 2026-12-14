<?php

namespace App\Models;

use App\Enums\Measure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $session_item_log_id
 * @property int $position
 * @property string|null $load_kg
 * @property int|null $reps
 * @property int|null $seconds
 */
#[Fillable(['position', 'load_kg', 'reps', 'seconds'])]
class SessionSet extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<SessionItemLog, $this>
     */
    public function log(): BelongsTo
    {
        return $this->belongsTo(SessionItemLog::class, 'session_item_log_id');
    }

    public function summary(): string
    {
        return self::describe($this->load_kg, $this->reps, $this->seconds);
    }

    public static function describe(float|string|null $kg, ?int $reps, ?int $seconds): string
    {
        return collect([
            $kg !== null ? SessionItemLog::formatKilograms($kg).' kg' : null,
            match (true) {
                $seconds !== null => Measure::duration($seconds),
                $reps !== null && $kg !== null => '× '.$reps,
                $reps !== null => trans_choice(':count rep|:count reps', $reps),
                default => null,
            },
        ])->filter()->implode(' ');
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'load_kg' => 'decimal:2',
            'reps' => 'integer',
            'seconds' => 'integer',
        ];
    }
}
