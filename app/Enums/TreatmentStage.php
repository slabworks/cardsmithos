<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TreatmentStage: string
{
    use HasOptions;

    case Humidifying = 'humidifying';
    case HydroPump = 'hydro_pump';
    case ColdPress = 'cold_press';
    case HeatPress = 'heat_press';
    case Technique = 'technique';
    case Resting = 'resting';

    public function label(): string
    {
        return match ($this) {
            self::Humidifying => 'Humidifying',
            self::HydroPump => 'Hydro Pump',
            self::ColdPress => 'Cold Press',
            self::HeatPress => 'Heat Press',
            self::Technique => 'Technique',
            self::Resting => 'Resting',
        };
    }
}
