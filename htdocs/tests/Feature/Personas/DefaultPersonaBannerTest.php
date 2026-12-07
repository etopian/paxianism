<?php

declare(strict_types=1);

namespace Tests\Feature\Personas;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Personas\CreatePersona;
use App\Livewire\Actions\UpdatePersona;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The DEFAULT banner of newly created profiles.
 *
 * A persona created through `App\Actions\Personas\CreatePersona`
 * (the only place a persona comes into existence -- registration
 * AND the persona management page) starts with the SHARED default
 * banner (`Persona::DEFAULT_BANNER_PATH` = `banners/default.jpg`),
 * so a fresh profile shows the banner hero instead of an empty
 * stacked one.
 *
 * The file is SHARED by every new profile, which puts one
 * invariant at the centre of these tests: no persona's banner
 * upload or banner removal may ever DELETE the shared file --
 * otherwise the first persona to touch its banner would strip
 * the default off every other new profile. (`UpdatePersona`'
 * deletion guard is what keeps that true.)
 *
 * Removing a banner is still an explicit "I want no banner": the
 * column goes NULL and the profile falls back to the stacked
 * hero, like every legacy profile without a banner.
 */
class DefaultPersonaBannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_newly_created_persona_starts_with_the_default_banner(): void
    {
        $user = User::factory()->create();

        $persona = (new CreatePersona)->handle($user, ['name' => 'Fresh Face']);

        $this->assertSame(Persona::DEFAULT_BANNER_PATH, $persona->banner_path);
        $this->assertSame('banners/default.jpg', $persona->banner_path);
    }

    public function test_the_registration_created_default_persona_starts_with_the_default_banner(): void
    {
        $user = app(CreateNewUser::class)->create([
            'name' => 'Regis Testman',
            'email' => 'regis@example.com',
            'password' => 'correct-password-1',
            'password_confirmation' => 'correct-password-1',
            'terms' => '1',
        ]);

        $this->assertSame(
            Persona::DEFAULT_BANNER_PATH,
            PersonaTest::personaOf($user)->banner_path,
        );
    }

    public function test_the_default_banner_renders_on_the_profile_page(): void
    {
        // The migration places the default banner on the REAL disk
        // (at RefreshDatabase time, before any fake is installed);
        // this test renders the page from a fake disk, so the file
        // is planted there explicitly.
        Storage::fake('public');
        Storage::disk('public')->put('banners/default.jpg', 'default-banner-bytes');

        $persona = (new CreatePersona)->handle(
            User::factory()->create(),
            ['name' => 'Banner Bearer'],
        );

        $this->get(route('persona.show', ['persona' => $persona]))
            ->assertOk()
            // The hero payloads JSON-encode the URL (`@js`), which
            // escapes the slash -- assert on the fragment.
            ->assertSee('default.jpg', false)
            // The banner hero is the visible one: the persona HAS
            // a banner, so the stacked-hero expression is false.
            ->assertSee('data-stacked-hero="1"', false);
    }

    public function test_uploading_a_custom_banner_replaces_the_default_and_spares_the_shared_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/default.jpg', 'default-banner-bytes');

        $owner = User::factory()->create();

        $persona = (new CreatePersona)->handle(
            $owner,
            ['name' => 'Uploader'],
        );

        // The action asks the policy (`PersonaPolicy::editProfile`):
        // only an account with the right role on the persona may
        // write to it.
        $this->actingAs($owner);

        (new UpdatePersona)->update($persona, [
            'banner' => UploadedFile::fake()->image('my-banner.png', 1240, 200),
        ]);

        $persona->refresh();

        // The persona now owns its own banner file...
        $this->assertSame(sprintf('banners/%d.jpg', $persona->id), $persona->banner_path);
        Storage::disk('public')->assertExists($persona->banner_path);

        // ...and the SHARED default is untouched: every other new
        // profile still points at it.
        Storage::disk('public')->assertExists('banners/default.jpg');
        $this->assertSame(
            'default-banner-bytes',
            Storage::disk('public')->get('banners/default.jpg'),
        );
    }

    public function test_removing_the_default_banner_nulls_the_column_and_spares_the_shared_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/default.jpg', 'default-banner-bytes');

        $owner = User::factory()->create();

        $persona = (new CreatePersona)->handle(
            $owner,
            ['name' => 'Remover'],
        );

        // The action asks the policy (`PersonaPolicy::editProfile`):
        // only an account with the right role on the persona may
        // write to it.
        $this->actingAs($owner);

        (new UpdatePersona)->update($persona, ['removeBanner' => true]);

        $persona->refresh();

        // Removing is an explicit "no banner": the column is NULL
        // and the profile falls back to the stacked hero...
        $this->assertNull($persona->banner_path);

        // ...and the shared default survives for everyone else.
        Storage::disk('public')->assertExists('banners/default.jpg');
    }

    public function test_a_custom_banner_is_still_deleted_when_replaced(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/default.jpg', 'default-banner-bytes');

        $owner = User::factory()->create();

        $persona = (new CreatePersona)->handle(
            $owner,
            ['name' => 'Replacer'],
        );

        // The action asks the policy (`PersonaPolicy::editProfile`):
        // only an account with the right role on the persona may
        // write to it.
        $this->actingAs($owner);

        // A banner at a NON-default path (the persona's own file,
        // here under an older scheme) -- replacing it must still
        // remove the old file, exactly as before the default
        // banner existed.
        Storage::disk('public')->put('banners/custom-old.jpg', 'old-banner-bytes');
        $persona->forceFill(['banner_path' => 'banners/custom-old.jpg'])->save();

        (new UpdatePersona)->update($persona, [
            'banner' => UploadedFile::fake()->image('new-banner.png', 1240, 200),
        ]);

        $persona->refresh();

        Storage::disk('public')->assertExists($persona->banner_path);
        Storage::disk('public')->assertMissing('banners/custom-old.jpg');
        Storage::disk('public')->assertExists('banners/default.jpg');
    }
}
