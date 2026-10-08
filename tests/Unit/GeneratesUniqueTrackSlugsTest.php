<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Standalone coverage for the slug generation concern. The slug generator is
 * the only piece of Track behaviour worth testing without a full DB
 * round-trip; the rest is covered by `tests/Feature/Music/TrackTest`.
 */
class GeneratesUniqueTrackSlugsTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_default_slug_from_title(): void
    {
        $track = Track::factory()->create(['title' => 'My First Beat']);

        $this->assertSame('my-first-beat', $track->slug);
    }

    public function test_appends_numeric_suffix_on_collision(): void
    {
        Track::factory()->create(['title' => 'Untitled']);
        $second = Track::factory()->create(['title' => 'Untitled']);
        $third = Track::factory()->create(['title' => 'Untitled']);

        $this->assertSame('untitled', Track::orderBy('id')->first()->slug);
        $this->assertSame('untitled-1', $second->slug);
        $this->assertSame('untitled-2', $third->slug);
    }

    public function test_respects_explicit_slug(): void
    {
        $track = Track::factory()->create([
            'title' => 'Whatever',
            'slug' => 'custom-handle',
        ]);

        $this->assertSame('custom-handle', $track->slug);
    }

    public function test_falls_back_to_track_when_title_slugifies_to_empty(): void
    {
        $track = Track::factory()->create(['title' => '🦀']);

        $this->assertSame('track', $track->slug);
    }

    public function test_collision_with_explicit_high_number_does_not_clash(): void
    {
        // Existing slugs already include a high-suffix collision so the
        // generator must find the next available index, not just append -1.
        Track::factory()->create(['title' => 'A', 'slug' => 'a']);
        Track::factory()->create(['title' => 'A', 'slug' => 'a-1']);
        Track::factory()->create(['title' => 'A', 'slug' => 'a-7']);

        $next = Track::factory()->create(['title' => 'A']);

        $this->assertSame('a-8', $next->slug);
    }
}
