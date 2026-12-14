<?php

namespace App\Actions\Training;

use App\Actions\Sessions\ParseLoad;
use App\Actions\Sessions\Record;
use App\Data\Sequence;
use App\Enums\Measure;
use App\Enums\SessionStatus;
use App\Models\Training;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

class Finish
{
    public function __construct(private Record $record) {}

    public function handle(Training $training, ?int $difficulty = null, ?string $feedback = null): WorkoutSession
    {
        return DB::transaction(function () use ($training, $difficulty, $feedback) {
            $items = $training->workout->items()->get();
            $sequence = Sequence::of($items, $training->log);
            [$done, $total] = $sequence->counts();

            $session = $this->record->handle($training->client, $training->client, $training->workout, [
                'performedOn' => now()->toDateString(),
                'status' => SessionStatus::fromCounts($done, $total)->value,
                'difficulty' => $difficulty,
                'feedback' => $feedback,
                'duration' => (int) $training->started_at->diffInSeconds(now()),
                'items' => array_values($items->map(fn (WorkoutItem $item) => $this->row($item, $sequence))->all()),
            ]);

            $training->delete();

            return $session;
        });
    }

    /**
     * @return array{workoutItemId: int, exerciseKey: string, exerciseName: string, done: bool, sets: int, reps: ?string, loadKg: ?float, feeling: ?string, note: ?string, series: list<array{loadKg: ?float, reps: ?int, seconds: ?int}>}
     */
    private function row(WorkoutItem $item, Sequence $sequence): array
    {
        $timed = $item->measure === Measure::Time;
        $series = collect($sequence->series($item))
            ->map(fn (array $set) => [
                'loadKg' => ParseLoad::kilograms($set['kg']),
                'reps' => ! $timed && is_numeric($set['reps']) ? (int) $set['reps'] : null,
                'seconds' => $timed && is_numeric($set['reps']) ? (int) $set['reps'] : null,
            ])
            ->values();
        $log = $sequence->log[$item->id] ?? [];

        return [
            'workoutItemId' => $item->id,
            'exerciseKey' => $item->exercise_key,
            'exerciseName' => $item->exercise()->name,
            'done' => $series->isNotEmpty(),
            'sets' => $series->count(),
            'reps' => $sequence->reps($item),
            'loadKg' => $sequence->top($item),
            'feeling' => $log['feeling'] ?? null,
            'note' => blank($log['note'] ?? null) ? null : trim((string) $log['note']),
            'series' => array_values($series->all()),
        ];
    }
}
