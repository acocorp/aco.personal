<?php

namespace App\Console\Commands;

use App\Services\KronofitGymApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites stored exercise keys whose slug the catalog merged into another
 * exercise, so a student's history and a personal's favorites and aliases stay
 * on one exercise. Lookups already follow the redirects; this makes them stick.
 * Safe to run again.
 */
#[Signature('catalog:remap {--dry-run : Count what would change without saving}')]
#[Description('Point stored exercise keys at the exercises the catalog kept')]
class RemapExerciseKeys extends Command
{
    public function handle(KronofitGymApi $api): int
    {
        $api->flush();
        $redirects = $api->redirects();

        if ($redirects->isEmpty()) {
            $this->info('No redirects in the catalog.');

            return self::SUCCESS;
        }

        $counts = ['workout items' => 0, 'session logs' => 0, 'favorites' => 0, 'aliases' => 0];

        DB::beginTransaction();

        foreach ($redirects as $old => $current) {
            $from = 'api:'.$old;
            $to = 'api:'.$current;

            // The snapshot keeps its own ref, used to look the exercise up again
            $counts['workout items'] += DB::update(
                "update workout_items set exercise_key = ?, snapshot = jsonb_set(snapshot, '{ref}', to_jsonb(?::text)) where exercise_key = ?",
                [$to, $current, $from],
            );

            $counts['session logs'] += DB::table('session_item_logs')->where('exercise_key', $from)->update(['exercise_key' => $to]);

            $counts['favorites'] += $this->moveUnique('exercise_favorites', ['team_id', 'user_id'], $from, $to);
            $counts['aliases'] += $this->moveUnique('exercise_aliases', ['team_id', 'alias'], $from, $to);
        }

        $this->option('dry-run') ? DB::rollBack() : DB::commit();

        $this->table(['Stored in', 'Keys rewritten'], collect($counts)->map(fn (int $count, string $table) => [$table, $count])->values());
        $this->info($this->option('dry-run') ? 'Dry run: nothing was saved.' : "Checked {$redirects->count()} redirects.");

        return self::SUCCESS;
    }

    /**
     * Move rows to the new key, dropping the ones the new key already has
     * (the same favorite or alias saved for both exercises).
     *
     * @param  list<string>  $scope  columns that, with the key, make a row unique
     */
    private function moveUnique(string $table, array $scope, string $from, string $to): int
    {
        DB::table("{$table} as old")
            ->where('old.exercise_key', $from)
            ->whereExists(function ($query) use ($table, $scope, $to) {
                $query->from("{$table} as current")->where('current.exercise_key', $to);
                foreach ($scope as $column) {
                    $query->whereColumn("current.{$column}", "old.{$column}");
                }
            })
            ->delete();

        return DB::table($table)->where('exercise_key', $from)->update(['exercise_key' => $to]);
    }
}
