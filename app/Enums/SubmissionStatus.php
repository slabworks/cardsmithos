<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SubmissionStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Complete = 'complete';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::Complete => 'Complete',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::InProgress => 'blue',
            self::Complete => 'emerald',
            self::Cancelled => 'gray',
        };
    }

    /**
     * Statuses that mean the shop is actively working on the cards.
     */
    public function requiresSignedWaiver(): bool
    {
        return $this === self::InProgress || $this === self::Complete;
    }
}
