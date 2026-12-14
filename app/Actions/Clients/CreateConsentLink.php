<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\ShareLink;
use App\Models\User;
use InvalidArgumentException;

class CreateConsentLink
{
    public function handle(Client $client, User $by): ShareLink
    {
        if ($client->consent_at !== null) {
            throw new InvalidArgumentException('The client already gave the consent.');
        }

        $active = $client->consentLinks()->active()->latest('id')->first();

        if ($active !== null) {
            return $active;
        }

        $token = ShareLink::newToken();

        return $client->consentLinks()->create([
            'team_id' => $client->team_id,
            'token_hash' => ShareLink::hashToken($token),
            'token' => $token,
            'created_by' => $by->id,
            'expires_at' => now()->addDays(ShareLink::CONSENT_LIFETIME_DAYS),
        ]);
    }
}
