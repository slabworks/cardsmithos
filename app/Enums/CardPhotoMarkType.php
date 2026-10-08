<?php

namespace App\Enums;

enum CardPhotoMarkType: string
{
    case Circle = 'circle';
    case Arrow = 'arrow';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Circle => 'Circle',
            self::Arrow => 'Arrow',
            self::Text => 'Text',
        };
    }
}
