<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CustomerCardStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case OnHold = 'on_hold';
    case NeedsDiscussion = 'needs_discussion';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::OnHold => 'On Hold',
            self::NeedsDiscussion => 'Needs Discussion',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::InProgress => 'blue',
            self::Completed => 'emerald',
            self::OnHold => 'violet',
            self::NeedsDiscussion => 'red',
        };
    }

    /**
     * Seed a customer-facing status from the shop's internal card status.
     */
    public static function fromCardStatus(CardStatus $status): self
    {
        return match ($status) {
            CardStatus::Pending => self::Pending,
            CardStatus::InProgress => self::InProgress,
            CardStatus::Repaired, CardStatus::Complete => self::Completed,
            CardStatus::Failed => self::NeedsDiscussion,
        };
    }
}
