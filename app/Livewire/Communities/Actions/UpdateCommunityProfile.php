<?php

declare(strict_types=1);

namespace App\Livewire\Communities\Actions;

use App\Models\Community;
use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Updates a community's public profile.
 *
 * Editable fields:
 *   - name         display name (community edit modal)
 *   - description  free-form description (community edit modal)
 *   - avatar       optional replacement profile image; the old
 *                  file is deleted from the public disk
 *   - banner       optional replacement community banner; the old
 *                  file is deleted from the public disk
 *   - removeBanner true to clear the current banner without
 *                  uploading a new one
 *
 * NOT editable here (handled by other surfaces):
 *   - slug, settings, is_private, owner_id, subscribers_count
 *
 * The action mirrors `App\Livewire\Actions\UpdateProfile` so the
 * profile page and the community page share the same
 * "edit modal + image cropper" UX. The avatar + banner are
 * stored at deterministic paths
 * (`community-avatars/{community_id}.{ext}` and
 * `community-banners/{community_id}.{ext}`) so the file always
 * matches the row's `avatar_path` / `banner_path` after a save --
 * no orphan files, no stale references.
 */
class UpdateCommunityProfile
{
    /**
     * @param  array{
     *     name?: string,
     *     description?: string|null,
     *     avatar?: UploadedFile|null,
     *     banner?: UploadedFile|null,
     *     removeBanner?: bool,
     * }  $data
     */
    public function update(Community $community, array $data): Community
    {
        $touched = [];

        if (array_key_exists('name', $data) && $data['name'] !== $community->name) {
            $community->name = $data['name'];
            $touched[] = 'name';
        }

        if (array_key_exists('description', $data)) {
            $description = $data['description'] !== null ? trim((string) $data['description']) : null;
            if ($description === '') {
                $description = null;
            }
            if ($description !== $community->description) {
                $community->description = $description;
                $touched[] = 'description';
            }
        }

        $avatarUploaded = ($data['avatar'] ?? null) instanceof UploadedFile;
        $bannerUploaded = ($data['banner'] ?? null) instanceof UploadedFile;
        $removeBanner = (bool) ($data['removeBanner'] ?? false);

        if (! empty($touched) || $avatarUploaded || $bannerUploaded || $removeBanner) {
            $community->save();
        }

        if ($avatarUploaded) {
            $this->replaceAvatar($community, $data['avatar']);
        }

        if ($bannerUploaded) {
            $this->replaceBanner($community, $data['banner']);
        } elseif ($removeBanner) {
            $this->removeBanner($community);
        }

        return $community->refresh();
    }

    /**
     * Delete the previous avatar (if any) and store the new
     * upload under `community-avatars/{community_id}.{ext}`.
     * The uploaded file is routed through `ImageProcessor`
     * so the stored image is resized to the configured
     * output dimensions and re-encoded as JPEG.
     */
    private function replaceAvatar(Community $community, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'community_avatar');
        $path = sprintf('community-avatars/%d.%s', $community->id, $processed['extension']);

        $this->deleteFileIfExists($community->avatar_path);

        Storage::disk('public')->put(
            $path,
            $processed['bytes'],
        );

        $community->forceFill(['avatar_path' => $path])->save();
    }

    /**
     * Delete the previous banner (if any) and store the new
     * upload under `community-banners/{community_id}.{ext}`.
     * Symmetric to `replaceAvatar()` -- the deterministic
     * path means the browser cache for the banner URL stays
     * valid (the file content changes, not the URL).
     */
    private function replaceBanner(Community $community, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'community_banner');
        $path = sprintf('community-banners/%d.%s', $community->id, $processed['extension']);

        $this->deleteFileIfExists($community->banner_path);

        Storage::disk('public')->put(
            $path,
            $processed['bytes'],
        );

        $community->forceFill(['banner_path' => $path])->save();
    }

    /**
     * Clear the current banner: delete the file (if any)
     * and set the column to NULL. Mirrors the
     * `removeBanner` flow on `UpdateProfile` -- the
     * checkbox is owner-initiated, so the file deletion
     * is safe (the user explicitly asked to throw the
     * banner away).
     */
    private function removeBanner(Community $community): void
    {
        $this->deleteFileIfExists($community->banner_path);
        $community->forceFill(['banner_path' => null])->save();
    }

    /**
     * Defensive file delete: only attempt if the path
     * is non-empty and the file actually exists on the
     * public disk. A stale `banner_path` pointing at a
     * file the dev manually wiped shouldn't surface a
     * `FileNotFoundException` from the delete call.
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
