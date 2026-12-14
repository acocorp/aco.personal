<?php

namespace App\Http\Controllers;

use App\Actions\Users\FromGoogle;
use App\Listeners\LastLogin;
use App\Models\User;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Socialite\Contracts\User as Account;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;

class GoogleController extends Controller
{
    private const RETURN_TO = 'google.return';

    public function login(Request $request): Response
    {
        $request->session()->forget(self::RETURN_TO);

        return Socialite::driver('google')->redirect();
    }

    public function connect(Request $request): Response
    {
        $request->session()->put(self::RETURN_TO, url()->previous(route('security.edit')));

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, FromGoogle $fromGoogle): Response
    {
        $user = $request->user('web');
        $back = $user instanceof User ? (string) $request->session()->pull(self::RETURN_TO, route('security.edit')) : route('login');

        try {
            $account = $this->account($request);

            return $user instanceof User
                ? $this->confirm($request, $user, (string) $account->getId(), $fromGoogle, $back)
                : $this->signIn($request, $fromGoogle->handle($account));
        } catch (ValidationException $exception) {
            return redirect()->to($back)->withErrors($exception->errors());
        }
    }

    private function account(Request $request): Account
    {
        $unfinished = ValidationException::withMessages(['google' => __('Google sign-in did not finish. Try again.')]);

        if ($request->filled('error')) {
            throw $unfinished;
        }

        try {
            return Socialite::driver('google')->user();
        } catch (InvalidStateException|ClientException) {
            throw $unfinished;
        }
    }

    private function signIn(Request $request, User $user): Response
    {
        $request->session()->put(LastLogin::VIA, 'google');

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return redirect()->route('two-factor.login');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        return app(LoginResponse::class)->toResponse($request);
    }

    private function confirm(Request $request, User $user, string $googleId, FromGoogle $fromGoogle, string $back): Response
    {
        if ($user->google_id === null) {
            if (! $this->recentlyConfirmed($request)) {
                throw ValidationException::withMessages(['google' => __('Confirm your password before connecting Google.')]);
            }

            $fromGoogle->link($user, $googleId);
        } elseif ($user->google_id !== $googleId) {
            throw ValidationException::withMessages(['google' => __('This is not the Google account tied to your user.')]);
        }

        $request->session()->passwordConfirmed();

        return redirect()->intended($back);
    }

    private function recentlyConfirmed(Request $request): bool
    {
        return time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }
}
