<?php

namespace App\Auth;

use App\Enums\StudentStatus;
use App\Models\Scopes\TeamScope;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StudentUserProvider extends EloquentUserProvider
{
    /**
     * @param  Model|null  $model
     * @return Builder<Model>
     */
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)
            ->withoutGlobalScope(TeamScope::class)
            ->where('status', StudentStatus::Active)
            ->whereNotNull('password')
            ->whereHas('team');
    }

    /**
     * @param  string  $token
     */
    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        /** @var Model&Authenticatable $user */
        $user->setRememberToken($token);

        $timestamps = $user->timestamps;
        $user->timestamps = false;
        $user->saveQuietly();
        $user->timestamps = $timestamps;
    }
}
