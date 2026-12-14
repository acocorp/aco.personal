<?php

namespace App\Enums;

use App\Models\User;

enum OnboardingStep: string
{
    case TwoFactor = 'two-factor';
    case Recovery = 'recovery';
    case Team = 'team';
    case Student = 'student';

    public static function current(User $user): ?self
    {
        foreach (self::cases() as $step) {
            if (! $step->done($user)) {
                return $step;
            }
        }

        return null;
    }

    public function done(User $user): bool
    {
        return match ($this) {
            self::TwoFactor => $user->hasEnabledTwoFactorAuthentication(),
            self::Recovery => $user->recovery_saved_at !== null,
            self::Team => $user->currentTeam !== null,
            self::Student => $user->onboarded_at !== null,
        };
    }

    public function number(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }
}
