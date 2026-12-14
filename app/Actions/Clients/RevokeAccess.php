<?php

namespace App\Actions\Clients;

use App\Models\Client;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class RevokeAccess
{
    public function handle(Client $client): void
    {
        Password::broker('clients')->deleteToken($client);

        $client->forceFill(['password' => null, 'remember_token' => Str::random(60)])->saveQuietly();
    }
}
