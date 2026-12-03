<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/**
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

    public const MAX_KB = 10240;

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

    public function contents(): string
    {
        return Crypt::decryptString((string) Storage::disk(self::DISK)->get($this->path));
    }

    public function sizeLabel(): string
    {
        return Number::fileSize($this->size, maxPrecision: 1);
    }
}
