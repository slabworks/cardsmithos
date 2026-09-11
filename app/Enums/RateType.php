<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum RateType: string
{
    use HasOptions;

    case Hourly = 'hourly';
    case Flat = 'flat';

    public function label(): string
    {
        return match ($this) {
            self::Hourly => 'Hourly',
            self::Flat => 'Flat rate',
        };
    }
}
