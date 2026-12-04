<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

class LastLogin
{
    public const COOKIE = 'last_login';

    public const VIA = 'login.via';

    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || Auth::guard('web')->viaRemember()) {
            return;
        }

        $via = session()->pull(self::VIA);

        Cookie::queue(is_string($via) ? Cookie::forever(self::COOKIE, $via) : Cookie::forget(self::COOKIE));
    }
}
