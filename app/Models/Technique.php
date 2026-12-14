<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property int $position
 */
#[Fillable(['slug', 'name', 'description', 'position'])]
class Technique extends Model
{
    /**
     * @return Collection<int, self>
     */
    public static function ordered(): Collection
    {
        return once(fn () => self::query()->orderBy('position')->get());
    }
}
