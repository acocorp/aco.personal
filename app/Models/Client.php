<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Concerns\HasWhatsapp;
use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use App\Enums\TeamPermission;
use Carbon\CarbonInterface;
use Database\Factories\ClientFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property int|null $responsible_id
 * @property int|null $profile_template_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $phone_digits
 * @property bool $whatsapp
 * @property string|null $email
 * @property string|null $password
 * @property Carbon|null $last_login_at
 * @property Carbon|null $birth_date
 * @property string|null $goal
 * @property Collection<int, ClientGoal> $goals
 * @property ClientStatus $status
 * @property Carbon|null $consent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['responsible_id', 'profile_template_id', 'name', 'phone', 'whatsapp', 'email', 'birth_date', 'goal', 'goals', 'status', 'consent_at'])]
#[Hidden(['password', 'remember_token'])]
class Client extends Model implements AuthenticatableContract, CanResetPassword
{
    /** @use HasFactory<ClientFactory> */
    use Authenticatable, BelongsToTeam, HasFactory, HasUlids, HasWhatsapp, LogsActivity, SoftDeletes;

    public const ABSENT_AFTER_DAYS = 14;

    public const ADULT_AGE = 18;

    public const PASSWORD_MIN_LENGTH = 8;

    protected $attributes = [
        'goals' => '[]',
        'whatsapp' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (Client $client) {
            if ($client->isDirty('phone') || ($client->phone !== null && $client->phone_digits === null)) {
                $client->phone_digits = self::phoneDigits($client->phone);
            }

            if ($client->isDirty('email')) {
                $client->email = blank($client->email) ? null : Str::lower(trim($client->email));
            }
        });
    }

    public static function phoneDigits(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        return str_starts_with($digits, '55') && in_array(strlen($digits), [12, 13], true) ? substr($digits, 2) : $digits;
    }

    public function hasAccess(): bool
    {
        return $this->password !== null;
    }

    public function getEmailForPasswordReset(): string
    {
        return 'client:'.$this->ulid;
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        throw new LogicException('A client gets their access link from their personal.');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'responsible_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function trainerId(): int
    {
        return $this->responsible_id ?? (int) $this->team?->owner()?->id;
    }

    /**
     * @return BelongsTo<ProfileTemplate, $this>
     */
    public function profileTemplate(): BelongsTo
    {
        return $this->belongsTo(ProfileTemplate::class);
    }

    /**
     * @return HasMany<ClientTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(ClientTag::class)->orderBy('name');
    }

    /**
     * @return HasMany<ClientRestriction, $this>
     */
    public function restrictions(): HasMany
    {
        return $this->hasMany(ClientRestriction::class)->orderBy('severity')->orderBy('target_name');
    }

    public function phaseToFollow(?CarbonInterface $today = null): ?Program
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return $this->programs()->reorder()
            ->where('ends_on', '>=', $today->toDateString())
            ->orderByDesc('ends_on')
            ->orderByDesc('id')
            ->first();
    }

    public function nextPhaseStartsOn(?CarbonInterface $today = null): CarbonInterface
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $last = $this->phaseToFollow($today);

        return $last ? $last->ends_on->copy()->addDay() : $today;
    }

    /**
     * @return HasMany<Program, $this>
     */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    public function currentProgram(?CarbonInterface $on = null): ?Program
    {
        return $this->programs()->where('starts_on', '<=', ($on ?? now())->toDateString())->first()
            ?? $this->programs()->reorder()->orderBy('starts_on')->first();
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->orderBy('starts_at');
    }

    /**
     * @return HasMany<WorkoutSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class)->orderByDesc('performed_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<Training, $this>
     */
    public function training(): HasOne
    {
        return $this->hasOne(Training::class);
    }

    /**
     * @return HasMany<ClientNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ClientNote::class)->latest();
    }

    /**
     * @return MorphMany<ShareLink, $this>
     */
    public function consentLinks(): MorphMany
    {
        return $this->morphMany(ShareLink::class, 'shareable');
    }

    /**
     * @param  Builder<Client>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $team = $user->currentTeam;

        if ($team !== null && $user->hasTeamPermission($team, TeamPermission::ManageClients)) {
            return;
        }

        $query->where($this->qualifyColumn('responsible_id'), $user->id);
    }

    /**
     * @param  Builder<Client>  $query
     */
    public function scopeUnassigned(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('responsible_id'));
    }

    /**
     * @param  Builder<Client>  $query
     */
    public function scopeWithoutPhase(Builder $query): void
    {
        $query->doesntHave('programs');
    }

    /**
     * @param  Builder<Client>  $query
     */
    public function scopeWithPhaseToRenew(Builder $query): void
    {
        $query->whereHas('programs', fn (Builder $program) => $program->needsRenewal());
    }

    /**
     * @param  Builder<Client>  $query
     */
    public function scopeAbsent(Builder $query): void
    {
        $query->whereHas('sessions')
            ->whereDoesntHave('sessions', fn (Builder $session) => $session->where('performed_on', '>', now()->subDays(self::ABSENT_AFTER_DAYS)->toDateString()));
    }

    public function goalSummary(): ?string
    {
        $parts = array_filter([
            $this->goals->map(fn (ClientGoal $goal) => $goal->label())->implode(' · '),
            (string) $this->goal,
        ], fn (string $part) => $part !== '');

        return $parts === [] ? null : implode('. ', $parts);
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public function isMinor(): bool
    {
        return $this->age() !== null && $this->age() < self::ADULT_AGE;
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'goals' => AsEnumCollection::of(ClientGoal::class),
            'status' => ClientStatus::class,
            'consent_at' => 'datetime',
            'whatsapp' => 'boolean',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }
}
