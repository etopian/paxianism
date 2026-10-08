<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(Storage::disk('public')->path('avatars'));
        parent::tearDown();
    }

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
}
