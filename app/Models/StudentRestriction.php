<?php

namespace App\Models;

use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A muscle or muscle group the student must avoid or train with caution.
 * target_name is a snapshot, so the restriction stays readable if the gym API changes.
 *
 * Always reached through its student, which carries the team scope and policy.
 *
 * @property int $id
 * @property int $student_id
 * @property RestrictionTarget $target_type
 * @property string $target_slug
 * @property string $target_name
 * @property RestrictionSeverity $severity
 * @property string|null $note
 */
#[Fillable(['target_type', 'target_slug', 'target_name', 'severity', 'note'])]
class StudentRestriction extends Model
{
    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected function casts(): array
    {
        return [
            'target_type' => RestrictionTarget::class,
            'severity' => RestrictionSeverity::class,
        ];
    }
}
