<?php

namespace App\Actions\Clients;

use App\Enums\ClientGoal;
use App\Models\Client;
use App\Models\Scopes\TeamScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Onboard
{
    public function __construct(private RecordHealthConsent $recordHealthConsent) {}

    /**
     * @param  array{name: string, phone?: ?string, whatsapp?: bool, email?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, injuries?: ?string, consent: bool, health?: ?string, password: string}  $data
     *
     * @throws InvalidArgumentException
     */
    public function handle(string $ulid, #[\SensitiveParameter] string $token, array $data): ?Client
    {
        if ($data['consent'] !== true) {
            throw new InvalidArgumentException('A sign-up needs the consent for health information.');
        }

        return DB::transaction(function () use ($ulid, $token, $data) {
            $found = SetPassword::clientFor($ulid, $token);
            $client = $found === null ? null : Client::query()->withoutGlobalScope(TeamScope::class)->lockForUpdate()->find($found->id);

            if ($client === null || $client->hasAccess()) {
                return null;
            }

            Password::broker('clients')->deleteToken($client);

            $client->fill([
                'name' => Str::squish($data['name']),
                'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
                'whatsapp' => $data['whatsapp'] ?? true,
                'email' => blank($data['email'] ?? null) ? null : $data['email'],
                'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
                'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
                'goals' => ClientGoal::normalize($data['goals'] ?? []),
            ]);
            $client->password = $data['password'];

            $client->disableLogging()->save();
            $client->enableLogging();

            activity()
                ->performedOn($client)
                ->event('signup_completed')
                ->log('signup_completed');

            $this->recordHealthConsent->handle(null, $client);

            if (($data['injuries'] ?? null) === 'yes') {
                $answer = __('has an injury, pain or limitation');
                $client->notes()->create([
                    'author_id' => null,
                    'body' => filled($data['health'] ?? null)
                        ? __('Told by the client at sign-up (:answer): :text', ['answer' => $answer, 'text' => trim($data['health'])])
                        : __('Told by the client at sign-up: :answer.', ['answer' => $answer]),
                ]);
            }

            return $client;
        });
    }
}
