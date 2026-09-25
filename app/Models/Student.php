<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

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
 * @property StudentStatus $status
 * @property Carbon|null $consent_at
 */
#[Fillable(['personal_id', 'profile_template_id', 'name', 'phone', 'birth_date', 'goal', 'status', 'consent_at'])]
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use BelongsToTeam, HasFactory, HasUlids, SoftDeletes;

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
     * Age in full years, or null when the birth date is unknown.
     */
    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'status' => StudentStatus::class,
            'consent_at' => 'datetime',
        ];
    }
}
