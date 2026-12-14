<?php

namespace App\Models\Scopes;

use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * @implements Scope<Model>
 */
class TeamScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::guard('web')->user();

        if ($user !== null) {
            $builder->where($model->qualifyColumn('team_id'), $user->current_team_id);

            return;
        }

        $client = Auth::guard('client')->user();

        if ($client instanceof Client) {
            $builder->where($model->qualifyColumn('team_id'), $client->team_id);

            return;
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
