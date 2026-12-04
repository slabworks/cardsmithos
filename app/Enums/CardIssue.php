<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CardIssue: string
{
    use HasOptions;

    case EdgeLifts = 'edge_lifts';
    case Whitening = 'whitening';
    case Dents = 'dents';
    case Warping = 'warping';
    case Creases = 'creases';
    case CornerDamage = 'corner_damage';
    case SurfaceScratches = 'surface_scratches';
    case Delamination = 'delamination';
    case Staining = 'staining';
    case Dirt = 'dirt';
    case WaterDamage = 'water_damage';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EdgeLifts => 'Edge lifts',
            self::Whitening => 'Whitening',
            self::Dents => 'Dents / impressions',
            self::Warping => 'Warping / curling',
            self::Creases => 'Creases / folds',
            self::CornerDamage => 'Corner damage',
            self::SurfaceScratches => 'Surface scratches / scuffs',
            self::Delamination => 'Delamination / peeling layers',
            self::Staining => 'Staining / residue',
            self::Dirt => 'Dirt',
            self::WaterDamage => 'Water damage',
            self::Other => 'Other issue',
        };
    }
}
