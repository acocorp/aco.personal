<?php

namespace App\Actions\Sessions;

use App\Models\Client;
use App\Models\SessionItemLog;
use Illuminate\Support\Collection;

class FindLastPerformances
{
    /**
     * @param  list<string>  $exerciseKeys
     * @return Collection<string, SessionItemLog>
     */
    public function handle(Client $client, array $exerciseKeys): Collection
    {
        if ($exerciseKeys === []) {
            return collect();
        }

        return SessionItemLog::query()
            ->select('session_item_logs.*')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_item_logs.workout_session_id')
            ->where('workout_sessions.client_id', $client->id)
            ->whereIn('session_item_logs.exercise_key', $exerciseKeys)
            ->where('session_item_logs.done', true)
            ->orderByDesc('workout_sessions.performed_on')
            ->orderByDesc('workout_sessions.id')
            ->with('session:id,performed_on')
            ->get()
            ->unique('exercise_key')
            ->keyBy('exercise_key');
    }
}
