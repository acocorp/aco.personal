<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Enums\TaskAssignTo;
use App\Enums\TaskPriority;
use App\Tasks\Triggers\Trigger;
use App\Tasks\Triggers\Triggers;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An automation of the team: when its trigger meets a subject (a phase ending, a
 * student absent), a task opens from its title and description, with its
 * priority, for whom it says and due in N days; once the subject no longer meets
 * it, the task closes on its own. Titles take placeholders like {aluno} and {fase}.
 *
 * @property int $id
 * @property string $ulid
 * @property int $team_id
 * @property string $trigger
 * @property array<string, mixed> $params
 * @property string $title
 * @property string $description
 * @property TaskPriority $priority
 * @property TaskAssignTo $assign_to
 * @property int|null $assignee_id
 * @property int|null $due_in_days
 * @property bool $enabled
 * @property int|null $created_by
 */
#[Fillable(['team_id', 'trigger', 'params', 'title', 'description', 'priority', 'assign_to', 'assignee_id', 'due_in_days', 'enabled', 'created_by'])]
class TaskRule extends Model
{
    use BelongsToTeam, HasUlids;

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

    public function trigger(): ?Trigger
    {
        return Triggers::find($this->trigger);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<TaskRuleMatch, $this>
     */
    public function matches(): HasMany
    {
        return $this->hasMany(TaskRuleMatch::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * A title or description with the match's words in place: "Contact {aluno}"
     * becomes "Contact João Silva". Unknown placeholders stay as typed.
     *
     * @param  array<string, string>  $values
     */
    public static function withValues(string $template, array $values): string
    {
        return strtr($template, collect($values)->mapWithKeys(fn (string $text, string $name) => ['{'.$name.'}' => $text])->all());
    }

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'priority' => TaskPriority::class,
            'assign_to' => TaskAssignTo::class,
            'due_in_days' => 'integer',
            'enabled' => 'boolean',
        ];
    }
}
