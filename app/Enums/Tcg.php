<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum Tcg: string
{
    use HasOptions;

    case Pokemon = 'pokemon';
    case OnePiece = 'one_piece';
    case Riftbound = 'riftbound';
    case Magic = 'magic';
    case Lorcana = 'lorcana';
    case Gundam = 'gundam';
    case YuGiOh = 'yugioh';
    case Sports = 'sports';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Pokemon => 'Pokémon',
            self::OnePiece => 'One Piece',
            self::Riftbound => 'Riftbound',
            self::Magic => 'Magic: The Gathering',
            self::Lorcana => 'Disney Lorcana',
            self::Gundam => 'Gundam',
            self::YuGiOh => 'Yu-Gi-Oh!',
            self::Sports => 'Sports',
            self::Other => 'Other',
        };
    }
}
