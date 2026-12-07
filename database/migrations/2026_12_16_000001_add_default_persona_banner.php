<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Ship the DEFAULT persona banner.
 *
 * Newly created personas start with `banner_path =
 * banners/default.jpg` (`App\Actions\Personas\CreatePersona`),
 * so a fresh profile shows the banner hero instead of an empty
 * stacked one. The image itself is committed to the repo at
 * `resources/images/default-profile-banner.jpg`; this migration
 * copies it onto the public disk at the reserved path
 * `banners/default.jpg`, which is exactly where the profile hero
 * looks (`App\Support\StorageUrl::public`).
 *
 * The path is RESERVED: `banners/{persona_id}.{ext}` is the
 * scheme for uploaded banners, so no persona can ever collide
 * with it, and `UpdatePersona` refuses to delete it when a
 * persona replaces or removes its banner -- one shared file
 * serves every new profile.
 *
 * The copy is idempotent: a file that is already there is left
 * alone, so re-running the migration never overwrites a
 * customised default. `down()` is empty on purpose -- deleting
 * the file would strip the banner off every profile that points
 * at it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $disk = Storage::disk('public');

        if ($disk->exists('banners/default.jpg')) {
            return;
        }

        $source = resource_path('images/default-profile-banner.jpg');

        if (! File::exists($source)) {
            // The asset ships with the repo; a checkout missing it
            // has bigger problems, but the migration must not
            // fail the whole run over a decorative image.
            return;
        }

        $disk->makeDirectory('banners');
        $disk->put('banners/default.jpg', File::get($source));
    }

    public function down(): void
    {
        // Deliberately empty: the file may be in use by personas
        // created while it existed.
    }
};
