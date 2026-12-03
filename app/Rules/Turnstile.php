<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Translation\PotentiallyTranslatedString;

class Turnstile implements ValidationRule
{
    public const FIELD = 'cf-turnstile-response';

    public const MAX_LENGTH = 2048;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public bool $implicit = true;

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_LENGTH || ! $this->verified($value)) {
            $fail(__('Confirm you are not a robot, then try again.'));
        }
    }

    private function verified(string $token): bool
    {
        try {
            return Http::asForm()
                ->timeout(5)
                ->post(self::VERIFY_URL, [
                    'secret' => (string) config('services.turnstile.secret_key'),
                    'response' => $token,
                ])
                ->json('success') === true;
        } catch (ConnectionException) {
            return false;
        }
    }
}
