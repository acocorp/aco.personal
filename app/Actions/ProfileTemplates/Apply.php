<?php

namespace App\Actions\ProfileTemplates;

use App\Models\Client;
use App\Models\ProfileTemplate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Apply
{
    public function handle(Client $client, ProfileTemplate $template): void
    {
        if ($template->team_id !== $client->team_id) {
            throw new InvalidArgumentException('Profile template belongs to another team.');
        }

        DB::transaction(function () use ($client, $template) {
            $client->update(['profile_template_id' => $template->id]);

            foreach ($template->tags as $tag) {
                $client->tags()->firstOrCreate(['name' => ClientTagName::normalize($tag)]);
            }
        });
    }
}
