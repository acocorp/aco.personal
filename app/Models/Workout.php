<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One workout of a program, e.g. "A - Upper body". Reached through its program.
 *
 * @property int $id
 * @property int $program_id
 * @property string $label
 * @property string|null $name
 * @property int $position
 */
#[Fillable(['label', 'name', 'position'])]
class Workout extends Model
{
    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return HasMany<WorkoutItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkoutItem::class)->orderBy('position')->orderBy('id');
    }
}
