<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What kind of identity a persona is.
 *
 * The type is descriptive: it is shown on the persona's profile and
 * in the switcher, and it never changes what a persona may do. It
 * exists so a band, a label or a collective reads as what it is
 * rather than as a solo artist.
 *
 * The `value` of every case is what the `personas.type` column
 * stores.
 */
enum PersonaType: string
{
    case Artist = 'artist';
    case Band = 'band';
    case Producer = 'producer';
    case Label = 'label';
    case Collective = 'collective';
    case Other = 'other';

    /**
     * Display label for the type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Artist => 'Solo artist',
            self::Band => 'Band',
            self::Producer => 'Producer',
            self::Label => 'Record label',
            self::Collective => 'Collective',
            self::Other => 'Other',
        };
    }
}
