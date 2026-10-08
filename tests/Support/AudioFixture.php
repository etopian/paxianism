<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Generates synthetic WAV files at a given path so audio-processing tests
 * don't have to depend on real recordings or commit binary fixtures.
 *
 * Output is mono, 16-bit signed little-endian PCM at the given sample
 * rate — the same shape ffmpeg produces when we decode uploads for the
 * peaks pipeline. That keeps ProcessTrackAudioTest end-to-end.
 *
 * The waveform is a sine wave at a configurable frequency so that the
 * resulting peak values are analytically known (peak amplitude ≈ 1.0
 * within a few quantization steps), which lets the unit tests assert
 * more than "non-empty output".
 */
class AudioFixture
{
    /**
     * Write a WAV file containing `durationSeconds` of a sine wave.
     *
     * @return string Absolute path of the file that was written.
     */
    public static function sineWav(
        string $absolutePath,
        float $durationSeconds = 1.0,
        int $sampleRate = 8000,
        float $frequencyHz = 440.0,
    ): string {
        if ($durationSeconds <= 0) {
            throw new RuntimeException('durationSeconds must be positive.');
        }

        if ($sampleRate <= 0) {
            throw new RuntimeException('sampleRate must be positive.');
        }

        $sampleCount = (int) round($durationSeconds * $sampleRate);
        $pcm = '';
        for ($i = 0; $i < $sampleCount; $i++) {
            // 16-bit signed range [-32768, 32767]. The -1.0 peak of a sine
            // wave maps to -32767 here (we don't touch -32768 — the
            // asymmetry is invisible at the precision we care about).
            $sample = (int) round(sin(2.0 * M_PI * $frequencyHz * $i / $sampleRate) * 32767);
            $pcm .= pack('v', $sample);
        }

        $dataSize = strlen($pcm);
        $byteRate = $sampleRate * 1 * 2;
        $fileSize = 36 + $dataSize;

        $header = 'RIFF'
            .pack('V', $fileSize)
            .'WAVE'
            .'fmt '
            .pack('V', 16) // PCM fmt chunk size
            .pack('v', 1)  // PCM format (uncompressed)
            .pack('v', 1)  // mono
            .pack('V', $sampleRate)
            .pack('V', $byteRate)
            .pack('v', 2)  // block align
            .pack('v', 16) // bits per sample
            .'data'
            .pack('V', $dataSize);

        if (file_put_contents($absolutePath, $header.$pcm) === false) {
            throw new RuntimeException("Failed to write WAV to {$absolutePath}");
        }

        return $absolutePath;
    }
}
