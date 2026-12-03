<?php

namespace App\Models;

use App\Enums\TeamRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int $user_id
 * @property TeamRole $role
 * @property string|null $signup_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read User $user
 */
#[Fillable(['team_id', 'user_id', 'role'])]
class Membership extends Pivot
{
    public const SIGNUP_CODE_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public const SIGNUP_CODE_LENGTH = 10;

    public const SIGNUP_CODE_PATTERN = '[a-z0-9]{10}';

    /**
     * @var string
     */
    protected $table = 'team_members';

    /**
     * @var bool
     */
    public $incrementing = true;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forSignupCode(string $code): ?self
    {
        return self::query()
            ->where('signup_code', $code)
            ->whereHas('team')
            ->first();
    }

    public static function newSignupCode(): string
    {
        $alphabet = self::SIGNUP_CODE_ALPHABET;
        $last = strlen($alphabet) - 1;

        return implode('', array_map(fn () => $alphabet[random_int(0, $last)], range(1, self::SIGNUP_CODE_LENGTH)));
    }

    public function signupUrl(): ?string
    {
        return $this->signup_code === null ? null : route('shared.signup', $this->signup_code);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => TeamRole::class,
        ];
    }
}
