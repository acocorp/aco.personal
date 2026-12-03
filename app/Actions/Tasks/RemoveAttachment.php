<?php

namespace App\Actions\Tasks;

use App\Models\TaskAttachment;
use App\Models\User;

class RemoveAttachment
{
    public function handle(User $actor, TaskAttachment $attachment): void
    {
        $task = $attachment->task;
        $name = $attachment->name;

        $attachment->delete();

        activity()->performedOn($task)->causedBy($actor)->event('attachment_removed')->withProperties(['name' => $name])->log('attachment_removed');
    }
}
