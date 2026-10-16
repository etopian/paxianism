<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Compact display of large integer counts
 * for use in stat readouts (track plays,
 * user followers, etc.).
 *
 * Examples:
 *   0            -> "0"
 *   42           -> "42"
 *   999          -> "999"
 *   1_000        -> "1K"
 *   1_500        -> "1.5K"
 *   19_850       -> "19.9K"
 *   221_991      -> "222K"
 *   1_234_567    -> "1.2M"
 *   71_360       -> "71.4K"
 *   1_000_000    -> "1M"
 *   12_345_678   -> "12.3M"
 *   1_000_000_000 -> "1B"
 *
 * The threshold for switching to a
 * compact form is 1_000 -- anything
 * below that is shown verbatim so the
 * sidebar doesn't round "12" to
 * something silly. Decimals are kept
 * to one place and the trailing
 * ".0" is dropped ("1.0K" -> "1K").
 *
 * Negative numbers are passed through
 * with the same suffix logic so a
 * future "−3 likes" stays visually
 * consistent.
 */
final class NumberFormatter
{
    public static function short(int $value): string
    {
        $abs = abs($value);
        $sign = $value < 0 ? '-' : '';

        if ($abs < 1_000) {
            return $sign.$abs;
        }

        if ($abs < 1_000_000) {
            $compact = self::compact($abs / 1_000, 1);

            return $sign.$compact.'K';
        }

        if ($abs < 1_000_000_000) {
            $compact = self::compact($abs / 1_000_000, 1);

            return $sign.$compact.'M';
        }

        $compact = self::compact($abs / 1_000_000_000, 1);

        return $sign.$compact.'B';
    }

    /**
     * Round to N decimal places and strip
     * the trailing ".0" so we never print
     * "1.0K".
     */
    private static function compact(float $value, int $decimals): string
    {
        $rounded = round($value, $decimals);
        // (string) cast of a whole float
        // can yield "1" not "1.0", but
        // rounding a value that's e.g.
        // 1.04 to 1 decimal can give
        // 1.0 which stringifies as "1".
        // Be explicit:
        $formatted = number_format($rounded, $decimals, '.', '');

        if (str_ends_with($formatted, '.0')) {
            $formatted = substr($formatted, 0, -2);
        }

        return $formatted;
    }
}
