<?php

namespace App\Livewire\Concerns;

use App\Actions\Training\Start;
use App\Models\Client;

trait StartsTraining
{
    public function start(int $workoutId, Start $start): void
    {
        /** @var Client $client */
        $client = auth('client')->user();
        $workout = $client->currentProgram()?->workouts()->whereKey($workoutId)->first();
        abort_if($workout === null, 404);

        if ($client->training()->value('workout_id') !== $workout->id) {
            $start->handle($client, $workout);
        }

        $this->redirectRoute('client.training', navigate: true);
    }
}
