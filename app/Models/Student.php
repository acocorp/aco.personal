<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Enums\StudentGoal;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use Carbon\CarbonInterface;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property int $personal_id
 * @property int|null $profile_template_id
 * @property string $name
 * @property string|null $phone
 * @property Carbon|null $birth_date
 * @property string|null $goal
 * @property Collection<int, StudentGoal> $goals
 * @property StudentStatus $status
 * @property Carbon|null $consent_at
 */
#[Fillable(['personal_id', 'profile_template_id', 'name', 'phone', 'birth_date', 'goal', 'goals', 'status', 'consent_at'])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use BelongsToTeam, HasFactory, HasUlids, LogsActivity, SoftDeletes;

    /** Without a logged workout for this many days, a student who trained before shows as absent. */
    public const ABSENT_AFTER_DAYS = 14;

    /** Below this age, consent for health information comes from a legal guardian. */
    public const ADULT_AGE = 18;

    /** No goal ticked, as the column defaults, so a new model has the list before it is reloaded. */
    protected $attributes = [
        'goals' => '[]',
    ];

    /**
     * Only non-sensitive fields reach the activity log; goal and notes stay out of it.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'personal_id'])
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
    public function personal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'personal_id');
    }

    /**
     * @return BelongsTo<ProfileTemplate, $this>
     */
    public function profileTemplate(): BelongsTo
    {
        return $this->belongsTo(ProfileTemplate::class);
    }

    /**
     * @return HasMany<StudentTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(StudentTag::class)->orderBy('name');
    }

    /**
     * @return HasMany<StudentRestriction, $this>
     */
    public function restrictions(): HasMany
    {
        return $this->hasMany(StudentRestriction::class)->orderBy('severity')->orderBy('target_name');
    }

    /**
     * The phase a new one goes after: the one ending last, while it has not ended.
     * Null when nothing is on or coming, so a new phase starts today.
     */
    public function phaseToFollow(?CarbonInterface $today = null): ?Program
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return $this->programs()->reorder()
            ->where('ends_on', '>=', $today->toDateString())
            ->orderByDesc('ends_on')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Where a new phase starts: the day after the phase to follow, or today. A phase
     * added while one is on becomes the next one instead of overlapping it.
     */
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

    /**
     * The program to train with on a date: the latest one already started, else the next scheduled.
     */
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
     * @return HasMany<StudentNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(StudentNote::class)->latest();
    }

    /**
     * Sign-up links sent to the student while Invited (ShareLink, single use).
     *
     * @return MorphMany<ShareLink, $this>
     */
    public function shareLinks(): MorphMany
    {
        return $this->morphMany(ShareLink::class, 'shareable');
    }

    /**
     * Owners and admins see every student of the team; personals see only their own.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $team = $user->currentTeam;
        $role = $team ? $user->teamRole($team) : null;

        if ($role?->isAtLeast(TeamRole::Admin)) {
            return;
        }

        $query->where($this->qualifyColumn('personal_id'), $user->id);
    }

    /**
     * Students with no phase at all: their training has not been planned yet.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithoutPhase(Builder $query): void
    {
        $query->doesntHave('programs');
    }

    /**
     * Students whose latest phase ends within a week or is over (Program::needsRenewal).
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithPhaseToRenew(Builder $query): void
    {
        $query->whereHas('programs', fn (Builder $program) => $program->needsRenewal());
    }

    /**
     * Students who trained before but logged nothing in the last ABSENT_AFTER_DAYS days.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeAbsent(Builder $query): void
    {
        $query->whereHas('sessions')
            ->whereDoesntHave('sessions', fn (Builder $session) => $session->where('performed_on', '>', now()->subDays(self::ABSENT_AFTER_DAYS)->toDateString()));
    }

    /**
     * WhatsApp link for the phone; Brazilian numbers without a country code get 55.
     */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->phone);

        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) <= 11 ? '55' : '').$digits;
    }

    /**
     * The ticked goals and the free-text one in a line ("Lose weight · Health. Run a 10k"),
     * or null when there is neither.
     */
    public function goalSummary(): ?string
    {
        $parts = array_filter([
            $this->goals->map(fn (StudentGoal $goal) => $goal->label())->implode(' · '),
            (string) $this->goal,
        ], fn (string $part) => $part !== '');

        return $parts === [] ? null : implode('. ', $parts);
    }

    /**
     * Age in full years, or null when the birth date is unknown.
     */
    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    /**
     * Under ADULT_AGE by the birth date; unknown birth dates count as adults.
     */
    public function isMinor(): bool
    {
        return $this->age() !== null && $this->age() < self::ADULT_AGE;
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'goals' => AsEnumCollection::of(StudentGoal::class),
            'status' => StudentStatus::class,
            'consent_at' => 'datetime',
        ];
    }
}
