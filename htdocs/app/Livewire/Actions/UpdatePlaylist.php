<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Playlist;
use App\Support\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Update the title / description / visibility / banner of a playlist
 * owned by the authenticated user. Authorization is the caller's
 * responsibility (route middleware or component-level check).
 *
 * The banner mirrors the profile banner (`UpdateProfile`): the
 * uploaded file is re-encoded by `App\Support\ImageProcessor` and
 * stored at a deterministic path (`playlists/{playlist_id}.{ext}`)
 * so the old file is replaced instead of piling up, and so the
 * banner URL stays stable (a cache-busted query string busts the
 * browser cache).
 */
class UpdatePlaylist
{
    /**
     * @param  array{title?: string, description?: string|null, is_public?: bool, is_album?: bool, release_date?: string|null, banner?: UploadedFile|null, removeBanner?: bool}  $data
     */
    public function update(Playlist $playlist, array $data): Playlist
    {
        $touched = false;

        if (array_key_exists('title', $data)) {
            $title = trim($data['title']);
            if ($title !== $playlist->title) {
                $playlist->title = $title;
                $touched = true;
            }
        }

        if (array_key_exists('description', $data)) {
            $desc = $data['description'] !== null ? trim((string) $data['description']) : null;
            if ($desc === '') {
                $desc = null;
            }
            if ($desc !== $playlist->description) {
                $playlist->description = $desc;
                $touched = true;
            }
        }

        if (array_key_exists('is_public', $data) && (bool) $data['is_public'] !== $playlist->is_public) {
            $playlist->is_public = (bool) $data['is_public'];
            $touched = true;
        }

        if (array_key_exists('is_album', $data) && (bool) $data['is_album'] !== $playlist->is_album) {
            $playlist->is_album = (bool) $data['is_album'];
            $touched = true;
        }

        if (array_key_exists('release_date', $data)) {
            $date = $data['release_date'] !== null ? trim((string) $data['release_date']) : '';
            $date = $date === '' ? null : $date;

            if ($date !== ($playlist->release_date?->format('Y-m-d'))) {
                $playlist->release_date = $date === null
                    ? null
                    : Carbon::createFromFormat('Y-m-d', $date);
                $touched = true;
            }
        }

        if ($touched) {
            $playlist->save();
        }

        $bannerUploaded = ($data['banner'] ?? null) instanceof UploadedFile;
        $removeBanner = (bool) ($data['removeBanner'] ?? false);

        if ($bannerUploaded) {
            $this->replaceBanner($playlist, $data['banner']);
        } elseif ($removeBanner) {
            $this->removeBanner($playlist);
        }

        return $playlist;
    }

    /**
     * Store a new banner and drop the previous one.
     */
    private function replaceBanner(Playlist $playlist, UploadedFile $file): void
    {
        $processed = (new ImageProcessor)->process($file, 'banner');

        $path = sprintf('playlists/%d.%s', $playlist->id, $processed['extension']);

        $this->deleteFileIfExists($playlist->banner_path);

        Storage::disk('public')->put(
            $path,
            $processed['bytes'],
        );

        $playlist->forceFill(['banner_path' => $path])->save();
    }

    /**
     * Clear the banner: delete the file and forget the path.
     */
    private function removeBanner(Playlist $playlist): void
    {
        $this->deleteFileIfExists($playlist->banner_path);

        $playlist->forceFill(['banner_path' => null])->save();
    }

    /**
     * Delete a file from the public disk if it is there. A stale
     * path (a file that was already deleted) is not an error.
     */
    private function deleteFileIfExists(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
