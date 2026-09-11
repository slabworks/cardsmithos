<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ShipmentDirection: string
{
    use HasOptions;

    case Inbound = 'inbound';
    case Outbound = 'outbound';

    public function label(): string
    {
        return match ($this) {
            self::Inbound => 'Inbound',
            self::Outbound => 'Outbound',
        };
    }
}
