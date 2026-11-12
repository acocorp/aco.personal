<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The only way a task's file leaves the server: decrypted for someone who can see
 * the task, always as a download (never rendered by the browser), and not cached.
 */
class TaskAttachmentController
{
    public function __invoke(string $currentTeam, Task $task, TaskAttachment $attachment): Response
    {
        Gate::authorize('view', $task);
        abort_unless($attachment->task_id === $task->id, 404);

        return response($attachment->contents(), 200, [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $attachment->name, Str::ascii($attachment->name) ?: 'file'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
