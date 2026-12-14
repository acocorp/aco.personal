<?php

namespace App\Http\Middleware;

use App\Enums\OnboardingStep;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboarded
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if ($user instanceof User && OnboardingStep::current($user) !== null) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}
