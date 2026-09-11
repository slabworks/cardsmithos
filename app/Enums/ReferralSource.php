<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ReferralSource: string
{
    use HasOptions;

    case Instagram = 'instagram';
    case TikTok = 'tiktok';
    case Facebook = 'facebook';
    case YouTube = 'youtube';
    case XTwitter = 'x_twitter';
    case Discord = 'discord';
    case Email = 'email';
    case Website = 'website';
    case Directory = 'directory';
    case InPerson = 'in_person';
    case Referral = 'referral';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::Facebook => 'Facebook',
            self::YouTube => 'YouTube',
            self::XTwitter => 'X / Twitter',
            self::Discord => 'Discord',
            self::Email => 'Email',
            self::Website => 'Website',
            self::Directory => 'CardsmithOS Directory',
            self::InPerson => 'In Person',
            self::Referral => 'Word of Mouth',
            self::Other => 'Other',
        };
    }
}
