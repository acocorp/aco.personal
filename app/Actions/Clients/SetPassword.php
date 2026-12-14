<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\Scopes\TeamScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class SetPassword
{
    public static function clientFor(string $ulid, #[\SensitiveParameter] string $token): ?Client
    {
        $client = Client::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('ulid', $ulid)
            ->where('status', ClientStatus::Active)
            ->whereHas('team')
            ->first();

        return $client !== null && Password::broker('clients')->tokenExists($client, $token) ? $client : null;
    }

    public function handle(string $ulid, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): ?Client
    {
        return DB::transaction(function () use ($ulid, $token, $password) {
            $client = self::clientFor($ulid, $token);

            if ($client === null) {
                return null;
            }

            Password::broker('clients')->deleteToken($client);

            $client->password = $password;
            $client->save();

            return $client;
        });
    }
}
