<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\Scopes\TeamScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FindByLogin
{
    private const MAX_CANDIDATES = 10;

    /**
     * @return array{0: string, 1: string}|null
     */
    public static function key(string $contact): ?array
    {
        $contact = trim($contact);

        if (str_contains($contact, '@')) {
            return ['email', Str::lower($contact)];
        }

        $digits = Client::phoneDigits($contact);

        return $digits === null ? null : ['phone_digits', $digits];
    }

    /**
     * @return Collection<int, Client>
     */
    public function handle(string $contact, #[\SensitiveParameter] string $password): Collection
    {
        $key = self::key($contact);

        if ($key === null) {
            return collect();
        }

        return Client::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where($key[0], $key[1])
            ->where('status', ClientStatus::Active)
            ->whereNotNull('password')
            ->whereHas('team')
            ->with('responsible:id,name')
            ->orderBy('name')
            ->limit(self::MAX_CANDIDATES)
            ->get()
            ->filter(fn (Client $client) => Hash::check($password, (string) $client->password))
            ->values();
    }
}
