<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Free-text observation about a student. The body may hold health details,
 * so it is encrypted at rest.
 *
 * Always reached through its student, which carries the team scope and policy.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $author_id
 * @property string $body
 */
#[Fillable(['author_id', 'body'])]
class StudentNote extends Model
{
    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
        ];
    }
}
