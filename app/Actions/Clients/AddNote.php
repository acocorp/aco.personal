<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\ClientNote;
use App\Models\User;

class AddNote
{
    public function handle(User $author, Client $client, string $body): ClientNote
    {
        return $client->notes()->create([
            'author_id' => $author->id,
            'body' => trim($body),
        ]);
    }
}
