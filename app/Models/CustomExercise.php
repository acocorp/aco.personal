<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Data\CatalogExercise;
use Database\Factories\CustomExerciseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An exercise a team created because the catalog lacks it.
 * Muscles hold the same shape as the catalog: slug, name and group.
 *
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property list<array{slug: string, name: string, group: string}> $primary_muscles
 * @property list<array{slug: string, name: string, group: string}> $aux_muscles
 * @property string|null $equipment
 */
#[Fillable(['name', 'primary_muscles', 'aux_muscles', 'equipment'])]
class CustomExercise extends Model
{
    /** @use HasFactory<CustomExerciseFactory> */
    use BelongsToTeam, HasFactory;

    public function toCatalogExercise(): CatalogExercise
    {
        return new CatalogExercise(
            source: CatalogExercise::SOURCE_CUSTOM,
            ref: (string) $this->id,
            name: $this->name,
            nameEn: null,
            primaryMuscles: $this->primary_muscles,
            auxMuscles: $this->aux_muscles,
            equipment: $this->equipment ? [$this->equipment] : [],
        );
    }

    protected function casts(): array
    {
        return [
            'primary_muscles' => 'array',
            'aux_muscles' => 'array',
        ];
    }
}
