<?php

namespace App\Tasks\Triggers;

use App\Enums\StudentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

abstract class Trigger
{
    abstract public function key(): string;

    abstract public function label(): string;

    /**
     * @param  array<string, mixed>  $params
     */
    abstract public function summary(array $params): string;

    abstract public function defaultTitle(): string;

    abstract public function defaultDescription(): string;

    /**
     * @return list<string>
     */
    public function placeholders(): array
    {
        return ['aluno'];
    }

    /**
     * @return array<string, array{label: string, default: int, min: int, max: int}>
     */
    public function params(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return Collection<string, TriggerMatch>
     */
    abstract public function matches(int $teamId, array $params, ?int $studentId, CarbonInterface $now): Collection;

    /**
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

    protected function students(int $teamId, ?int $studentId): Builder
    {
        return DB::table('students as s')
            ->where('s.team_id', $teamId)
            ->where('s.status', StudentStatus::Active->value)
            ->whereNull('s.deleted_at')
            ->when($studentId !== null, fn (Builder $query) => $query->where('s.id', $studentId));
    }
}
