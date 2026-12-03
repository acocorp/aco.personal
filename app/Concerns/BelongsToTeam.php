<?php

namespace App\Concerns;

use App\Models\Scopes\TeamScope;
use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * @mixin Model
 */
trait BelongsToTeam
{
    public static function bootBelongsToTeam(): void
    {
        static::addGlobalScope(new TeamScope);

        static::creating(function (Model $model) {
            if ($model->getAttribute('team_id') !== null) {
                return;
            }

            $teamId = Auth::guard('web')->user()?->current_team_id;

            if ($teamId === null) {
                throw new LogicException(sprintf('Cannot create %s without a team.', $model::class));
            }

            $model->setAttribute('team_id', $teamId);
        });
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
