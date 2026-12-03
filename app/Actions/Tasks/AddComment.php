<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;

class AddComment
{
    public function handle(User $actor, Task $task, string $body): TaskComment
    {
        $comment = $task->comments()->create(['user_id' => $actor->id, 'body' => trim($body)]);

        activity()->performedOn($task)->causedBy($actor)->event('commented')->log('commented');

        return $comment;
    }
}
