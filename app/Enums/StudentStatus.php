<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    /** Sent the sign-up link and has not filled it in yet; becomes Active when they do. */
    case Invited = 'invited';

    /**
     * The statuses the personal sets on the edit form. Invited is only ever set by
     * sending the sign-up link, and left by the student completing it.
     *
     * @return list<self>
     */
    public static function editable(): array
    {
        return [self::Active, self::Inactive];
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
            self::Invited => __('Awaiting sign-up'),
        };
    }

    /**
     * Tone of the status badge (components/aco/badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'neutral',
            self::Invited => 'warning',
        };
    }
}
