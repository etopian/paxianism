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
