<?php

namespace App\Actions\Students;

use App\Models\Membership;
use Illuminate\Database\UniqueConstraintViolationException;

class CreateSignupLink
{
    public function handle(Membership $membership, bool $replace = false): string
    {
        if ($membership->signup_code !== null && ! $replace) {
            return (string) $membership->signupUrl();
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                $membership->signup_code = Membership::newSignupCode();
                $membership->save();

                return (string) $membership->signupUrl();
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 3) {
                    throw $exception;
                }
            }
        }
    }
}
