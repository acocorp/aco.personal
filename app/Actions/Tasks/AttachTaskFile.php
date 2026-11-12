<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttachTaskFile
{
    /**
     * Keep a file on the task, encrypted on the private disk under the team and the
     * task. The temporary upload is removed, so only the encrypted copy stays.
     */
    public function handle(User $actor, Task $task, UploadedFile $file): TaskAttachment
    {
        $path = sprintf('tasks/%d/%s/%s', $task->team_id, $task->ulid, Str::ulid());
        $name = Str::limit(trim($file->getClientOriginalName()) ?: 'file', 250, '');

        Storage::disk(TaskAttachment::DISK)->put($path, Crypt::encryptString((string) $file->get()));

        $attachment = $task->attachments()->create([
            'user_id' => $actor->id,
            'path' => $path,
            'name' => $name,
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => (int) $file->getSize(),
        ]);

        if (method_exists($file, 'delete')) {
            $file->delete();
        }

        activity()->performedOn($task)->causedBy($actor)->event('attachment_added')->withProperties(['name' => $name])->log('attachment_added');

        return $attachment;
    }
}
