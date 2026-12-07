<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The audience map.
 *
 * A world map with the countries the listeners were in picked out.
 * The map itself is a static SVG (the Natural Earth country outlines,
 * public domain) that ships with the project; this class reads it and
 * marks the countries that have plays.
 *
 * The marking is by LEVEL: the share of the busiest country decides
 * whether a country is faintly or strongly tinted, so a listener in a
 * country with three plays does not look like a listener in the
 * country with three hundred.
 */
final class AudienceMap
{
    /**
     * The map that ships with the project.
     */
    public const MAP_FILE = 'images/world-map.svg';

    /**
     * The rendered map, read once.
     */
    private ?string $svg = null;

    public function __construct(private readonly ?string $path = null) {}

    /**
     * The map with the countries marked.
     *
     * @param  list<array{code: string, name: string, plays: int}>  $countries
     */
    public function svg(array $countries): string
    {
        $svg = $this->base();

        if ($svg === '') {
            return '';
        }

        $plays = [];

        foreach ($countries as $country) {
            $plays[strtoupper($country['code'])] = $country['plays'];
        }

        $max = $plays === [] ? 0 : max($plays);

        foreach ($plays as $code => $count) {
            $level = $this->level($count, $max);
            $svg = $this->mark($svg, $code, $level, $count);
        }

        return $svg;
    }

    /**
     * The untouched map.
     */
    private function base(): string
    {
        if ($this->svg !== null) {
            return $this->svg;
        }

        $path = $this->path ?? resource_path(self::MAP_FILE);

        if (! is_file($path)) {
            return $this->svg = '';
        }

        $contents = @file_get_contents($path);

        return $this->svg = (is_string($contents) ? $contents : '');
    }

    /**
     * Mark one country.
     */
    private function mark(string $svg, string $code, int $level, int $plays): string
    {
        $needle = '<path id="'.$code.'"';

        if (! str_contains($svg, $needle)) {
            return $svg;
        }

        $replacement = '<path id="'.$code.'" class="audience-map__country audience-map__country--level-'.$level.'"'
            .' data-level="'.$level.'" data-plays="'.$plays.'"';

        return str_replace($needle, $replacement, $svg);
    }

    /**
     * The level of a country: 1 (faint), 2 (medium) or 3 (strong).
     */
    private function level(int $plays, int $max): int
    {
        if ($max <= 0 || $plays <= 0) {
            return 1;
        }

        $share = $plays / $max;

        if ($share >= 0.66) {
            return 3;
        }

        return $share >= 0.25 ? 2 : 1;
    }
}
