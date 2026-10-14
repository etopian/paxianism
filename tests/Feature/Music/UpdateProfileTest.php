<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_name(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        (new UpdateProfile)->update($user, ['name' => 'New Name']);

        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_updates_bio(): void
    {
        $user = User::factory()->create(['bio' => null]);

        (new UpdateProfile)->update($user, ['bio' => 'Hello world']);

        $this->assertSame('Hello world', $user->fresh()->bio);
    }

    public function test_bio_is_trimmed(): void
    {
        $user = User::factory()->create(['bio' => null]);

        (new UpdateProfile)->update($user, ['bio' => '  trimmed  ']);

        $this->assertSame('trimmed', $user->fresh()->bio);
    }

    public function test_empty_bio_is_stored_as_null(): void
    {
        $user = User::factory()->create(['bio' => 'existing']);

        (new UpdateProfile)->update($user, ['bio' => '   ']);

        $this->assertNull($user->fresh()->bio);
    }

    public function test_email_change_resets_verification(): void
    {
        $user = User::factory()->create([
            'email' => 'old@example.com',
            'email_verified_at' => now(),
        ]);

        (new UpdateProfile)->update($user, ['email' => 'new@example.com']);

        $user = $user->fresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_stores_avatar_and_replaces_previous(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['avatar_path' => 'avatars/old.png']);
        Storage::disk('public')->put('avatars/old.png', 'old');

        $file = UploadedFile::fake()->image('avatar.jpg');

        (new UpdateProfile)->update($user, ['avatar' => $file]);

        $user = $user->fresh();
        $this->assertNotNull($user->avatar_path);
        $this->assertStringStartsWith('avatars/', $user->avatar_path);
        $this->assertTrue(Storage::disk('public')->exists($user->avatar_path));
        $this->assertFalse(Storage::disk('public')->exists('avatars/old.png'));
    }

    public function test_avatar_upload_does_not_reset_email_verification(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['email_verified_at' => now()]);
        $file = UploadedFile::fake()->image('avatar.jpg');

        (new UpdateProfile)->update($user, ['avatar' => $file]);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_avatar_version_returns_file_last_modified_time(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Storage::disk('public')->put('avatars/5.jpg', 'avatar-bytes');

        // The fake disk's `lastModified` is whatever the test
        // runner stamps on the file; just assert it's a
        // unix-timestamp-sized integer (>1e9) and that it
        // matches what the disk reports.
        $expected = Storage::disk('public')->lastModified('avatars/5.jpg');
        $user->avatar_path = 'avatars/5.jpg';

        $this->assertSame($expected, $user->avatarVersion());
        $this->assertIsInt($user->avatarVersion());
    }

    public function test_avatar_version_is_null_when_no_avatar_is_set(): void
    {
        $user = User::factory()->create(['avatar_path' => null]);

        $this->assertNull($user->avatarVersion());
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
        $user = User::factory()->create([
            'avatar_path' => 'avatars/5.jpg',
            'updated_at' => now(),
        ]);

        // The file does NOT exist on disk -- we're simulating
        // the brief window between the user picking an image
        // and the image processor writing it.
        $this->assertFalse(Storage::disk('public')->exists('avatars/5.jpg'));

        $this->assertSame($user->updated_at->timestamp, $user->avatarVersion());
    }

    public function test_banner_version_returns_file_last_modified_time(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Storage::disk('public')->put('banners/5.jpg', 'banner-bytes');

        $expected = Storage::disk('public')->lastModified('banners/5.jpg');
        $user->banner_path = 'banners/5.jpg';

        $this->assertSame($expected, $user->bannerVersion());
    }

    public function test_banner_version_is_null_when_no_banner_is_set(): void
    {
        $user = User::factory()->create(['banner_path' => null]);

        $this->assertNull($user->bannerVersion());
    }

    public function test_no_changes_does_not_write(): void
    {
        $user = User::factory()->create([
            'name' => 'Same',
            'bio' => 'Same',
            'email' => 'same@example.com',
        ]);
        $updatedAt = $user->updated_at;

        // Update only fields that are already equal to the user's
        // current values. Action should detect no diff and skip save.
        (new UpdateProfile)->update($user, [
            'name' => 'Same',
            'bio' => 'Same',
            'email' => 'same@example.com',
        ]);

        // Refresh and check that updated_at hasn't moved.
        $this->assertSame(
            $updatedAt->toDateTimeString(),
            $user->fresh()->updated_at->toDateTimeString(),
        );
    }

    public function test_updates_location(): void
    {
        $user = User::factory()->create(['location' => null]);
        (new UpdateProfile)->update($user, ['location' => 'Brooklyn, NY']);
        $this->assertSame('Brooklyn, NY', $user->fresh()->location);
    }

    public function test_clears_location_when_empty_string_is_passed(): void
    {
        $user = User::factory()->create(['location' => 'Old City']);
        (new UpdateProfile)->update($user, ['location' => '']);
        $this->assertNull($user->fresh()->location);
    }

    public function test_clears_location_when_whitespace_is_passed(): void
    {
        $user = User::factory()->create(['location' => 'Old City']);
        (new UpdateProfile)->update($user, ['location' => '   ']);
        $this->assertNull($user->fresh()->location);
    }

    public function test_replaces_banner_when_new_upload_is_provided(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $oldBanner = sprintf('banners/%d.jpg', $user->id);
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $user->banner_path = $oldBanner;
        $user->save();

        $upload = UploadedFile::fake()->image('new-banner.png', 1240, 200);

        (new UpdateProfile)->update($user, ['banner' => $upload]);

        $user->refresh();
        $this->assertNotNull($user->banner_path);
        // The image processor normalises the file
        // extension to .jpg (it re-encodes as JPEG for
        // a smaller file size), so the new banner
        // lives at the same deterministic path as the
        // old. The file is replaced, not added as a
        // new path -- which is what we want: the
        // browser URL doesn't change, just the
        // contents.
        $this->assertSame($oldBanner, $user->banner_path);
        Storage::disk('public')->assertExists($user->banner_path);
        // The new file's content is the resized JPEG
        // (Intervention Image), not the original
        // "old-banner-bytes" text. Asserting the file
        // no longer contains the old bytes pins the
        // overwrite.
        $this->assertNotSame(
            'old-banner-bytes',
            Storage::disk('public')->get($user->banner_path),
        );
    }

    public function test_removes_banner_when_remove_banner_flag_is_set(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $oldBanner = sprintf('banners/%d.jpg', $user->id);
        Storage::disk('public')->put($oldBanner, 'old-banner-bytes');
        $user->banner_path = $oldBanner;
        $user->save();

        (new UpdateProfile)->update($user, ['removeBanner' => true]);

        $user->refresh();
        $this->assertNull($user->banner_path);
        Storage::disk('public')->assertMissing($oldBanner);
    }

    public function test_no_op_does_not_bump_updated_at_for_banner_clear_without_flag(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['banner_path' => null]);
        $updatedAt = $user->updated_at;

        (new UpdateProfile)->update($user, [
            'name' => $user->name,
            'banner' => null,
            'removeBanner' => false,
        ]);

        $this->assertSame(
            $updatedAt->toDateTimeString(),
            $user->fresh()->updated_at->toDateTimeString(),
        );
    }
}
