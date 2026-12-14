<?php

namespace App\Actions\Clients;

use App\Enums\ClientGoal;
use App\Enums\TeamPermission;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Str;

class Update
{
    /**
     * @param  array{name: string, phone?: ?string, whatsapp?: bool, email?: ?string, birthDate?: ?string, goal?: ?string, goals?: array<int, string>, responsibleId: ?int, status: string}  $data
     */
    public function handle(User $actor, Client $client, array $data): Client
    {
        $team = $client->team;
        $canAssign = $team !== null && $actor->hasTeamPermission($team, TeamPermission::ManageClients);

        $client->update([
            'responsible_id' => $canAssign ? $data['responsibleId'] : $client->responsible_id,
            'name' => Str::squish($data['name']),
            'phone' => blank($data['phone'] ?? null) ? null : $data['phone'],
            'whatsapp' => $data['whatsapp'] ?? true,
            'email' => blank($data['email'] ?? null) ? null : $data['email'],
            'birth_date' => blank($data['birthDate'] ?? null) ? null : $data['birthDate'],
            'goal' => blank($data['goal'] ?? null) ? null : $data['goal'],
            'goals' => ClientGoal::normalize($data['goals'] ?? []),
            'status' => $data['status'],
        ]);

        return $client;
    }
}
