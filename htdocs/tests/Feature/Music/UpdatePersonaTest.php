<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdatePersona;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The PUBLIC profile action.
 *
 * A persona carries everything the public sees: the display name,
 * the slug, the type, the bio, the location, the avatar and the
 * banner. The account-level fields are covered by
 * UpdateProfileTest.
 */
class UpdatePersonaTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_bio(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['bio' => null])->save();

        (new UpdatePersona)->update($persona, ['bio' => 'Hello world']);

        $this->assertSame('Hello world', $persona->fresh()->bio);
    }

    public function test_bio_is_trimmed(): void
    {
        $persona = $this->actingAsOwner();

        (new UpdatePersona)->update($persona, ['bio' => '  trimmed  ']);

        $this->assertSame('trimmed', $persona->fresh()->bio);
    }

    public function test_empty_bio_is_stored_as_null(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['bio' => 'existing'])->save();

        (new UpdatePersona)->update($persona, ['bio' => '   ']);

        $this->assertNull($persona->fresh()->bio);
    }

    public function test_updates_location(): void
    {
        $persona = $this->actingAsOwner();

        (new UpdatePersona)->update($persona, ['location' => 'Brooklyn, NY']);

        $this->assertSame('Brooklyn, NY', $persona->fresh()->location);
    }

    public function test_clears_location_when_empty_string_is_passed(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['location' => 'Old City'])->save();

        (new UpdatePersona)->update($persona, ['location' => '']);

        $this->assertNull($persona->fresh()->location);
    }

    public function test_clears_location_when_whitespace_is_passed(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['location' => 'Old City'])->save();

        (new UpdatePersona)->update($persona, ['location' => '   ']);

        $this->assertNull($persona->fresh()->location);
    }

    public function test_stores_avatar_and_replaces_previous(): void
    {
        Storage::fake('public');

        $persona = $this->actingAsOwner();
        $persona->forceFill(['avatar_path' => 'avatars/old.png'])->save();
        Storage::disk('public')->put('avatars/old.png', 'old');

        $file = UploadedFile::fake()->image('avatar.jpg');

        (new UpdatePersona)->update($persona, ['avatar' => $file]);

        $persona = $persona->fresh();
        $this->assertNotNull($persona->avatar_path);
        $this->assertStringStartsWith('avatars/', $persona->avatar_path);
        $this->assertTrue(Storage::disk('public')->exists($persona->avatar_path));
        $this->assertFalse(Storage::disk('public')->exists('avatars/old.png'));
    }

    public function test_avatar_upload_does_not_touch_the_managing_account(): void
    {
        // The avatar belongs to the persona; the account that
        // manages it (its email verification included) is not part
        // of that surface.
        Storage::fake('public');

        $user = User::factory()->create(['email_verified_at' => now()]);
        $persona = PersonaTest::personaOf($user);

        $this->actingAs($user);

        $file = UploadedFile::fake()->image('avatar.jpg');

        (new UpdatePersona)->update($persona, ['avatar' => $file]);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_avatar_version_returns_file_last_modified_time(): void
    {
        Storage::fake('public');

        $persona = $this->actingAsOwner();
        Storage::disk('public')->put('avatars/5.jpg', 'avatar-bytes');

        // The fake disk's `lastModified` is whatever the test
        // runner stamps on the file; just assert it's a
        // unix-timestamp-sized integer (>1e9) and that it
        // matches what the disk reports.
        $expected = Storage::disk('public')->lastModified('avatars/5.jpg');
        $persona->avatar_path = 'avatars/5.jpg';

        $this->assertSame($expected, $persona->avatarVersion());
        $this->assertIsInt($persona->avatarVersion());
    }

    public function test_avatar_version_is_null_when_no_avatar_is_set(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['avatar_path' => null])->save();

        $this->assertNull($persona->avatarVersion());
    }

    public function test_avatar_version_falls_back_to_updated_at_when_file_missing(): void
    {
        // The file might be missing on disk for a brief moment
        // between the user picking a new image and the image
        // processor writing it. We don't want the version to
        // collapse to null in that window -- fall back to the
        // model's updated_at so the browser still gets a
        // query string to bust the cache.
        Storage::fake('public');
        $persona = $this->actingAsOwner();
        $persona->forceFill([
            'avatar_path' => 'avatars/5.jpg',
            'updated_at' => now(),
        ])->save();

        // The file does NOT exist on disk -- we're simulating
        // the brief window between the user picking an image
        // and the image processor writing it.
        $this->assertFalse(Storage::disk('public')->exists('avatars/5.jpg'));

        $this->assertSame($persona->updated_at->timestamp, $persona->avatarVersion());
    }

    public function test_banner_version_returns_file_last_modified_time(): void
    {
        Storage::fake('public');

        $persona = $this->actingAsOwner();
        Storage::disk('public')->put('banners/5.jpg', 'banner-bytes');

        $expected = Storage::disk('public')->lastModified('banners/5.jpg');
        $persona->banner_path = 'banners/5.jpg';

        $this->assertSame($expected, $persona->bannerVersion());
    }

    public function test_banner_version_is_null_when_no_banner_is_set(): void
    {
        $persona = $this->actingAsOwner();
        $persona->forceFill(['banner_path' => null])->save();

        $this->assertNull($persona->bannerVersion());
    }

    public function test_replaces_banner_when_new_upload_is_provided(): void
    {
        Storage::fake('public');
        $persona = $this->actingAsOwner();
        $oldBanner = sprintf('banners/%d.jpg', $persona->id);
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $persona->banner_path = $oldBanner;
        $persona->save();

        $upload = UploadedFile::fake()->image('new-banner.png', 1240, 200);

        (new UpdatePersona)->update($persona, ['banner' => $upload]);

        $persona->refresh();
        $this->assertNotNull($persona->banner_path);
        // The image processor normalises the file
        // extension to .jpg (it re-encodes as JPEG for
        // a smaller file size), so the new banner
        // lives at the same deterministic path as the
        // old. The file is replaced, not added as a
        // new path -- which is what we want: the
        // browser URL doesn't change, just the
        // contents.
        $this->assertSame($oldBanner, $persona->banner_path);
        Storage::disk('public')->assertExists($persona->banner_path);
        // The new file's content is the resized JPEG
        // (Intervention Image), not the original
        // "old-banner-bytes" text. Asserting the file
        // no longer contains the old bytes pins the
        // overwrite.
        $this->assertNotSame(
            'old-banner-bytes',
            Storage::disk('public')->get($persona->banner_path),
        );
    }

    public function test_removes_banner_when_remove_banner_flag_is_set(): void
    {
        Storage::fake('public');
        $persona = $this->actingAsOwner();
        $oldBanner = sprintf('banners/%d.jpg', $persona->id);
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $persona->banner_path = $oldBanner;
        $persona->save();

        (new UpdatePersona)->update($persona, ['removeBanner' => true]);

        $persona->refresh();
        $this->assertNull($persona->banner_path);
        Storage::disk('public')->assertMissing($oldBanner);
    }

    public function test_no_op_does_not_bump_updated_at_for_banner_clear_without_flag(): void
    {
        Storage::fake('public');
        $persona = $this->actingAsOwner();
        $persona->forceFill(['banner_path' => null])->save();
        $updatedAt = $persona->updated_at;

        (new UpdatePersona)->update($persona, [
            'name' => $persona->name,
            'banner' => null,
            'removeBanner' => false,
        ]);

        $this->assertSame(
            $updatedAt->toDateTimeString(),
            $persona->fresh()->updated_at->toDateTimeString(),
        );
    }

    /**
     * The account that owns the persona under test, signed in.
     *
     * The action asks the policy (`PersonaPolicy::editProfile`): only
     * an account with the right ROLE on the persona may write to it.
     */
    private function actingAsOwner(): Persona
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        return PersonaTest::personaOf($user);
    }
}
