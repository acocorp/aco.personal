<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * An exercise a personal keeps at hand in the library. Each personal has their
 * own, within the team (custom exercise keys only mean something in one team).
 *
 * @property int $id
 * @property int $team_id
 * @property int $user_id
 * @property string $exercise_key
 */
#[Fillable(['user_id', 'exercise_key'])]
class ExerciseFavorite extends Model
{
    use BelongsToTeam;

    /**
     * The signed-in personal's favorites, as a set of exercise keys.
     *
     * @return array<string, true>
     */
    public static function keysForCurrentUser(): array
    {
        return array_fill_keys(self::query()->where('user_id', Auth::id())->pluck('exercise_key')->all(), true);
    }

    /**
     * Favorite the exercise, or take it out when it already is one. Returns whether it is now a favorite.
     */
    public static function toggleForCurrentUser(string $key): bool
    {
        $existing = self::query()->where('user_id', Auth::id())->where('exercise_key', $key);

        if ($existing->exists()) {
            $existing->delete();

            return false;
        }

        self::create(['user_id' => Auth::id(), 'exercise_key' => $key]);

        return true;
    }
}
