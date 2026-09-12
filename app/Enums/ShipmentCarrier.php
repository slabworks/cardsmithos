<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ShipmentCarrier: string
{
    use HasOptions;

    case CanadaPost = 'canada_post';
    case Purolator = 'purolator';
    case Canpar = 'canpar';
    case Intelcom = 'intelcom';
    case Ups = 'ups';
    case Fedex = 'fedex';
    case Dhl = 'dhl';
    case Usps = 'usps';
    case Gls = 'gls';
    case Dpd = 'dpd';
    case RoyalMail = 'royal_mail';
    case LaPoste = 'la_poste';
    case DeutschePost = 'deutsche_post';
    case Postnl = 'postnl';
    case Evri = 'evri';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CanadaPost => 'Canada Post',
            self::Purolator => 'Purolator',
            self::Canpar => 'Canpar',
            self::Intelcom => 'Intelcom',
            self::Ups => 'UPS',
            self::Fedex => 'FedEx',
            self::Dhl => 'DHL',
            self::Usps => 'USPS',
            self::Gls => 'GLS',
            self::Dpd => 'DPD',
            self::RoyalMail => 'Royal Mail',
            self::LaPoste => 'La Poste',
            self::DeutschePost => 'Deutsche Post',
            self::Postnl => 'PostNL',
            self::Evri => 'Evri',
            self::Other => 'Other',
        };
    }
}
