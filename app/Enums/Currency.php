<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Currency: string
{
    use HasOptions;

    case Usd = 'USD';
    case Cad = 'CAD';
    case Eur = 'EUR';

    public function label(): string
    {
        return match ($this) {
            self::Usd => 'US Dollar (USD)',
            self::Cad => 'Canadian Dollar (CAD)',
            self::Eur => 'Euro (EUR)',
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Usd, self::Cad => '$',
            self::Eur => '€',
        };
    }
}
