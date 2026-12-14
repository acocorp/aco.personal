<?php

namespace App\Models;

use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $client_id
 * @property RestrictionTarget $target_type
 * @property string $target_slug
 * @property string $target_name
 * @property RestrictionSeverity $severity
 * @property string|null $note
 */
#[Fillable(['target_type', 'target_slug', 'target_name', 'severity', 'note'])]
class ClientRestriction extends Model
{
    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    protected function casts(): array
    {
        return [
            'target_type' => RestrictionTarget::class,
            'severity' => RestrictionSeverity::class,
        ];
    }
}
