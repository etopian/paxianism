<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The licensing a track can be published under.
 *
 * "All rights reserved" is the default: the artist keeps every
 * right and asks other creators not to reuse the material. The
 * Creative Commons licences each give up a different set of
 * exclusive rights.
 *
 * @see https://creativecommons.org/share-your-work/cclicenses/
 */
enum TrackLicense: string
{
    case AllRightsReserved = 'all-rights-reserved';
    case CcBy = 'cc-by';
    case CcBySa = 'cc-by-sa';
    case CcByNc = 'cc-by-nc';
    case CcByNd = 'cc-by-nd';
    case CcByNcSa = 'cc-by-nc-sa';
    case CcByNcNd = 'cc-by-nc-nd';
    case Cc0 = 'cc0';

    /**
     * The human-readable name shown in the form.
     */
    public function label(): string
    {
        return match ($this) {
            self::AllRightsReserved => __('All rights reserved'),
            self::CcBy => __('Creative Commons — Attribution'),
            self::CcBySa => __('Creative Commons — Attribution-ShareAlike'),
            self::CcByNc => __('Creative Commons — Attribution-NonCommercial'),
            self::CcByNd => __('Creative Commons — Attribution-NoDerivatives'),
            self::CcByNcSa => __('Creative Commons — Attribution-NonCommercial-ShareAlike'),
            self::CcByNcNd => __('Creative Commons — Attribution-NonCommercial-NoDerivatives'),
            self::Cc0 => __('Creative Commons — Public Domain (CC0)'),
        };
    }

    /**
     * The one-line explanation shown under the option.
     */
    public function description(): string
    {
        return match ($this) {
            self::AllRightsReserved => __('By choosing All Rights Reserved, you ask that other creators not use your material. Copyright is automatically granted to you when you begin creating your work.'),
            self::CcBy => __('Others may use your work, including commercially, as long as they credit you.'),
            self::CcBySa => __('Others may use and adapt your work commercially, as long as they credit you and license their version under the same terms.'),
            self::CcByNc => __('Others may use and adapt your work, but only for non-commercial purposes, and they must credit you.'),
            self::CcByNd => __('Others may use your work commercially, but they may not adapt it, and they must credit you.'),
            self::CcByNcSa => __('Others may use and adapt your work for non-commercial purposes, as long as they credit you and license their version under the same terms.'),
            self::CcByNcNd => __('Others may use your work for non-commercial purposes without adapting it, as long as they credit you.'),
            self::Cc0 => __('You waive every right to your work: anyone may use it, including commercially, without asking or crediting you.'),
        };
    }

    /**
     * The Creative Commons licences (everything but "All rights
     * reserved").
     *
     * @return array<int, self>
     */
    public static function creativeCommons(): array
    {
        return [
            self::CcBy,
            self::CcBySa,
            self::CcByNc,
            self::CcByNd,
            self::CcByNcSa,
            self::CcByNcNd,
            self::Cc0,
        ];
    }

    /**
     * Whether this licence lets other people reuse the track.
     */
    public function isCreativeCommons(): bool
    {
        return $this !== self::AllRightsReserved;
    }

    /**
     * The options offered by the licensing section of the form.
     *
     * @return array<int, self>
     */
    public static function options(): array
    {
        return [
            self::AllRightsReserved,
            ...self::creativeCommons(),
        ];
    }
}
