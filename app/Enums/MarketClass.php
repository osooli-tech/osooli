<?php

declare(strict_types=1);

namespace App\Enums;

/** How the Ministry of Justice classes a sold property. */
enum MarketClass: string
{
    case Residential = 'سكني';
    case Commercial = 'تجاري';
    case Agricultural = 'زراعي';

    /** The class a parcel is compared under, from its deed class; residential by default. */
    public static function forDeedClass(?string $deedClass): self
    {
        return match ($deedClass) {
            DeedClass::Agricultural->value => self::Agricultural,
            DeedClass::Industrial->value => self::Commercial,
            default => self::Residential,
        };
    }
}
