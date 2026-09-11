<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentMethod: string
{
    use HasOptions;

    case ETransfer = 'e_transfer';
    case Venmo = 'venmo';
    case CashApp = 'cash_app';
    case Zelle = 'zelle';
    case Cash = 'cash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ETransfer => 'E-transfer',
            self::Venmo => 'Venmo',
            self::CashApp => 'Cash App',
            self::Zelle => 'Zelle',
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::BankTransfer => 'Bank transfer',
            self::Check => 'Check',
            self::Other => 'Other',
        };
    }
}
