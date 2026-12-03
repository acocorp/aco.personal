<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $team_id
 * @property string $exercise_key
 * @property string $alias
 */
#[Fillable(['exercise_key', 'alias'])]
class ExerciseAlias extends Model
{
    use BelongsToTeam;
}
