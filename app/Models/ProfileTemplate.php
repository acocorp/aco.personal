<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Database\Factories\ProfileTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property list<string> $tags
 */
#[Fillable(['team_id', 'name', 'tags'])]
class ProfileTemplate extends Model
{
    /** @use HasFactory<ProfileTemplateFactory> */
    use BelongsToTeam, HasFactory;

    protected function casts(): array
    {
        return [
            'tags' => 'array',
        ];
    }
}
