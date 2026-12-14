<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\User;

class RecordHealthConsent
{
    public const TERMS_VERSION = 2;

    public function handle(?User $actor, Client $client, bool $throughLink = false): void
    {
        $client->update(['consent_at' => now()]);

        activity()
            ->performedOn($client)
            ->causedBy($actor)
            ->event('consent_recorded')
            ->withProperties([
                'by_guardian' => $client->isMinor(),
                'at_signup' => $actor === null && ! $throughLink,
                'at_creation' => $actor !== null,
                'through_link' => $throughLink,
                'terms_version' => self::TERMS_VERSION,
            ])
            ->log('consent_recorded');
    }
}
