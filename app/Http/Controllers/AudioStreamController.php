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

        $size = (int) filesize($absolutePath);
        $lastModifiedRaw = filemtime($absolutePath);

        // Race: file existed at the is_file() check but stat()
        // failed (concurrent delete, etc.). Treat as missing.
        if ($lastModifiedRaw === false) {
            abort(404);
        }

        $lastModified = (int) $lastModifiedRaw;

        // Strong ETag: mtime + size, both as hex. A change to
        // either forces the client to re-validate and re-fetch.
        // ETag is sent as a quoted string per RFC 7232.
        $etag = '"'.dechex($lastModified).'-'.dechex($size).'"';

        // Re-validate cheaply via If-None-Match / If-Modified-Since.
        // We answer 304 instead of re-sending the bytes when the
        // client already has a current copy — saves the full
        // file transfer on every page load and on every range
        // request that comes back asking "is this still good?".
        if ($request->headers->get('If-None-Match') === $etag) {
            $notModified = response()->noContent(304, [
                'ETag' => $etag,
            ]);
            $this->applyCacheControl($notModified, $track);

            return $notModified;
        }

        $ifModifiedSince = $request->headers->get('If-Modified-Since');
        if ($ifModifiedSince !== null && $lastModified === strtotime($ifModifiedSince)) {
            $notModified = response()->noContent(304, [
                'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
                'ETag' => $etag,
            ]);
            $this->applyCacheControl($notModified, $track);

            return $notModified;
        }

        $response = response()
            ->file($absolutePath, [
                'Content-Type' => $track->mime_type,
                'Content-Length' => (string) $size,
                'Accept-Ranges' => 'bytes',
                'ETag' => $etag,
                'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModified).' GMT',
            ]);

        $this->applyCacheControl($response, $track);

        return $response;
    }

    /**
     * Apply the right Cache-Control directives to a response
     * based on the track's visibility. Must be called AFTER the
     * response is built, because BinaryFileResponse's constructor
     * unconditionally calls setPublic() (adds 'public', removes
     * 'private') which would clobber our override.
     *
     * Public tracks get a long max-age because the audio bytes
     * are content-addressable by track slug (re-uploads get a
     * fresh slug). Private tracks get no-store because a
     * mid-stream cache hit would expose audio the user can't
     * otherwise access.
     */
    private function applyCacheControl(Response $response, Track $track): void
    {
        if ($track->is_public) {
            $response->setPublic();
            $response->headers->addCacheControlDirective('max-age', '86400');
            $response->headers->addCacheControlDirective('immutable');
        } else {
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        }
    }

    private function canAccess(Track $track): bool
    {
        if ($track->is_public) {
            return true;
        }

        return Auth::id() === $track->user_id;
    }
}
