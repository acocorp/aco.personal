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

    public const TOKEN_LENGTH = 43;

    public const TOKEN_PATTERN = '[A-Za-z0-9_-]{43}';

    public const LIFETIME_HOURS = 24;

    public const CONSENT_LIFETIME_DAYS = 7;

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

    public static function findActive(string $token): ?self
    {
        return self::query()
            ->withoutGlobalScope(TeamScope::class)
            ->where('token_hash', self::hashToken($token))
            ->active()
            ->first();
    }

    /**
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
            (new Student)->getMorphClass() => route('shared.consent', $this->token),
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
