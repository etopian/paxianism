<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Playlist;

/**
 * Update the title / description / visibility of a playlist owned by
 * the authenticated user. Authorization is the caller's
 * responsibility (route middleware or component-level check).
 */
class UpdatePlaylist
{
    /**
     * @param  array{title?: string, description?: string|null, is_public?: bool}  $data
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

        if ($touched) {
            $playlist->save();
        }

        return $playlist;
    }
}
