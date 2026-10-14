<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\User;
use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Updates the authenticated user's public profile.
 *
 * Editable fields:
 *   - name        display name (settings page, profile edit modal)
 *   - bio         free-form bio text (settings page, profile edit modal)
 *   - location    free-form location string (profile edit modal;
 *                 the settings page doesn't expose it today)
 *   - email       email address (settings page only; a change
 *                 resets `email_verified_at` so Fortify re-sends
 *                 the verification link)
 *   - avatar      optional replacement profile image; the old
 *                 file is deleted from the public disk
 *   - banner      optional replacement profile banner; the old
 *                 file is deleted from the public disk
 *   - removeBanner true to clear the current banner without
 *                 uploading a new one (mirrors the
 *                 `removeCover` flow on `UpdateTrack`)
 *
 * NOT editable here (would require re-processing):
 *   - username, password (handled by Fortify / settings)
 *
 * The action is deliberately tiny: the calling component (the
 * settings Volt page OR the profile edit modal) owns the input
 * shape and validation; this class owns the side-effects (file
 * storage, image replacement, the verified-email reset on email
 * change). Tests call it directly with a pre-validated array so
 * we don't depend on the calling component in feature tests.
 *
 * The avatar + banner are stored at deterministic paths
 * (`avatars/{user_id}.{ext}` and `banners/{user_id}.{ext}`) so
 * the file always matches the row's `avatar_path` /
 * `banner_path` after a save -- no orphan files, no stale
 * references. A user can only have ONE avatar and ONE banner at
 * a time, and the public URL never changes for a given user (the
 * only thing that changes is the file's contents), so browser
 * cache invalidation is a `Storage::disk('public')->delete()`
 * plus a `putFileAs()` away.
 */
class UpdateProfile
{
    /**
     * @param  array{
     *     name?: string,
     *     bio?: string|null,
     *     email?: string,
     *     location?: string|null,
     *     avatar?: UploadedFile|null,
     *     banner?: UploadedFile|null,
     *     removeBanner?: bool,
     * }  $data
     */
    public function update(User $user, array $data): User
    {
        $touched = [];

        if (array_key_exists('name', $data) && $data['name'] !== $user->name) {
            $user->name = $data['name'];
            $touched[] = 'name';
        }

        if (array_key_exists('bio', $data)) {
            $bio = $data['bio'] !== null ? trim((string) $data['bio']) : null;
            if ($bio === '') {
                $bio = null;
            }
            if ($bio !== $user->bio) {
                $user->bio = $bio;
                $touched[] = 'bio';
            }
        }

        if (array_key_exists('location', $data)) {
            $location = $data['location'] !== null ? trim((string) $data['location']) : null;
            if ($location === '') {
                $location = null;
            }
            if ($location !== $user->location) {
                $user->location = $location;
                $touched[] = 'location';
            }
        }

        if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
            $touched[] = 'email';
        }

        $avatarUploaded = ($data['avatar'] ?? null) instanceof UploadedFile;
        $bannerUploaded = ($data['banner'] ?? null) instanceof UploadedFile;
        $removeBanner = (bool) ($data['removeBanner'] ?? false);

        if (! empty($touched) || $avatarUploaded || $bannerUploaded || $removeBanner) {
            $user->save();
        }

        if ($avatarUploaded) {
            $this->replaceAvatar($user, $data['avatar']);
        }

        if ($bannerUploaded) {
            $this->replaceBanner($user, $data['banner']);
        } elseif ($removeBanner) {
            $this->removeBanner($user);
        }

        return $user->refresh();
    }

    /**
     * Delete the previous avatar (if any) and store the new upload
     * under `avatars/{user_id}.{ext}`. The uploaded file is
     * routed through `ImageProcessor` so the stored image is
     * resized to the configured output dimensions and re-encoded
     * as a high-quality JPEG (the user-supplied PNG with alpha
     * becomes a flattened JPEG, since avatars don't have a
     * transparent background requirement on this app).
     *
     * Uses the public disk so the existing
     * `Storage::disk('public')->url()` pattern in views keeps
     * working.
     */
    private function replaceAvatar(User $user, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'avatar');
        $path = sprintf('avatars/%d.%s', $user->id, $processed['extension']);

        $this->deleteFileIfExists($user->avatar_path);

        Storage::disk('public')->put(
            $path,
            $processed['bytes'],
        );

        $user->forceFill(['avatar_path' => $path])->save();
    }

    /**
     * Delete the previous banner (if any) and store the new
     * upload under `banners/{user_id}.{ext}`. Symmetric to
     * `replaceAvatar()` -- the deterministic path means the
     * browser cache for the banner URL stays valid (the file
     * content changes, not the URL). The uploaded file is
     * routed through `ImageProcessor` so the stored image is
     * resized to the configured output dimensions (2480x413
     * for retina) and re-encoded as JPEG.
     */
    private function replaceBanner(User $user, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'banner');
        $path = sprintf('banners/%d.%s', $user->id, $processed['extension']);

        $this->deleteFileIfExists($user->banner_path);

        Storage::disk('public')->put(
            $path,
            $processed['bytes'],
        );

        $user->forceFill(['banner_path' => $path])->save();
    }

    /**
     * Clear the current banner: delete the file (if any) and
     * set the column to NULL. Mirrors the `removeCover` flow
     * on `UpdateTrack` -- the checkbox is owner-initiated, so
     * the file deletion is safe (the user explicitly asked to
     * throw the banner away).
     */
    private function removeBanner(User $user): void
    {
        $this->deleteFileIfExists($user->banner_path);
        $user->forceFill(['banner_path' => null])->save();
    }

    /**
     * Defensive file delete: only attempt if the path is
     * non-empty and the file actually exists on the public
     * disk. A stale `banner_path` pointing at a file the
     * dev manually wiped shouldn't surface a
     * `FileNotFoundException` from the delete call -- the
     * `exists()` check is the standard idempotency guard.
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
