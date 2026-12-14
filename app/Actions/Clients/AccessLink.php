<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use Illuminate\Support\Facades\Password;
use InvalidArgumentException;

class AccessLink
{
    public function handle(Client $client): string
    {
        if ($client->status !== ClientStatus::Active) {
            throw new InvalidArgumentException('Only an active client gets an access link.');
        }

        $token = Password::broker('clients')->createToken($client);

        return route('client.access', ['client' => $client->ulid, 'token' => $token]);
    }
}
