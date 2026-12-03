<?php

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstile
{
    public const ROUTES = ['login.store', 'register.store', 'password.email'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(...self::ROUTES)) {
            $request->validate([Turnstile::FIELD => [new Turnstile]]);
        }

        return $next($request);
    }
}
