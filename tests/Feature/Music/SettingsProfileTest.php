<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(Storage::disk('public')->path('avatars'));
        parent::tearDown();
    }

    public function test_settings_profile_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Display name')
            ->assertSee('Bio');
    }

    public function test_settings_page_requires_auth(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));
    }

    public function test_can_update_name_via_form(): void
    {
        $user = User::factory()->create(['name' => 'Old']);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('name', 'New Name')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_can_update_bio_via_form(): void
    {
        $user = User::factory()->create(['bio' => null]);

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('bio', 'New bio')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $this->assertSame('New bio', $user->fresh()->bio);
    }

    public function test_can_upload_avatar_via_form(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_path' => null]);

        $this->actingAs($user);

        $file = UploadedFile::fake()->image('avatar.jpg');

        Livewire::test('pages::settings.profile')
            ->set('avatar', $file)
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        $user = $user->fresh();
        $this->assertNotNull($user->avatar_path);
        $this->assertTrue(Storage::disk('public')->exists($user->avatar_path));
    }

    public function test_bio_is_capped_at_1000_chars(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('bio', str_repeat('a', 1001))
            ->call('updateProfileInformation')
            ->assertHasErrors(['bio']);
    }

    public function test_avatar_must_be_supported_mime(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user);

        $file = UploadedFile::fake()->create('avatar.gif', 100, 'image/gif');

        Livewire::test('pages::settings.profile')
            ->set('avatar', $file)
            ->call('updateProfileInformation')
            ->assertHasErrors(['avatar']);
    }

    public function test_delete_avatar_removes_file_and_path(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = 'avatars/'.$user->id.'.jpg';
        $user->forceFill(['avatar_path' => $path])->save();
        Storage::disk('public')->put($path, 'data');

        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->call('deleteAvatar')
            ->assertHasNoErrors();

        $user = $user->fresh();
        $this->assertNull($user->avatar_path);
        $this->assertFalse(Storage::disk('public')->exists($path));
    }

    public function test_action_class_can_be_used_directly(): void
    {
        $user = User::factory()->create();

        $updated = (new UpdateProfile)->update($user, ['name' => 'Direct']);

        $this->assertSame('Direct', $updated->name);
        $this->assertSame($user->id, $updated->id);
    }
}
