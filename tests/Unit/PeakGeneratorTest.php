<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PeakGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PeakGeneratorTest extends TestCase
{
    #[Test]
    public function buckets_count_matches_request(): void
    {
        // 16000 samples = 1 second at 8 kHz mono, ask for 512 buckets.
        $pcm = $this->pcmSine(sampleCount: 16000, frequencyHz: 1.0);

        $peaks = PeakGenerator::fromPcmBytes($pcm, 512);

        $this->assertCount(512, $peaks);
    }

    #[Test]
    public function peak_value_is_max_abs_in_bucket(): void
    {
        // 8000 samples split into 4 buckets of 2000. Set the bucket-1
        // maximum to exactly -16384 (half scale) and verify peak[1] is
        // 0.5 within floating-point tolerance.
        $samples = array_fill(0, 8000, 0);
        for ($i = 2000; $i < 4000; $i++) {
            $samples[$i] = -16384;
        }

        $pcm = $this->pcmFromSignedSamples($samples);
        $peaks = PeakGenerator::fromPcmBytes($pcm, 4);

        $this->assertEqualsWithDelta(0.0, $peaks[0], 0.001);
        $this->assertEqualsWithDelta(0.5, $peaks[1], 0.001);
        $this->assertEqualsWithDelta(0.0, $peaks[2], 0.001);
        $this->assertEqualsWithDelta(0.0, $peaks[3], 0.001);
    }

    #[Test]
    public function handles_short_input(): void
    {
        // 100 samples, ask for 512 buckets. We expect 512 results, with
        // the trailing buckets filled with 0.0 (no underflow / exception).
        $pcm = $this->pcmSine(sampleCount: 100, frequencyHz: 1.0);

        $peaks = PeakGenerator::fromPcmBytes($pcm, 512);

        $this->assertCount(512, $peaks);

        // bucketSize = ceil(100/512) = 1, so the first 100 buckets each
        // contain one sample. The remaining 412 are zero. At least one
        // of the populated buckets must be > 0 (the sine wave isn't all
        // zeros), and the trailing buckets must all be exactly zero.
        $firstHundred = array_slice($peaks, 0, 100);
        $this->assertGreaterThan(0.0, max($firstHundred));

        foreach (array_slice($peaks, 100) as $peak) {
            $this->assertSame(0.0, $peak);
        }
    }

    #[Test]
    public function handles_silent_input(): void
    {
        $pcm = $this->pcmFromSignedSamples(array_fill(0, 8000, 0));

        $peaks = PeakGenerator::fromPcmBytes($pcm, 512);

        $this->assertCount(512, $peaks);
        foreach ($peaks as $peak) {
            $this->assertSame(0.0, $peak);
        }
    }

    #[Test]
    public function handles_empty_input(): void
    {
        $peaks = PeakGenerator::fromPcmBytes('', 512);

        $this->assertCount(512, $peaks);
        foreach ($peaks as $peak) {
            $this->assertSame(0.0, $peak);
        }
    }

    #[Test]
    public function handles_odd_byte_input(): void
    {
        // A trailing single byte would form a half-sample. The helper
        // should ignore it, not error out.
        $pcm = $this->pcmSine(sampleCount: 100, frequencyHz: 1.0)."\x00";

        $peaks = PeakGenerator::fromPcmBytes($pcm, 8);

        $this->assertCount(8, $peaks);
    }

    #[Test]
    public function returns_empty_array_when_bucket_count_is_zero(): void
    {
        $pcm = $this->pcmSine(sampleCount: 1000, frequencyHz: 1.0);

        $this->assertSame([], PeakGenerator::fromPcmBytes($pcm, 0));
        $this->assertSame([], PeakGenerator::fromPcmBytes($pcm, -5));
    }

    /**
     * Build raw 16-bit signed LE PCM bytes from a sine wave.
     *
     * @return string Raw bytes (2 × sampleCount long).
     */
    private function pcmSine(int $sampleCount, float $frequencyHz): string
    {
        $samples = [];
        for ($i = 0; $i < $sampleCount; $i++) {
            $samples[] = (int) round(sin(2.0 * M_PI * $frequencyHz * $i / max(1, $sampleCount)) * 32767);
        }

        return $this->pcmFromSignedSamples($samples);
    }

    /**
     * Encode an array of signed 16-bit samples as raw little-endian PCM
     * bytes, mirroring what ffmpeg produces when called with `-f s16le`.
     *
     * @param  array<int, int>  $samples
     */
    private function pcmFromSignedSamples(array $samples): string
    {
        $bytes = '';
        foreach ($samples as $s) {
            // Clamp to the legal signed-16 range to avoid `pack` complaining
            // on extreme inputs.
            $s = max(-32768, min(32767, $s));
            $bytes .= pack('v', $s < 0 ? $s + 65536 : $s);
        }

        return $bytes;
    }
}
