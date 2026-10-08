<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Pure-PHP bucketing of raw mono 16-bit little-endian PCM bytes into
 * normalised peak values for waveform visualisation.
 *
 * No ffmpeg dependency — the byte string is fed in directly, which makes
 * this class trivially unit-testable and lets us swap the producer (e.g.
 * an in-process decoder) without touching the maths.
 */
class PeakGenerator
{
    /**
     * Bucket raw 16-bit signed little-endian mono PCM bytes into peaks.
     *
     * Output is a list of floats in the range [0.0, 1.0] representing the
     * maximum absolute amplitude in each time bucket. If the input has fewer
     * samples than `bucketCount`, the trailing buckets are filled with 0.0
     * so the array length is always exactly `bucketCount`.
     *
     * @return array<int, float>
     */
    public static function fromPcmBytes(string $pcm, int $bucketCount): array
    {
        if ($bucketCount <= 0) {
            return [];
        }

        $byteLength = strlen($pcm);
        $totalSamples = intdiv($byteLength, 2);

        if ($totalSamples === 0) {
            return array_fill(0, $bucketCount, 0.0);
        }

        // unpack('v*', …) returns 1-indexed unsigned 16-bit LE values in
        // [0, 65535]. We convert to signed [-32768, 32767] and re-index.
        $unpacked = unpack('v*', $pcm);
        if ($unpacked === false) {
            return array_fill(0, $bucketCount, 0.0);
        }

        $samples = array_map(
            static fn (int $unsigned): int => $unsigned > 32767 ? $unsigned - 65536 : $unsigned,
            array_values($unpacked),
        );

        $bucketSize = (int) ceil($totalSamples / $bucketCount);
        $peaks = [];

        for ($i = 0; $i < $bucketCount; $i++) {
            $start = $i * $bucketSize;
            $end = min($start + $bucketSize, $totalSamples);

            if ($start >= $totalSamples) {
                $peaks[] = 0.0;

                continue;
            }

            $max = 0;
            for ($j = $start; $j < $end; $j++) {
                $abs = $samples[$j] < 0 ? -$samples[$j] : $samples[$j];
                if ($abs > $max) {
                    $max = $abs;
                }
            }

            $peaks[] = $max / 32768.0;
        }

        return $peaks;
    }
}
