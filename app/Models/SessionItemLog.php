<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use NumberFormatter;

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

    /**
     * Kilograms without trailing zeros, with the app locale's decimal mark: "22,5" in pt_BR.
     * No thousands separator, so the value reads back through ParseLoad.
     */
    public static function formatKilograms(float|string $kg): string
    {
        $mark = (new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL))->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);

        return str_replace('.', $mark, rtrim(rtrim(number_format((float) $kg, 2, '.', ''), '0'), '.'));
    }

    /**
     * What was done, e.g. "3 × 10 · 22,5 kg". Empty when the exercise was skipped.
     */
    public function summary(): string
    {
        if (! $this->done) {
            return '';
        }

        $volume = match (true) {
            $this->sets_done !== null && $this->reps_done !== null => $this->sets_done.' × '.$this->reps_done,
            $this->sets_done !== null => trans_choice(':count set|:count sets', $this->sets_done),
            default => $this->reps_done,
        };

        return collect([$volume, $this->load_kg !== null ? self::formatKilograms($this->load_kg).' kg' : null])
            ->filter()
            ->implode(' · ');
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
