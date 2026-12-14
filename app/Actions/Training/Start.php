<?php

namespace App\Actions\Training;

use App\Actions\Sessions\FindLastPerformances;
use App\Actions\Sessions\ParseLoad;
use App\Enums\Measure;
use App\Models\Client;
use App\Models\SessionItemLog;
use App\Models\Training;
use App\Models\Workout;
use App\Models\WorkoutItem;

class Start
{
    public function __construct(private FindLastPerformances $last) {}

    public function handle(Client $client, Workout $workout): Training
    {
        return $client->training()->updateOrCreate([], [
            'workout_id' => $workout->id,
            'log' => $this->fill($client, $workout),
            'current' => null,
            'started_at' => now(),
        ]);
    }

    /**
     * @return array<int, array{sets: list<array{kg: ?string, reps: ?string, done: bool}>, kg?: ?string, feeling: ?string, note: ?string}>
     */
    public function fill(Client $client, Workout $workout): array
    {
        $items = $workout->items()->get();
        $last = $this->last->handle($client, array_values($items->map(fn (WorkoutItem $item) => $item->exercise_key)->unique()->all()));

        return $items
            ->mapWithKeys(function (WorkoutItem $item) use ($last) {
                $kg = $last->get($item->exercise_key)->load_kg ?? ParseLoad::kilograms($item->load);
                $reps = $item->measure === Measure::Time
                    ? $item->seconds
                    : (preg_match('/\d+/', (string) $item->reps, $match) ? (int) $match[0] : null);

                $load = $kg !== null ? SessionItemLog::formatKilograms($kg) : null;

                return [$item->id => [
                    'sets' => array_fill(0, max(1, $item->sets), [
                        'kg' => $load,
                        'reps' => $reps !== null ? (string) $reps : null,
                        'done' => false,
                    ]),
                    'kg' => $load,
                    'feeling' => null,
                    'note' => null,
                ]];
            })
            ->all();
    }
}
