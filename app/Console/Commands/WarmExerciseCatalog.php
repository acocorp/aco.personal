<?php

namespace App\Console\Commands;

use App\Services\KronofitGymApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:warm')]
#[Description('Refresh the cached exercise catalog from kronofit_gym_api')]
class WarmExerciseCatalog extends Command
{
    public function handle(KronofitGymApi $api): int
    {
        $api->flush();

        $muscles = $api->muscles()->count();
        $exercises = $api->exercises()->count();

        if ($exercises === 0) {
            $this->error('Could not load the catalog from kronofit_gym_api.');

            return self::FAILURE;
        }

        $this->info("Cached {$exercises} exercises and {$muscles} muscles.");

        return self::SUCCESS;
    }
}
