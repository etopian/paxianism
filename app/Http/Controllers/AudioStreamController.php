<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a track's audio file with HTTP Range-request support so the
 * browser can seek without downloading the whole file.
 *
 * Symfony's `BinaryFileResponse` automatically honours the `Range:`
 * request header and returns `206 Partial Content` with the correct
 * `Content-Range` response — we don't need to implement that ourselves.
 *
 * Visibility:
 *  - Public tracks: anyone can stream.
 *  - Private tracks (Phase 3 stub — currently the only non-public case
 *    is `is_public = false`, owner-only): 404 to non-owners so we don't
 *    leak the existence of the track.
 */
class AudioStreamController
{
    public function show(Request $request, Track $track): BinaryFileResponse|Response
    {
        if (! $this->canAccess($track)) {
            abort(404);
        }

        $absolutePath = Storage::disk('public')->path($track->audio_path);

        if (! is_file($absolutePath)) {
            abort(404);
        }

        return response()
            ->file($absolutePath, [
                'Content-Type' => $track->mime_type,
                'Content-Length' => (string) filesize($absolutePath),
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }

    private function canAccess(Track $track): bool
    {
        if ($track->is_public) {
            return true;
        }

        return Auth::id() === $track->user_id;
    }
}
