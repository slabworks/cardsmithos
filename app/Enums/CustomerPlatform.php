<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CustomerPlatform: string
{
    use HasOptions;

    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case XTwitter = 'x_twitter';
    case Discord = 'discord';
    case Email = 'email';
    case Website = 'website';
    case InPerson = 'in_person';
    case Referral = 'referral';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::XTwitter => 'X / Twitter',
            self::Discord => 'Discord',
            self::Email => 'Email',
            self::Website => 'Website',
            self::InPerson => 'In Person',
            self::Referral => 'Referral',
            self::Other => 'Other',
        };
    }
}
