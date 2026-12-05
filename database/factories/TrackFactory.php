<?php

namespace Database\Factories;

use App\Models\Persona;
use App\Models\Track;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Track>
 */
class TrackFactory extends Factory
{
    public function configure(): static
    {
        // The internal provenance: the ACCOUNT that uploaded the
        // track. In production the upload flow sets it; a factory
        // track takes it from its persona's owner so the storage
        // quota of that account includes the track.
        return $this->afterCreating(function (Track $track): void {
            if ($track->uploaded_by === null) {
                $track->forceFill(['uploaded_by' => $track->persona->created_by])->saveQuietly();
            }
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'persona_id' => Persona::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->boolean(40) ? fake()->paragraph() : null,
            'audio_path' => 'tracks/sample.mp3',
            'mime_type' => 'audio/mpeg',
            'size_bytes' => fake()->numberBetween(500_000, 8_000_000),
            'duration_ms' => fake()->numberBetween(30_000, 360_000),
            // A track is PROCESSED by default: the `processed` global
            // scope hides the tracks whose waveform is not ready, so
            // an unprocessed track would be invisible to every
            // query. Use the `processing()` state for the tests
            // that need one.
            'waveform_path' => 'tracks/sample.peaks.json',
            'cover_image_path' => null,
            'is_public' => true,
            'is_downloadable' => true,
            'is_promoted' => false,
            'plays_count' => 0,
            'likes_count' => 0,
            'reposts_count' => 0,
            'comments_count' => 0,
            'tags' => [],
            // The metadata the upload form collects. Eloquent does
            // not read the column defaults back after an INSERT, so
            // the factory has to set them explicitly -- otherwise a
            // freshly created track would report `commentable` as
            // null (and so "closed").
            'artists' => null,
            'primary_genre_id' => null,
            'purchase_url' => null,
            'label_name' => null,
            'release_title' => null,
            'release_date' => null,
            'publisher' => null,
            'composer' => null,
            'isrc' => null,
            'p_line' => null,
            'contains_music' => true,
            'is_explicit' => false,
            'license' => 'all-rights-reserved',
            'scheduled_release_at' => null,
            'offline_listening' => true,
            'feedable' => true,
            'embeddable' => true,
            'api_streamable' => true,
            'commentable' => true,
            'reveal_comments' => true,
            'reveal_stats' => true,
            'clip_start_ms' => null,
            'clip_end_ms' => null,
        ];
    }

    /**
     * Indicate that the comments are closed on the track (the
     * "Allow people to comment on your track" switch in the
     * upload form).
     */
    public function commentsClosed(): static
    {
        return $this->state(fn (): array => [
            'commentable' => false,
        ]);
    }

    /**
     * Indicate that the track is private.
     */
    public function private(): static
    {
        return $this->state(fn (): array => [
            'is_public' => false,
        ]);
    }

    /**
     * Indicate that the track is NOT downloadable.
     * The default is downloadable; this is the opt-OUT
     * factory state for tests that exercise the
     * "Download" entry's absence from the More menu.
     */
    public function notDownloadable(): static
    {
        return $this->state(fn (): array => [
            'is_downloadable' => false,
        ]);
    }

    /**
     * Indicate that the track has already been processed (waveform ready).
     *
     * That is the factory's DEFAULT state -- the method is kept for
     * the tests that spell it out.
     */
    public function processed(): static
    {
        return $this->state(fn (): array => [
            'waveform_path' => 'tracks/sample.peaks.json',
        ]);
    }

    /**
     * Indicate that the track is STILL BEING PROCESSED (no waveform
     * yet).
     *
     * The `processed` global scope hides those tracks from every
     * feed; they show up on the owner's "Processing" page and on
     * the admin's `/admin/processing` page.
     */
    public function processing(): static
    {
        return $this->state(fn (): array => [
            'waveform_path' => null,
            'duration_ms' => null,
        ]);
    }

    /**
     * Indicate that an administrator promoted the track to the
     * front page of the logged-out site.
     */
    public function promoted(): static
    {
        return $this->state(fn (): array => [
            'is_promoted' => true,
        ]);
    }
}
