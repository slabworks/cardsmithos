<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CardStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Repaired = 'repaired';
    case Failed = 'failed';
    case Complete = 'complete';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::Repaired => 'Repaired',
            self::Failed => 'Failed',
            self::Complete => 'Complete',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::InProgress => 'blue',
            self::Repaired => 'emerald',
            self::Failed => 'red',
            self::Complete => 'emerald',
        };
    }

    /**
     * Any status beyond Pending means work has started on the card.
     */
    public function requiresSignedWaiver(): bool
    {
        return $this !== self::Pending;
    }
}
