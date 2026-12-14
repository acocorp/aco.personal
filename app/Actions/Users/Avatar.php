<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Avatar
{
    public function store(User $user, string $contents, string $extension): void
    {
        $old = $user->avatar;
        $path = 'avatars/'.Str::ulid().'.'.$extension;

        Storage::disk(User::AVATARS)->put($path, $contents);
        $user->forceFill(['avatar' => $path])->save();

        if ($old !== null) {
            Storage::disk(User::AVATARS)->delete($old);
        }
    }

    public function remove(User $user): void
    {
        if ($user->avatar === null) {
            return;
        }

        Storage::disk(User::AVATARS)->delete($user->avatar);
        $user->forceFill(['avatar' => null])->save();
    }
}
