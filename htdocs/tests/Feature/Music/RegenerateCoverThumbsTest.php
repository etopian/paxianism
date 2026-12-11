<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Models\Track;
use App\Models\User;
use App\Support\CoverThumbs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * `php artisan covers:regenerate-thumbs`.
 *
 * The thumbnail became a SQUARE 512x512 crop; the files that were
 * written before that change are still the old shape ("512x*"),
 * so the command re-derives them from the stored cover.
 */
final class RegenerateCoverThumbsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_rebuilds_the_thumbnail_of_every_track_with_a_cover(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $coverPath = UploadedFile::fake()->image('cover.jpg', 900, 600)->store('covers', 'public');

        $track = Track::factory()->for($persona)->create([
            'cover_image_path' => $coverPath,
            'cover_thumb_path' => null,
        ]);

        // A thumbnail that is NOT square (the old shape).
        $thumbPath = CoverThumbs::pathForCover($coverPath);
        Storage::disk('public')->put($thumbPath, (string) Storage::disk('public')->get($coverPath));

        $this->artisan('covers:regenerate-thumbs')
            ->assertSuccessful();

        Storage::disk('public')->assertExists($thumbPath);

        $bytes = (string) Storage::disk('public')->get($thumbPath);
        $size = getimagesizefromstring($bytes);
        $this->assertNotFalse($size);
        $this->assertSame(512, $size[0]);
        $this->assertSame(512, $size[1]);

        $this->assertSame($thumbPath, $track->fresh()->cover_thumb_path);
    }

    /**
     * The command rebuilds EVERY thumbnail by default.
     *
     * The `--only=square` option used to be declared as
     * `--only=square` in the signature -- which in Laravel means
     * "the default value is square", so the command skipped every
     * thumbnail it had just rebuilt and did nothing at all.
     */
    public function test_the_command_rebuilds_a_thumbnail_that_is_already_square(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        $coverPath = UploadedFile::fake()->image('cover.jpg', 900, 600)->store('covers', 'public');

        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => $coverPath,
            'cover_thumb_path' => null,
        ]);

        // A square thumbnail of the WRONG size (the old 200x200
        // one): it has to be rebuilt all the same.
        $thumbPath = CoverThumbs::pathForCover($coverPath);
        Storage::disk('public')->put($thumbPath, (string) UploadedFile::fake()->image('old-thumb.jpg', 200, 200)->get());

        $this->artisan('covers:regenerate-thumbs')
            ->assertSuccessful();

        $size = getimagesizefromstring((string) Storage::disk('public')->get($thumbPath));
        $this->assertNotFalse($size);
        $this->assertSame(512, $size[0]);
        $this->assertSame(512, $size[1]);
        $this->assertSame($thumbPath, $track->fresh()->cover_thumb_path);
    }

    /**
     * The command builds the LARGE variant too -- the lightbox's
     * picture. The tracks whose covers were stored before it
     * existed have no such file.
     */
    public function test_the_command_builds_the_large_variant(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        $coverPath = UploadedFile::fake()->image('cover.jpg', 1600, 900)->store('covers', 'public');

        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => $coverPath,
            'cover_thumb_path' => null,
            'cover_large_path' => null,
        ]);

        $this->artisan('covers:regenerate-thumbs')
            ->assertSuccessful();

        $largePath = CoverThumbs::largePathForCover($coverPath);
        Storage::disk('public')->assertExists($largePath);

        $size = getimagesizefromstring((string) Storage::disk('public')->get($largePath));
        $this->assertNotFalse($size);
        $this->assertSame(1024, $size[0]);
        $this->assertSame(1024, $size[1]);

        $this->assertSame($largePath, $track->fresh()->cover_large_path);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $coverPath = UploadedFile::fake()->image('cover.jpg', 900, 600)->store('covers', 'public');

        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => $coverPath,
            'cover_thumb_path' => null,
        ]);

        $thumbPath = CoverThumbs::pathForCover($coverPath);
        Storage::disk('public')->put($thumbPath, (string) Storage::disk('public')->get($coverPath));

        $before = Storage::disk('public')->get($thumbPath);

        $this->artisan('covers:regenerate-thumbs --dry-run')
            ->assertSuccessful();

        $this->assertSame($before, Storage::disk('public')->get($thumbPath), 'the dry run must not touch the file');
    }

    public function test_a_track_whose_cover_is_gone_is_reported_and_skipped(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();

        Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'cover_image_path' => 'covers/gone.jpg',
            'cover_thumb_path' => null,
        ]);

        $this->artisan('covers:regenerate-thumbs')
            ->expectsOutputToContain('the cover file is missing')
            ->assertSuccessful();
    }
}
