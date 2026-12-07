<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Enums\PersonaType;
use App\Models\Persona;
use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Update a persona's PUBLIC profile.
 *
 * A persona carries everything the public sees: the display name,
 * the slug (its URL), the type, the bio, the location, the avatar
 * and the banner. The accounts that manage it are never part of
 * that surface.
 *
 * Authorization lives in the policy (`PersonaPolicy::editProfile`),
 * and the action asks it itself -- the caller checks it too, but a
 * hand-crafted call must not be able to write to somebody else's
 * persona. The action re-checks the slug's uniqueness as well, so a
 * hand-crafted call cannot create a duplicate URL either.
 *
 * The avatar + banner are stored at deterministic paths
 * (`avatars/{persona_id}.{ext}` and `banners/{persona_id}.{ext}`),
 * exactly like the account images used to be: the file always
 * matches the row after a save, and a fresh upload replaces the
 * previous file instead of piling up.
 */
class UpdatePersona
{
    /**
     * @param  array{
     *     name?: string,
     *     slug?: string|null,
     *     type?: PersonaType|string|null,
     *     bio?: string|null,
     *     location?: string|null,
     *     avatar?: UploadedFile|null,
     *     banner?: UploadedFile|null,
     *     removeBanner?: bool,
     * }  $data
     */
    public function update(Persona $persona, array $data): Persona
    {
        // The rule lives in the policy
        // (`PersonaPolicy::editProfile`): the account's role on the
        // persona has to allow the edit.
        Gate::forUser(Auth::user())->authorize('editProfile', $persona);

        $touched = [];

        if (array_key_exists('name', $data) && $data['name'] !== $persona->name) {
            $persona->name = $data['name'];
            $touched[] = 'name';
        }

        if (array_key_exists('slug', $data)) {
            $slug = Str::slug((string) $data['slug']);

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'slug' => __('The link may not be empty.'),
                ]);
            }

            if ($slug !== $persona->slug) {
                $taken = Persona::query()
                    ->where('slug', $slug)
                    ->where('id', '!=', $persona->id)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        'slug' => __('That link is already taken.'),
                    ]);
                }

                $persona->slug = $slug;
                $touched[] = 'slug';
            }
        }

        if (array_key_exists('type', $data) && $data['type'] !== null) {
            $type = $data['type'] instanceof PersonaType
                ? $data['type']
                : PersonaType::tryFrom((string) $data['type']);

            if ($type !== null && $type !== $persona->type) {
                $persona->type = $type;
                $touched[] = 'type';
            }
        }

        if (array_key_exists('bio', $data)) {
            $bio = $data['bio'] !== null ? trim((string) $data['bio']) : null;

            if ($bio === '') {
                $bio = null;
            }

            if ($bio !== $persona->bio) {
                $persona->bio = $bio;
                $touched[] = 'bio';
            }
        }

        if (array_key_exists('location', $data)) {
            $location = $data['location'] !== null ? trim((string) $data['location']) : null;

            if ($location === '') {
                $location = null;
            }

            if ($location !== $persona->location) {
                $persona->location = $location;
                $touched[] = 'location';
            }
        }

        $avatarUploaded = ($data['avatar'] ?? null) instanceof UploadedFile;
        $bannerUploaded = ($data['banner'] ?? null) instanceof UploadedFile;
        $removeBanner = (bool) ($data['removeBanner'] ?? false);

        if ($touched !== [] || $avatarUploaded || $bannerUploaded || $removeBanner) {
            $persona->save();
        }

        if ($avatarUploaded) {
            $this->replaceAvatar($persona, $data['avatar']);
        }

        if ($bannerUploaded) {
            $this->replaceBanner($persona, $data['banner']);
        } elseif ($removeBanner) {
            $this->removeBanner($persona);
        }

        return $persona->refresh();
    }

    /**
     * Store the avatar at `avatars/{persona_id}.{ext}`, replacing the
     * previous one.
     */
    private function replaceAvatar(Persona $persona, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'avatar');
        $path = sprintf('avatars/%d.%s', $persona->id, $processed['extension']);

        $this->deleteFileIfExists($persona->avatar_path);

        Storage::disk('public')->put($path, $processed['bytes']);

        $persona->forceFill(['avatar_path' => $path])->save();
    }

    /**
     * Store the banner at `banners/{persona_id}.{ext}`, replacing the
     * previous one.
     */
    private function replaceBanner(Persona $persona, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'banner');
        $path = sprintf('banners/%d.%s', $persona->id, $processed['extension']);

        $this->deleteOwnedBannerFile($persona);

        Storage::disk('public')->put($path, $processed['bytes']);

        $persona->forceFill(['banner_path' => $path])->save();
    }

    /**
     * Clear the banner: delete the file (if any) and NULL the column.
     */
    private function removeBanner(Persona $persona): void
    {
        $this->deleteOwnedBannerFile($persona);

        $persona->forceFill(['banner_path' => null])->save();
    }

    /**
     * Delete the persona's CURRENT banner file -- unless it is the
     * SHARED default.
     *
     * A newly created persona starts with
     * `Persona::DEFAULT_BANNER_PATH` (`banners/default.jpg`), one
     * file that serves every new profile. The persona does not OWN
     * that file, so replacing or removing its banner must leave it
     * on the disk -- otherwise the first persona to upload its own
     * banner would strip the default off every other new profile.
     */
    private function deleteOwnedBannerFile(Persona $persona): void
    {
        if ($persona->banner_path === null || $persona->banner_path === Persona::DEFAULT_BANNER_PATH) {
            return;
        }

        $this->deleteFileIfExists($persona->banner_path);
    }

    /**
     * Delete a file from the public disk when it is there. A stale
     * path is not an error.
     *
     * The path always comes from the persona's own row, so this can
     * only ever remove ONE file of ONE persona.
     */
    private function deleteFileIfExists(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $disk = Storage::disk('public');

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }
}
