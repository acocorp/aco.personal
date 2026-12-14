<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\Scopes\TeamScope;
use App\Models\ShareLink;
use Illuminate\Support\Facades\DB;

class GiveConsentThroughLink
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    public static function clientFor(string $token): ?Client
    {
        $link = ShareLink::findActive($token);

        return $link === null ? null : self::clientOf($link);
    }

    public function handle(string $token): ?Client
    {
        return DB::transaction(function () use ($token) {
            $link = ShareLink::query()
                ->withoutGlobalScope(TeamScope::class)
                ->where('token_hash', ShareLink::hashToken($token))
                ->active()
                ->lockForUpdate()
                ->first();
            $client = $link === null ? null : self::clientOf($link);

            if ($link === null || $client === null) {
                return null;
            }

            $link->update(['expires_at' => now()]);

            if ($client->consent_at === null) {
                $this->recordHealthConsent->handle(null, $client, throughLink: true);
            }

            return $client;
        });
    }

    private static function clientOf(ShareLink $link): ?Client
    {
        if ($link->shareable_type !== (new Client)->getMorphClass()) {
            return null;
        }

        return Client::query()
            ->withoutGlobalScope(TeamScope::class)
            ->whereKey($link->shareable_id)
            ->where('team_id', $link->team_id)
            ->first();
    }
}
