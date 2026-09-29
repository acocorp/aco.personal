<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * A file on a task: an exam, a report, a photo. It may hold health details, so it
 * is kept encrypted on the private disk and only leaves through the download
 * route, which checks the task's policy. Always reached through its task.
 *
 * @property int $id
 * @property string $ulid
 * @property int $task_id
 * @property int|null $user_id
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'path', 'name', 'mime', 'size'])]
class TaskAttachment extends Model
{
    use HasUlids;

    public const DISK = 'task_files';

    /** In kilobytes, for validation; nginx takes up to 10 MB per request. */
    public const MAX_KB = 10240;

    /** Pictures, PDFs and office documents; nothing a browser would run. */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'ods', 'txt', 'csv'];

    protected static function booted(): void
    {
        static::deleting(function (TaskAttachment $attachment) {
            Storage::disk(self::DISK)->delete($attachment->path);
        });
    }

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The file as it was sent.
     */
    public function contents(): string
    {
        return Crypt::decryptString((string) Storage::disk(self::DISK)->get($this->path));
    }

    /**
     * "2.4 MB", "830 KB".
     */
    public function sizeLabel(): string
    {
        return $this->size >= 1024 * 1024
            ? number_format($this->size / 1024 / 1024, 1, ',', '.').' MB'
            : max(1, (int) round($this->size / 1024)).' KB';
    }
}
