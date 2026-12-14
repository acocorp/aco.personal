<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\User;

class RevokeHealthConsent
{
    public function handle(User $actor, Client $client): void
    {
        $client->update(['consent_at' => null]);

        activity()
            ->performedOn($client)
            ->causedBy($actor)
            ->event('consent_revoked')
            ->log('consent_revoked');
    }
}
