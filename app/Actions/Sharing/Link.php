<?php

namespace App\Actions\Sharing;

use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Workout;
use InvalidArgumentException;

class Link
{
    public function handle(ProgramTemplate|Workout $resource, User $by): ShareLink
    {
        $teamId = $resource instanceof Workout ? $resource->template?->team_id : $resource->team_id;

        if ($teamId === null) {
            throw new InvalidArgumentException('Only program templates and their workouts can be shared.');
        }

        $active = $resource->shareLinks()->active()->latest('id')->first();

        if ($active !== null) {
            return $active;
        }

        $token = ShareLink::newToken();

        return $resource->shareLinks()->create([
            'team_id' => $teamId,
            'token_hash' => ShareLink::hashToken($token),
            'token' => $token,
            'created_by' => $by->id,
            'expires_at' => now()->addHours(ShareLink::LIFETIME_HOURS),
        ]);
    }
}
