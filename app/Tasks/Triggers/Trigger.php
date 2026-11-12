<?php

namespace App\Tasks\Triggers;

use App\Enums\StudentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Something in the system a team can turn into tasks: what calls for one, with
 * its settings (like "absent for N days"), the task it suggests, and which
 * subjects meet it now. Queries name the team explicitly and skip the models'
 * scopes: automations run from the queue and the scheduler, with no one signed in.
 * Only active students count; a student archived or deleted closes their tasks.
 */
abstract class Trigger
{
    abstract public function key(): string;

    abstract public function label(): string;

    /**
     * The rule in one line, with its settings: "Phase ending within 7 days".
     *
     * @param  array<string, mixed>  $params
     */
    abstract public function summary(array $params): string;

    abstract public function defaultTitle(): string;

    abstract public function defaultDescription(): string;

    /**
     * Placeholders the title and description can use, besides {aluno}.
     *
     * @return list<string>
     */
    public function placeholders(): array
    {
        return ['aluno'];
    }

    /**
     * Its settings: name => label, default and bounds.
     *
     * @return array<string, array{label: string, default: int, min: int, max: int}>
     */
    public function params(): array
    {
        return [];
    }

    /**
     * Subjects that meet the rule now, keyed by subject; for one student when given.
     *
     * @param  array<string, mixed>  $params
     * @return Collection<string, TriggerMatch>
     */
    abstract public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection;

    /**
     * A setting within its bounds, or its default.
     *
     * @param  array<string, mixed>  $params
     */
    public function param(array $params, string $name): int
    {
        $spec = $this->params()[$name];
        $value = isset($params[$name]) && is_numeric($params[$name]) ? (int) $params[$name] : $spec['default'];

        return max($spec['min'], min($value, $spec['max']));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, int>
     */
    public function normalize(array $params): array
    {
        return collect($this->params())->mapWithKeys(fn (array $spec, string $name) => [$name => $this->param($params, $name)])->all();
    }

    /**
     * Active students of the team, as "s".
     */
    protected function students(int $teamId, ?int $studentId): Builder
    {
        return DB::table('students as s')
            ->where('s.team_id', $teamId)
            ->where('s.status', StudentStatus::Active->value)
            ->whereNull('s.deleted_at')
            ->when($studentId !== null, fn (Builder $query) => $query->where('s.id', $studentId));
    }
}
