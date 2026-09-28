<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Database\Factories\ProgramTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A program template (Cronograma in the interface): a reusable phase with its
 * workouts, kept in the team's library. Applying it to a student copies it into a
 * new phase, which from then on is independent: editing one never touches the other.
 *
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $description
 * @property int $duration_weeks
 * @property list<string> $tags
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'description', 'duration_weeks', 'tags', 'user_id'])]
class ProgramTemplate extends Model
{
    /** @use HasFactory<ProgramTemplateFactory> */
    use BelongsToTeam, HasFactory, HasUlids;

    public const MAX_WEEKS = 52;

    protected static function booted(): void
    {
        // Share links have no foreign key (they are polymorphic): they go with what they share.
        static::deleting(function (ProgramTemplate $template) {
            ShareLink::query()->forResources([$template, ...$template->workouts()->get()])->delete();
        });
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<Workout, $this>
     */
    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class)->orderBy('position')->orderBy('label');
    }

    /**
     * @return MorphMany<ShareLink, $this>
     */
    public function shareLinks(): MorphMany
    {
        return $this->morphMany(ShareLink::class, 'shareable');
    }

    /**
     * The letter a workout shows in the template, from its place in the order: A, B, C.
     * The stored label only keeps workouts unique, and gets gaps as workouts come and go.
     */
    public static function letter(int $index): string
    {
        return chr(ord('A') + $index);
    }

    /**
     * The letter of one of this template's workouts.
     */
    public function letterOf(Workout $workout): string
    {
        $index = $this->workouts()->pluck('id')->search($workout->id);

        return self::letter(is_int($index) ? $index : 0);
    }

    protected function casts(): array
    {
        return [
            'duration_weeks' => 'integer',
            'tags' => 'array',
        ];
    }
}
