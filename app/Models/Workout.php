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
     * @param  Builder<Workout>  $query
     */
    public function scopeAwaitingExercises(Builder $query): void
    {
        $query->doesntHave('items')
            ->whereHas('program', fn (Builder $program) => $program->where('ends_on', '>=', now()->toDateString()));
    }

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
