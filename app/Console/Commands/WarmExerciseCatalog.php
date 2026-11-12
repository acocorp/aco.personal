<?php

namespace App\Console\Commands;

use App\Services\AcoApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:warm')]
#[Description('Refresh the cached exercise catalog from aco_api')]
class WarmExerciseCatalog extends Command
{
    public function handle(AcoApi $api): int
    {
        $api->flush();

        $muscles = $api->muscles()->count();
        $exercises = $api->exercises()->count();

        if ($exercises === 0) {
            $this->error('Could not load the catalog from aco_api.');

            return self::FAILURE;
        }

        $this->info("Cached {$exercises} exercises and {$muscles} muscles.");

        return self::SUCCESS;
    }
}
