<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Hard boundary between teams (organizations).
 *
 * Fails closed: an HTTP request without an authenticated user sees nothing.
 * Console commands and queued jobs are not scoped and must filter by team explicitly.
 * Tests behave like HTTP so the fail-closed path stays covered.
 *
 * @implements Scope<Model>
 */
class TeamScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if ($user !== null) {
            $builder->where($model->qualifyColumn('team_id'), $user->current_team_id);

            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
