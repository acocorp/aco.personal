<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Models\Scopes\TeamScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A public link: read only to a program template or to one workout of a template,
 * or the sign-up form of an invited student, which works once.
 *
 * The URL carries a random 256-bit token, never an id. Lookups compare its SHA-256
 * hash, so the unique index is on the hash; the token is also kept encrypted with
 * the app key, only so the personal can copy the link again. A link opens for
 * LIFETIME_HOURS (a sign-up link, SIGNUP_LIFETIME_DAYS) and then never again:
 * sharing after that issues a new token.
 *
 * @property int $id
 * @property int $team_id
 * @property string $shareable_type
 * @property int $shareable_id
 * @property string $token_hash
 * @property string $token
 * @property int|null $created_by
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
#[Fillable(['team_id', 'token_hash', 'token', 'created_by', 'expires_at'])]
class ShareLink extends Model
{
    use BelongsToTeam;

    /** Length of the token in the URL: 32 random bytes, base64url without padding. */
    public const TOKEN_LENGTH = 43;

    public const TOKEN_PATTERN = '[A-Za-z0-9_-]{43}';

    /** How long a link opens, from when it was created. */
    public const LIFETIME_HOURS = 24;

    /** How long a student has to fill in the sign-up link; it also closes once they send it. */
    public const SIGNUP_LIFETIME_DAYS = 7;

    /** Expired links are kept this long (the dialog says when the last one ended), then deleted. */
    public const KEEP_EXPIRED_DAYS = 30;

    /**
     * @return MorphTo<Model, $this>
     */
    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The link for a token from a public URL, while it has not expired. Nobody is
     * signed in there, so the team scope is lifted here, and only here: the token
     * is the credential.
     */
    public static function findActive(string $token): ?self
    {
        return self::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('token_hash', self::hashToken($token))
            ->active()
            ->first();
    }

    /**
     * Links of any of these resources.
     *
     * @param  Builder<ShareLink>  $query
     * @param  iterable<Model>  $resources
     */
    public function scopeForResources(Builder $query, iterable $resources): void
    {
        $query->withoutGlobalScope(TeamScope::class)->where(function (Builder $query) use ($resources) {
            $query->whereRaw('1 = 0');

            foreach ($resources as $resource) {
                $query->orWhere(fn (Builder $pair) => $pair
                    ->where('shareable_type', $resource->getMorphClass())
                    ->where('shareable_id', $resource->getKey()));
            }
        });
    }

    /**
     * @param  Builder<ShareLink>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where($this->qualifyColumn('expires_at'), '>', now());
    }

    public function isActive(): bool
    {
        return $this->expires_at->isFuture();
    }

    public function url(): string
    {
        return match ($this->shareable_type) {
            (new Workout)->getMorphClass() => route('shared.workout', $this->token),
            (new Student)->getMorphClass() => route('shared.signup', $this->token),
            default => route('shared.template', $this->token),
        };
    }

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }
}
