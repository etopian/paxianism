<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Format byte counts as human-readable strings (e.g. 50 MB, 2 MB, 800 KB).
 *
 * Used by the upload form to display the configured size limits without
 * committing to a specific copy string.
 */
class HumanFileSize
{
    public static function forHumans(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);
        $value = $bytes / (1024 ** $power);

        // Drop trailing zeros from whole-number values for readability.
        $formatted = $value === (int) $value
            ? (string) (int) $value
            : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        return $formatted.' '.$units[$power];
    }
}
