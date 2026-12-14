<?php

namespace App\Actions\Users;

use App\Actions\Teams\Create;
use App\Jobs\FetchAvatar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as Account;

class FromGoogle
{
    public function __construct(private Create $createTeam) {}

    public function handle(Account $account): User
    {
        $email = Str::lower((string) $account->getEmail());

        $verified = $account instanceof AbstractUser && ($account->getRaw()['email_verified'] ?? false) === true;

        if ($email === '' || ! $verified) {
            throw ValidationException::withMessages(['google' => __('Your Google account has no confirmed email.')]);
        }

        return DB::transaction(function () use ($account, $email) {
            $user = User::query()->where('google_id', $account->getId())->first()
                ?? User::query()->where('email', $email)->first()
                ?? $this->create($account, $email);

            if ($user->google_id === null) {
                $this->link($user, (string) $account->getId());
            }

            if ($user->google_id !== (string) $account->getId()) {
                throw ValidationException::withMessages(['google' => __('This email is already tied to another Google account.')]);
            }

            return $user;
        });
    }

    public function link(User $user, string $googleId): void
    {
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['google' => __('This email has an account waiting for confirmation. Sign in with the password and confirm the email, or reset the password.')]);
        }

        if (User::query()->where('google_id', $googleId)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages(['google' => __('This Google account is already tied to another user.')]);
        }

        $user->forceFill(['google_id' => $googleId])->save();
    }

    private function create(Account $account, string $email): User
    {
        $user = User::create([
            'name' => Str::limit(trim((string) $account->getName()) ?: Str::before($email, '@'), 255, ''),
            'email' => $email,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->createTeam->handle($user, $user->name, isPersonal: true);

        if (filled($account->getAvatar())) {
            FetchAvatar::dispatch($user, (string) $account->getAvatar())->afterCommit();
        }

        return $user;
    }
}
