<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateTrack;
use App\Models\Track;
use App\Models\User;
use App\Support\CoverThumbs;
use App\Support\StorageUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The cover THUMBNAIL feature.
 *
 * Every cover now gets a SQUARE 512x512 derivative generated at
 * write time (`App\Support\CoverThumbs`), and the small consumers
 * (the 64px preview in the edit modal, the track cards) read it
 * through `Track::coverThumbUrl()` -- falling back to the full
 * cover when the derivative is missing. This pins the data layer
 * and the write paths (update: new cover / remove cover / replace
 * cover).
 */
final class CoverThumbsTest extends TestCase
{
    use RefreshDatabase;

    public function test_path_for_cover_derives_the_thumb_path_next_to_the_cover(): void
    {
        $this->assertSame(
            'covers/thumbs/abc123.jpg',
            CoverThumbs::pathForCover('covers/abc123.jpg'),
        );
        $this->assertSame(
            'covers/thumbs/abc123.jpg',
            CoverThumbs::pathForCover('covers/abc123.png'),
            'the derivative is always a JPEG, whatever the source format',
        );
    }

    /**
     * The LARGE variant is the lightbox's picture: its own
     * directory, its own size (1024x1024), the same basename.
     */
    public function test_path_for_cover_derives_the_large_variant_path(): void
    {
        $this->assertSame(
            'covers/large/abc123.jpg',
            CoverThumbs::largePathForCover('covers/abc123.jpg'),
        );
        $this->assertSame(
            'covers/large/abc123.jpg',
            CoverThumbs::largePathForCover('covers/abc123.png'),
            'the variant is always a JPEG, whatever the source format',
        );
        $this->assertNull(CoverThumbs::largePathForCover(null));
    }

    public function test_the_large_variant_is_the_square_1024_variant(): void
    {
        Storage::fake('public');

        $box = (int) config('media.cover_large.output_width');
        $this->assertSame(1024, $box);

        $coverPath = UploadedFile::fake()->image('cover.jpg', 1600, 1600)->store('covers', 'public');
        $largePath = CoverThumbs::generateLarge($coverPath);

        $this->assertNotNull($largePath);
        $this->assertSame('covers/large/'.pathinfo($coverPath, PATHINFO_FILENAME).'.jpg', $largePath);
        Storage::disk('public')->assertExists($largePath);
        $this->assertSame([$box, $box], $this->thumbDimensions($largePath));

        // A landscape cover is cropped to a square, exactly like
        // the thumbnail.
        $landscape = UploadedFile::fake()->image('landscape.jpg', 1024, 512)->store('covers', 'public');
        $landscapeLarge = CoverThumbs::generateLarge($landscape);
        $this->assertNotNull($landscapeLarge);
        $this->assertSame([$box, $box], $this->thumbDimensions($landscapeLarge));
    }

    public function test_generate_large_returns_null_when_the_cover_is_missing(): void
    {
        Storage::fake('public');

        $this->assertNull(CoverThumbs::generateLarge('covers/does-not-exist.jpg'));
    }

    public function test_cover_large_url_falls_back_to_the_full_cover(): void
    {
        Storage::fake('public');

        $track = Track::factory()->for(PersonaTest::personaOf(User::factory()->create()))->create([
            'cover_image_path' => 'covers/fallback.jpg',
        ]);

        $this->assertSame(
            StorageUrl::public('covers/fallback.jpg'),
            $track->coverLargeUrl(),
            'without a large variant the URL must be the full cover, never a broken image',
        );

        $track->forceFill(['cover_large_path' => 'covers/large/fallback.jpg'])->save();

        $this->assertStringContainsString('covers/large/fallback.jpg', (string) $track->coverLargeUrl());

        $track->forceFill(['cover_image_path' => null, 'cover_large_path' => null])->save();

        $this->assertNull($track->coverLargeUrl(), 'no cover at all means no URL, not a broken one');
    }

    public function test_generate_writes_a_smaller_derivative_of_the_cover(): void
    {
        Storage::fake('public');

        $coverPath = UploadedFile::fake()->image('cover.jpg', 1600, 1600)->store('covers', 'public');

        $thumbPath = CoverThumbs::generate($coverPath);

        $this->assertNotNull($thumbPath);
        $this->assertSame('covers/thumbs/'.pathinfo($coverPath, PATHINFO_FILENAME).'.jpg', $thumbPath);
        Storage::disk('public')->assertExists($thumbPath);

        // The derivative must actually be SMALLER than the source
        // (that is the point of a thumbnail).
        $this->assertLessThan(
            (int) Storage::disk('public')->size($coverPath),
            (int) Storage::disk('public')->size($thumbPath),
        );
    }

    /**
     * The thumbnail is the SQUARE 512x512 variant.
     *
     * Every artwork surface is a square (the track card's cover,
     * the playlist row, the community card), so the thumb is a
     * square too: the artwork is scaled to FILL the box and
     * cropped from the center. A thumb that kept the source's
     * aspect ratio ("512x*") would be cropped again on the
     * screen -- or stretched -- inside the square frame.
     */
    public function test_the_thumb_is_the_square_512_variant(): void
    {
        Storage::fake('public');

        $box = (int) config('media.cover_thumb.output_width');
        $this->assertSame(512, $box);

        // A landscape cover is cropped to a square.
        $landscape = UploadedFile::fake()->image('landscape.jpg', 1024, 512)->store('covers', 'public');
        $landscapeThumb = CoverThumbs::generate($landscape);
        $this->assertNotNull($landscapeThumb);
        $this->assertSame([$box, $box], $this->thumbDimensions($landscapeThumb));

        // A square 1600x1600 source lands at exactly 512x512.
        $square = UploadedFile::fake()->image('square.jpg', 1600, 1600)->store('covers', 'public');
        $squareThumb = CoverThumbs::generate($square);
        $this->assertNotNull($squareThumb);
        $this->assertSame([$box, $box], $this->thumbDimensions($squareThumb));

        // A source SMALLER than the box is scaled up to the square
        // too: the thumb is always the 512x512 variant.
        $small = UploadedFile::fake()->image('small.jpg', 200, 120)->store('covers', 'public');
        $smallThumb = CoverThumbs::generate($small);
        $this->assertNotNull($smallThumb);
        $this->assertSame([$box, $box], $this->thumbDimensions($smallThumb));
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function thumbDimensions(string $path): array
    {
        $bytes = (string) Storage::disk('public')->get($path);

        $size = getimagesizefromstring($bytes);
        $this->assertNotFalse($size, 'the thumbnail must be a decodable image');

        return [(int) $size[0], (int) $size[1]];
    }

    public function test_generate_returns_null_when_the_cover_is_missing(): void
    {
        Storage::fake('public');

        $this->assertNull(CoverThumbs::generate('covers/does-not-exist.jpg'));
    }

    public function test_cover_thumb_url_falls_back_to_the_full_cover(): void
    {
        Storage::fake('public');

        $track = Track::factory()->for(PersonaTest::personaOf(User::factory()->create()))->create([
            'cover_image_path' => 'covers/fallback.jpg',
        ]);

        $this->assertSame(
            StorageUrl::public('covers/fallback.jpg'),
            $track->coverThumbUrl(),
            'without a derivative the URL must be the full cover, never a broken image',
        );

        $track->forceFill(['cover_thumb_path' => 'covers/thumbs/fallback.jpg'])->save();

        $this->assertStringContainsString('covers/thumbs/fallback.jpg', (string) $track->coverThumbUrl());

        $track->forceFill(['cover_image_path' => null, 'cover_thumb_path' => null])->save();

        $this->assertNull($track->coverThumbUrl(), 'no cover at all means no URL, not a broken one');
    }

    public function test_updating_with_a_new_cover_generates_a_thumb(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => null,
        ]);

        $this->actingAs($owner);

        (new UpdateTrack)->update($track, $this->editData($track), cover: UploadedFile::fake()->image('new-cover.jpg', 900, 900));

        $track = $track->fresh();

        $this->assertNotNull($track->cover_image_path);
        $this->assertNotNull($track->cover_thumb_path, 'a new cover must come with a generated thumbnail');
        $this->assertSame(
            CoverThumbs::pathForCover((string) $track->cover_image_path),
            $track->cover_thumb_path,
        );
        Storage::disk('public')->assertExists((string) $track->cover_thumb_path);

        $this->assertNotNull($track->cover_large_path, 'a new cover must come with the large variant too');
        $this->assertSame(
            CoverThumbs::largePathForCover((string) $track->cover_image_path),
            $track->cover_large_path,
        );
        Storage::disk('public')->assertExists((string) $track->cover_large_path);
    }

    public function test_removing_the_cover_nulls_the_thumb(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => 'covers/remove-me.jpg',
            'cover_thumb_path' => 'covers/thumbs/remove-me.jpg',
        ]);

        $this->actingAs($owner);

        (new UpdateTrack)->update($track, $this->editData($track), removeCover: true);

        $track = $track->fresh();

        $this->assertNull($track->cover_image_path);
        $this->assertNull($track->cover_thumb_path, 'removing the cover must remove its thumbnail pointer too');
        $this->assertNull($track->cover_large_path, 'removing the cover must remove its large variant pointer too');
        $this->assertNull($track->coverThumbUrl());
    }

    public function test_replacing_the_cover_deletes_the_old_thumb(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => null,
        ]);

        $this->actingAs($owner);

        // First cover + thumb.
        (new UpdateTrack)->update($track, $this->editData($track), cover: UploadedFile::fake()->image('first.jpg', 900, 900));
        $track = $track->fresh();
        $firstThumbPath = (string) $track->cover_thumb_path;

        // Replacement cover.
        (new UpdateTrack)->update($track, $this->editData($track), cover: UploadedFile::fake()->image('second.jpg', 900, 900));
        $track = $track->fresh();
        $secondThumbPath = (string) $track->cover_thumb_path;

        $this->assertNotNull($secondThumbPath);
        $this->assertNotSame($firstThumbPath, $secondThumbPath);
        Storage::disk('public')->assertMissing($firstThumbPath, 'the replaced cover\'s thumbnail must be deleted, not orphaned');
    }

    /**
     * The minimal payload `UpdateTrack::update()` fills on the
     * track -- the fields the edit modal's Details tab owns. The
     * thumbnail tests only exercise the cover paths, so the rest
     * is carried over from the track as it is.
     *
     * @return array<string, mixed>
     */
    private function editData(Track $track): array
    {
        return [
            'title' => $track->title,
            'description' => $track->description,
            'lyrics' => $track->lyrics,
            'tags' => $track->tags ?? [],
            'slug' => $track->slug,
            'is_public' => (bool) $track->is_public,
            'is_downloadable' => (bool) $track->is_downloadable,
        ];
    }
}
