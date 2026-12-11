<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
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
 *
 * Delivery:
 *  - When `config('media.accel.enabled')` is on (the docker stack's
 *    nginx carries the `internal` location `/protected-audio/`), the
 *    controller hands the file to nginx with an `X-Accel-Redirect`
 *    header and exits WITHOUT a body: nginx delivers the bytes with
 *    `sendfile` and answers the `Range:` requests itself, so the
 *    php-fpm worker is free within milliseconds instead of being tied
 *    up for the whole playback. The visibility rules stay here -- nginx
 *    only ever serves a file this controller already authorised.
 *    Both endpoints under `/audio/` use it: the audio AND the waveform
 *    peaks JSON (every waveform on a page is one request).
 *  - Otherwise (and for the tracks whose audio is still on the PUBLIC
 *    disk, which the internal location does not cover) the file is
 *    streamed by PHP through `response()->file()`.
 *
 * Downloads:
 *  - `?download=1` on the URL flips the response from inline
 *    (browser plays the audio) to attachment (browser saves
 *    the file to disk). The download is gated by the track's
 *    `is_downloadable` flag — a non-owner asking to download a
 *    track the owner has marked non-downloadable gets 404, not
 *    403, so the existence of the track is not leaked. The
 *    owner can always download their own track (the flag is
 *    about the public-facing affordance, not the file
 *    itself — the audio is already reachable as a stream).
 *    A download also consumes its OWN hourly budget
 *    (`media.stream.downloads_per_hour`), because it hands out the
 *    original file in one response.
 *  - The filename is `<slug>.<ext>` where ext is derived from
 *    the track's MIME type (audio/mpeg -> mp3, audio/mp4 ->
 *    m4a, audio/ogg -> ogg, audio/wav -> wav, audio/flac ->
 *    flac, audio/webm -> webm). Falling back to `mp3` for
 *    anything we don't recognize keeps the header valid.
 *
 * Anti-scraping:
 *  - the URL is addressed by the track's opaque `stream_key` and
 *    carries a short-lived RELATIVE signature (the route's
 *    `signed:relative,download` middleware, `App\Support\AudioUrl`
 *    mints them), so it can neither be guessed nor kept forever;
 *  - `throttle:audio-stream` / `throttle:audio-peaks` cap the requests
 *    per IP (or per account) and `FlagSuspectAudioFetch` flags fetches
 *    without browser headers;
 *  - the web server shapes the stream (`limit_rate` in
 *    docker/resources/nginx/laravel.conf). None of this makes a public
 *    track undownloadable — a browser can play it, so a bot can ask
 *    for the same bytes — it makes doing it in bulk slow and visible.
 */
class AudioStreamController
{
    public function show(Request $request, Track $track): BinaryFileResponse|Response
    {
        $denial = $this->visibilityDenial($track);

        if ($denial !== null) {
            self::logAudio404($request, 'visibility', self::trackContext($track) + ['denial' => $denial]);
            abort(404);
        }

        if ($request->boolean('download') && ! $this->canDownload($track)) {
            self::logAudio404($request, 'download-flag-off', self::trackContext($track));
            abort(404);
        }

        if ($request->boolean('download')) {
            $this->hitDownloadBudget($request);
        }

        $location = $this->audioLocation($track);

        if ($location === null) {
            $this->logMissingFile($request, $track, 'audio', (string) $track->audio_path);
            abort(404);
        }

        $absolutePath = $location['absolute'];

        // The file is handed to nginx: it sets Content-Length, ETag,
        // Last-Modified and Accept-Ranges on its own and answers both
        // the conditional requests (304) and the ranges (206), so the
        // re-validation below would only get in its way.
        $accel = $this->accelResponse($request, $track, $location);

        if ($accel !== null) {
            return $accel;
        }

        $size = (int) filesize($absolutePath);
        $lastModifiedRaw = filemtime($absolutePath);

        // Race: file existed at the is_file() check but stat()
        // failed (concurrent delete, etc.). Treat as missing.
        if ($lastModifiedRaw === false) {
            self::logAudio404($request, 'stat-failed', self::trackContext($track));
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

        if ($request->boolean('download')) {
            // The owner-gated filename uses the track's slug
            // so the saved file is human-readable in the
            // user's Downloads folder (e.g. "my-song.mp3"
            // rather than the storage path's UUID-style
            // name). The Content-Disposition header is
            // what makes the BROWSER save rather than
            // play; the bytes are the same either way.
            $response->headers->set(
                'Content-Disposition',
                sprintf(
                    'attachment; filename="%s.%s"',
                    $track->slug,
                    $this->extensionFor($track->mime_type),
                ),
            );
            // A download is a one-shot, single-user action;
            // it's safe to disable caching so the next
            // download is guaranteed to come from the server.
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        } else {
            $this->applyCacheControl($response, $track);
        }

        return $response;
    }

    /**
     * Where a track's audio file lives, or null when it is missing.
     *
     * The audio lives on the PRIVATE `tracks` disk (see
     * `config/filesystems.php`) so the web server never serves it
     * directly -- the stream controller is the only way in, and it
     * enforces the visibility rule.
     *
     * The public disk is still checked as a fallback: tracks that
     * were uploaded before the move keep their audio there until
     * `php artisan tracks:migrate-audio-to-private` has been run.
     *
     * @return array{disk: string, absolute: string, relative: string}|null
     */
    private function audioLocation(Track $track): ?array
    {
        return $this->fileLocation((string) $track->audio_path);
    }

    /**
     * Where a file stored under a path relative to the disk root
     * actually lives, or null when it is missing (or when the stored
     * path is not a safe relative one).
     *
     * @return array{disk: string, absolute: string, relative: string}|null
     */
    private function fileLocation(string $storedPath): ?array
    {
        $relative = $this->safeRelativePath($storedPath);

        if ($relative === null) {
            return null;
        }

        foreach (['tracks', 'public'] as $disk) {
            $path = Storage::disk($disk)->path($relative);

            if (is_file($path)) {
                return [
                    'disk' => $disk,
                    'absolute' => $path,
                    'relative' => $relative,
                ];
            }
        }

        return null;
    }

    /**
     * Hand the file to nginx (`X-Accel-Redirect`), or null when this
     * request has to be streamed by PHP after all.
     *
     * The handoff is only correct when ALL of these hold:
     *  - `media.accel.enabled` is on (the web server in front of PHP
     *    carries the `internal` location named by `media.accel.prefix`);
     *  - the file is on the PRIVATE `tracks` disk -- that is the
     *    directory the internal location aliases. An old track whose
     *    audio is still on the public disk is served from PHP.
     *
     * The response carries NO body and NO Content-Length: nginx
     * discards whatever PHP would have sent, takes the file from the
     * disk and sets the length, the validators and the ranges itself.
     * The Content-Type and the Content-Disposition of the download
     * travel with the header, so the browser still saves `<slug>.<ext>`.
     *
     * @param  array{disk: string, absolute: string, relative: string}  $location
     */
    private function accelResponse(Request $request, Track $track, array $location): ?Response
    {
        // The internal location aliases the PRIVATE disk only.
        if ($location['disk'] !== 'tracks') {
            return null;
        }

        // A download goes through the SECOND internal location (the
        // stream one is shaped with `limit_rate`): somebody who is
        // allowed to save a track should get it at their line speed.
        $prefix = $request->boolean('download')
            ? (string) config('media.accel.download_prefix', (string) config('media.accel.prefix', ''))
            : null;

        $response = $this->accelRedirect($location['relative'], (string) $track->mime_type, $track, $prefix);

        if ($response === null) {
            return null;
        }

        if ($request->boolean('download')) {
            // The owner-gated filename uses the track's slug so the
            // saved file is human-readable in the user's Downloads
            // folder. The Content-Disposition header is what makes the
            // BROWSER save rather than play; the bytes are the same
            // either way.
            $response->headers->set(
                'Content-Disposition',
                sprintf(
                    'attachment; filename="%s.%s"',
                    $track->slug,
                    $this->extensionFor($track->mime_type),
                ),
            );
            // A download is a one-shot, single-user action; it's safe
            // to disable caching so the next download is guaranteed to
            // come from the server. The directives the handoff applied
            // for the STREAM (public, max-age, immutable) are dropped
            // first, so a download is never cached at all.
            $response->headers->remove('Cache-Control');
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        }

        return $response;
    }

    /**
     * The bare handoff: a bodyless response carrying the
     * `X-Accel-Redirect` header (plus the content type and the cache
     * directives of the track), or null when this request has to be
     * streamed from PHP after all.
     *
     * The caller decides WHETHER the handoff is allowed for the file
     * it is about to serve (only the PRIVATE `tracks` disk is aliased
     * by the internal location); this method only builds it.
     */
    private function accelRedirect(string $relativePath, string $contentType, Track $track, ?string $prefix = null): ?Response
    {
        if (! config('media.accel.enabled')) {
            return null;
        }

        $uri = $this->accelUri($relativePath, $prefix ?? (string) config('media.accel.prefix', ''));

        if ($uri === null) {
            return null;
        }

        $response = new Response('', 200, [
            'Content-Type' => $contentType,
            'X-Accel-Redirect' => $uri,
        ]);

        // PHP must not claim a length of its own: nginx sets it from
        // the file it is about to send.
        $response->headers->remove('Content-Length');

        $this->applyCacheControl($response, $track);

        return $response;
    }

    /**
     * The internal URI nginx has to serve, or null when the stored
     * path cannot be turned into one.
     *
     * `audio_path` is relative to the disk root (`audio/<random>.mp3`),
     * so the URI is `<prefix><audio_path>`. Every segment is
     * url-encoded and a traversal segment (`.`, `..`, an empty one)
     * refuses the handoff -- the path comes from the database, but the
     * internal location must never be talked into resolving outside the
     * private directory.
     */
    private function accelUri(string $relativePath, string $prefix): ?string
    {
        if ($prefix === '' || ! str_starts_with($prefix, '/')) {
            return null;
        }

        $relative = $this->safeRelativePath($relativePath);

        if ($relative === null) {
            return null;
        }

        return rtrim($prefix, '/').'/'.implode('/', array_map('rawurlencode', explode('/', $relative)));
    }

    /**
     * Consume one download of the caller's hourly budget, or refuse
     * with a 429.
     *
     * `?download=1` hands out the ORIGINAL file in a single response,
     * so it gets a budget of its own (`media.stream.downloads_per_hour`,
     * keyed per account or per IP) on top of the route's
     * `throttle:audio-stream`. It is enforced HERE rather than as a
     * route middleware because the flag travels in the query string of
     * the same route as the stream.
     */
    private function hitDownloadBudget(Request $request): void
    {
        $key = 'audio-download:'.($request->user()?->getAuthIdentifier() ?? $request->ip());

        if (RateLimiter::tooManyAttempts($key, (int) config('media.stream.downloads_per_hour', 10))) {
            abort(429);
        }

        RateLimiter::hit($key, 3600);
    }

    /**
     * The stored path as a clean relative path, or null when it is
     * not one.
     *
     * `audio_path` comes from the database and is relative to the disk
     * root (`audio/<random>.mp3`). A traversal segment (`.`, `..`, an
     * empty one) or an absolute path is refused: the filesystem layer
     * would throw on it anyway, and the internal nginx location must
     * never be talked into resolving outside the private directory.
     */
    private function safeRelativePath(string $path): ?string
    {
        $relative = ltrim($path, '/');

        if ($relative === '') {
            return null;
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $relative;
    }

    /**
     * Stream a track's waveform peaks JSON.
     *
     * The peaks are derived from the audio, so they live on the
     * same private disk. The browser (WaveSurfer.js) fetches them
     * to draw the waveform, so this endpoint sits next to the audio
     * stream and applies the same visibility rule: public tracks
     * are readable by anyone, private tracks only by their owner
     * (404 for everybody else, so the existence of the track isn't
     * leaked).
     *
     * Like the audio, the file is handed to nginx when
     * `media.accel.enabled` is on.
     */
    public function peaks(Request $request, Track $track): Response
    {
        $denial = $this->visibilityDenial($track);

        if ($denial !== null) {
            self::logAudio404($request, 'peaks-visibility', self::trackContext($track) + ['denial' => $denial]);
            abort(404);
        }

        if ($track->waveform_path === null || $track->waveform_path === '') {
            self::logAudio404($request, 'peaks-no-waveform', self::trackContext($track));
            abort(404);
        }

        $location = $this->fileLocation($track->waveform_path);

        if ($location === null) {
            $this->logMissingFile($request, $track, 'peaks', (string) $track->waveform_path);
            abort(404);
        }

        // Same handoff as the audio: the peaks are small, but every
        // waveform on a page is one request, and a php-fpm worker
        // should not be reading a file nginx can send itself.
        if ($location['disk'] === 'tracks') {
            $accel = $this->accelRedirect($location['relative'], 'application/json', $track);

            if ($accel !== null) {
                return $accel;
            }
        }

        $response = response()->file(
            $location['absolute'],
            [
                'Content-Type' => 'application/json',
                'Accept-Ranges' => 'bytes',
            ],
        );

        $this->applyCacheControl($response, $track);

        return $response;
    }

    /**
     * Map a track's stored MIME type to a sensible file
     * extension for the `Content-Disposition: attachment`
     * filename. Falls back to `mp3` for anything we don't
     * recognize — the audio will still play / save
     * correctly, the user just gets a `.mp3` suffix on
     * the saved file.
     */
    private function extensionFor(string $mimeType): string
    {
        return match (strtolower($mimeType)) {
            'audio/mpeg' => 'mp3',
            'audio/mp4' => 'm4a',
            'audio/ogg' => 'ogg',
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'audio/flac', 'audio/x-flac' => 'flac',
            'audio/webm' => 'webm',
            default => 'mp3',
        };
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

    /**
     * WHY the track is not streamable by the current viewer, or null
     * when it is. TEMPORARY DIAGNOSTIC (the production /audio/ 404
     * hunt): the visibility rule with the failing condition NAMED, so
     * the `audio404` log can tell "the track is private" from "still
     * processing" from "persona blocked".
     */
    private function visibilityDenial(Track $track): ?string
    {
        $viewer = Auth::user();
        $isManager = $viewer !== null && $track->persona->isManagedBy($viewer);
        // The rule lives in the policy (`PersonaPolicy::moderate`).
        $isModerator = $viewer !== null
            && Gate::forUser($viewer)->allows('moderate', Persona::class);

        // A track whose waveform is not ready yet is hidden from
        // everybody (the `processed` global scope keeps it out of
        // every feed). A manager of the publishing persona may
        // still stream it: the audio file is on disk as soon as
        // the upload finishes, only the waveform is missing.
        if (! $track->isProcessed() && ! $isManager) {
            return 'not-processed';
        }

        // A BLOCKED persona's audio is public content gone dark:
        // its managers keep streaming it, and a moderator gets the
        // file for review. Everybody else is treated as if the
        // track were private.
        if ($track->persona->isBlocked()) {
            return $isManager || $isModerator ? null : 'persona-blocked';
        }

        if ($track->is_public) {
            return null;
        }

        return $isManager ? null : 'private-track';
    }

    /**
     * The owner can always download their own track (the
     * `is_downloadable` flag is about the public-facing
     * "Download" entry in the track card's More menu, not
     * about the audio file itself). Non-owners are gated
     * by the flag.
     */
    private function canDownload(Track $track): bool
    {
        $viewer = Auth::user();

        if ($viewer !== null && $track->persona->isManagedBy($viewer)) {
            return true;
        }

        return (bool) $track->is_downloadable;
    }

    // ------------------------------------------------------------------
    // TEMPORARY DIAGNOSTICS (the production /audio/ 404 hunt).
    //
    // Every point in the request that can answer 404 writes ONE
    // structured `audio404` line to the log naming WHY: visibility,
    // download-flag-off, file-missing, stat-failed, the peaks variants
    // — and, through the routes' `missing()` callbacks, the BINDING
    // failures that never reach this controller at all.
    //
    // A 404 with NO `audio404` line means the request never reached
    // PHP (a web-server-level 404). Remove this block once explained.
    // ------------------------------------------------------------------

    /**
     * One structured `audio404` log line.
     *
     * @param  array<string, mixed>  $context
     */
    private static function logAudio404(Request $request, string $reason, array $context = []): void
    {
        if (app()->environment('testing')) {
            return;
        }

        Log::warning('audio404', $context + [
            'reason' => $reason,
            'viewer' => Auth::id() === null ? 'guest' : 'user:'.Auth::id(),
            'ip' => $request->ip(),
            'uri' => $request->getRequestUri(),
        ]);
    }

    /**
     * The track's state at a glance — everything the 404 hunt needs to
     * tell "the track is private" from "the file is gone".
     *
     * @return array<string, mixed>
     */
    private static function trackContext(Track $track): array
    {
        return [
            'track_id' => $track->id,
            'slug' => $track->slug,
            'stream_key' => $track->stream_key,
            'is_public' => (bool) $track->is_public,
            'processed' => $track->isProcessed(),
            'persona_blocked' => $track->persona->isBlocked(),
        ];
    }

    private function logMissingFile(Request $request, Track $track, string $kind, string $storedPath): void
    {
        $relative = $this->safeRelativePath($storedPath);

        $context = $this->trackContext($track) + [
            'kind' => $kind,
            'stored_path' => $storedPath,
        ];

        if ($relative === null) {
            self::logAudio404($request, 'unsafe-stored-path', $context);

            return;
        }

        // The absolute paths both disks were probed at: one look at the
        // log tells whether the file is simply not in the container.
        self::logAudio404($request, 'file-missing', $context + [
            'probed_tracks_disk' => Storage::disk('tracks')->path($relative),
            'probed_public_disk' => Storage::disk('public')->path($relative),
        ]);
    }

    /**
     * The `audio.stream` route's `missing()` callback: the request
     * carried a VALID signature (the `signed` middleware ran before the
     * bindings) but the `stream_key` matched no row — this never
     * reaches `show()`. Classified so the log names the case: a
     * slug-shaped key is what the OLD bundle used to build client-side
     * (a 404 here on a slug that exists is the stale-bundle tell), an
     * unknown hex key is a bot's guess.
     */
    public static function streamKeyMissing(Request $request): never
    {
        $key = (string) $request->route('track');
        $hex = preg_match('/^[0-9a-f]{40}$/', $key) === 1;
        $known = Track::withoutGlobalScopes()->firstWhere('stream_key', $key);

        $reason = match (true) {
            $known !== null => 'key-exists-but-binding-missed',
            ! $hex && Track::withoutGlobalScopes()->where('slug', $key)->exists() => 'slug-known',
            ! $hex => 'slug-shaped-unknown',
            default => 'unknown-key',
        };

        self::logAudio404($request, 'binding', ['requested_key' => $key, 'case' => $reason]);
        abort(404);
    }

    /**
     * The `audio.peaks` route's `missing()` callback. The peaks bind on
     * the SLUG with both global scopes dropped, so a KNOWN slug always
     * binds — this fires for slugs that match no row at all.
     */
    public static function slugMissing(Request $request): never
    {
        $slug = (string) $request->route('track');

        self::logAudio404($request, 'binding', [
            'requested_slug' => $slug,
            'case' => Track::withoutGlobalScopes()->where('slug', $slug)->exists()
                ? 'slug-exists-but-binding-missed'
                : 'unknown-slug',
        ]);
        abort(404);
    }
}
