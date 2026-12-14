<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FetchAvatar implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public User $user, public string $url) {}

    public function handle(): void
    {
        $response = Http::timeout(10)->get(Str::of($this->url)->replaceMatches('/=s\d+-c$/', '=s256-c')->toString());

        $extension = match (Str::before((string) $response->header('Content-Type'), ';')) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if (! $response->successful() || $extension === null) {
            return;
        }

        $path = 'avatars/'.Str::ulid().'.'.$extension;

        Storage::disk(User::AVATARS)->put($path, $response->body());

        $this->user->forceFill(['avatar' => $path])->save();
    }
}
