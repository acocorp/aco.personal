<?php

namespace App\Actions\Clients;

use App\Models\Client;
use Illuminate\Support\Facades\Auth;

class SignIn
{
    public const PROFILES = 'client_profiles';

    /**
     * @param  list<int>  $profiles
     */
    public function handle(Client $client, array $profiles = []): void
    {
        Auth::guard('client')->login($client, remember: true);
        session()->regenerate();
        session()->put(self::PROFILES, array_values(array_unique([$client->id, ...$profiles])));

        $client->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
