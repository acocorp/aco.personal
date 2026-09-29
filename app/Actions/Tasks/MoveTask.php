<?php

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MoveTask
{
    public function __construct(private ChangeTaskStatus $changeStatus)
    {
        //
    }

    /**
     * Drop a task in a column at a zero-based position and renumber that column.
     * The Done column keeps the latest done first, so a position there is ignored.
     */
    public function handle(User $actor, Task $task, TaskStatus $status, int $position): ?Task
    {
        return DB::transaction(function () use ($actor, $task, $status, $position) {
            $next = $this->changeStatus->handle($actor, $task, $status);

            if ($status === TaskStatus::Done) {
                return $next;
            }

            $ids = Task::query()->where('status', $status)->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id');
            $ordered = $ids->reject(fn (int $id) => $id === $task->id)->values();
            $ordered->splice(max(0, min($position, $ordered->count())), 0, [$task->id]);

            $ordered->each(fn (int $id, int $index) => Task::query()->whereKey($id)->update(['position' => $index]));

            return $next;
        });
    }
}
