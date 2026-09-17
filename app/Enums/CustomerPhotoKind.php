<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CustomerPhotoKind: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Issue = 'issue';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::Issue => 'Issue',
        };
    }
}
