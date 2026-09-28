<?php

namespace App\Models;

use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One workout of a phase (program), named freely by the personal, e.g. "Upper body",
 * and optionally planned for a weekday. The letter label (A, B...) is internal:
 * it keeps workouts unique within the phase and orders the rotation.
 *
 * A workout belongs to exactly one of a student's phase or a program template
 * (a database check keeps it so). Every query about a student's workouts goes
 * through the program, so template workouts never show there.
 *
 * @property int $id
 * @property int|null $program_id
 * @property int|null $program_template_id
 * @property string $label
 * @property string|null $name
 * @property Weekday|null $weekday
 * @property int $position
 */
#[Fillable(['label', 'name', 'weekday', 'position'])]
class Workout extends Model
{
    protected static function booted(): void
    {
        static::deleting(function (Workout $workout) {
            if ($workout->program_template_id !== null) {
                ShareLink::query()->forResources([$workout])->delete();
            }
        });
    }

    /**
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * @return BelongsTo<ProgramTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ProgramTemplate::class, 'program_template_id');
    }

    /**
     * The phase or the template this workout belongs to; policies of both answer
     * the same abilities, so callers authorize against it.
     */
    public function owner(): Program|ProgramTemplate|null
    {
        return $this->program_id !== null ? $this->program : $this->template;
    }

    /**
     * @return MorphMany<ShareLink, $this>
     */
    public function shareLinks(): MorphMany
    {
        return $this->morphMany(ShareLink::class, 'shareable');
    }

    /**
     * @return HasMany<WorkoutItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkoutItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Workouts still without exercises in a phase that has not ended yet.
     *
     * @param  Builder<Workout>  $query
     */
    public function scopeAwaitingExercises(Builder $query): void
    {
        $query->doesntHave('items')
            ->whereHas('program', fn (Builder $program) => $program->where('ends_on', '>=', now()->toDateString()));
    }

    /**
     * The name the personal gave it; workouts from before free names fall back to their letter.
     */
    public function title(): string
    {
        return $this->name ?: __('Workout :label', ['label' => $this->label]);
    }

    protected function casts(): array
    {
        return [
            'weekday' => Weekday::class,
        ];
    }
}
