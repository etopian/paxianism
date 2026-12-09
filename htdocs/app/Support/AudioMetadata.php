<?php

declare(strict_types=1);

namespace App\Support;

use getID3;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The metadata of an uploaded AUDIO FILE.
 *
 * A music file carries its own information: an MP3 has ID3 tags (the
 * title, the artist, the album, the year, the genre, a comment) and
 * often an EMBEDDED COVER (the album art). The upload form reads
 * them with getID3 (`james-heinrich/getid3`) and fills the empty
 * fields, so the artist does not retype what the file already says.
 *
 * The reader is deliberately defensive:
 *   - only the modules that can carry TAGS are analyzed (getID3's
 *     default is to analyze EVERYTHING, which is slow and hungry);
 *   - a file getID3 cannot read is not an error -- the form simply
 *     stays empty (the upload itself must never fail because of a
 *     tag the app does not need);
 *   - the artwork is returned as raw bytes with its MIME type, and
 *     the CALLER decides what to do with it (the upload form turns
 *     it into the track's cover).
 *
 * The shape of getID3's answer (v1.9):
 *   - `$info['tags']['id3v2']['title']` -- the tags, per container,
 *     per name, as a LIST of values;
 *   - `$info['comments']['picture']` -- the attached pictures (the
 *     binary data, the image's mime type and its kind).
 */
final class AudioMetadata
{
    /**
     * The getID3 file modules the reader loads. The list is short
     * on purpose: the containers a music file can be in. Everything
     * else (lyrics, chapters, playlists, the exotic video codecs)
     * is skipped -- the app wants the title, the artist and the
     * cover, nothing else. The TAG modules (ID3v1, ID3v2, APE,
     * Lyrics3) are always on: they are what the reader is for.
     *
     * @var list<string>
     */
    private const MODULES = [
        'mpeg',
        'flac',
        'ogg',
        'riff',
        'quicktime',
        'isobmff',
        'matroska',
        'asf',
        'ape',
    ];

    /**
     * @param  string|null  $artworkBytes  the raw image bytes
     * @param  string|null  $artworkMime  the image's MIME type
     */
    private function __construct(
        public readonly ?string $title,
        public readonly ?string $artist,
        public readonly ?string $album,
        public readonly ?string $year,
        public readonly ?string $genre,
        public readonly ?string $comment,
        public readonly ?string $artworkBytes,
        public readonly ?string $artworkMime,
    ) {}

    /**
     * Read the metadata of a file on the local disk.
     *
     * Returns null when the file cannot be read at all (a missing
     * file, a corrupt one) -- the caller then simply leaves the
     * form alone.
     */
    public static function read(string $path): ?self
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        try {
            $reader = new getID3;

            // Only the containers a music file comes in -- the
            // default analyzes every format getID3 knows, which
            // takes seconds on a large file and reads data the app
            // never looks at.
            $reader->setOption([
                'modules' => self::MODULES,
                // The tag cache is off: the app reads a handful of
                // files and the cache would only add a write.
                'cache' => false,
            ]);

            $info = $reader->analyze($path);

            if ($info === []) {
                return null;
            }

            $tags = self::tagsOf($info);

            $metadata = new self(
                title: self::text($tags, 'title'),
                artist: self::text($tags, 'artist'),
                album: self::text($tags, 'album'),
                year: self::text($tags, 'year'),
                genre: self::text($tags, 'genre'),
                comment: self::text($tags, 'comment'),
                artworkBytes: self::artworkBytes($info),
                artworkMime: self::artworkMime($info),
            );

            // A file that says NOTHING (no tags, no cover) is the
            // same as a file that cannot be read: there is nothing
            // to fill, and the caller leaves the form alone.
            return $metadata->isEmpty() ? null : $metadata;
        } catch (Throwable $e) {
            // A tag the app does not need must never fail an upload.
            Log::warning('AudioMetadata: could not read the file metadata', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Whether the file said nothing at all.
     */
    public function isEmpty(): bool
    {
        return $this->title === null
            && $this->artist === null
            && $this->album === null
            && $this->year === null
            && $this->genre === null
            && $this->comment === null
            && $this->artworkBytes === null;
    }

    /**
     * The tags of the file, per container.
     *
     * @param  array<string, mixed>  $info
     * @return array<string, mixed>
     */
    private static function tagsOf(array $info): array
    {
        $tags = $info['tags'] ?? [];

        return is_array($tags) ? $tags : [];
    }

    /**
     * The first non-empty value of a tag.
     *
     * The tags are nested per CONTAINER (`id3v2`, `id3v1`, `ape`,
     * ...) and per name, and every value is a LIST -- several
     * artists, several genres. The first container that carries the
     * name wins, and inside it the first value.
     *
     * @param  array<string, mixed>  $tags
     */
    private static function text(array $tags, string $name): ?string
    {
        foreach ($tags as $container) {
            if (! is_array($container)) {
                continue;
            }

            $value = $container[$name] ?? null;

            if (is_array($value)) {
                $value = $value[0] ?? null;
            }

            if (! is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * The bytes of the embedded cover, if the file carries one.
     *
     * @param  array<string, mixed>  $info
     */
    private static function artworkBytes(array $info): ?string
    {
        $picture = self::frontCover($info);

        if ($picture === null) {
            return null;
        }

        $data = $picture['data'] ?? null;

        if (! is_string($data) || $data === '') {
            return null;
        }

        return $data;
    }

    /**
     * The MIME type of the embedded cover.
     *
     * @param  array<string, mixed>  $info
     */
    private static function artworkMime(array $info): ?string
    {
        $picture = self::frontCover($info);

        if ($picture === null) {
            return null;
        }

        $mime = $picture['image_mime'] ?? null;

        if (! is_string($mime) || $mime === '') {
            return null;
        }

        return $mime;
    }

    /**
     * The FRONT COVER of the file, if there is one.
     *
     * The pictures live in `$info['comments']['picture']` -- a list.
     * The front cover is the one the app wants: a back cover or a
     * band photo would be a strange album art.
     *
     * @param  array<string, mixed>  $info
     * @return array<string, mixed>|null
     */
    private static function frontCover(array $info): ?array
    {
        $pictures = $info['comments']['picture'] ?? null;

        if (! is_array($pictures)) {
            return null;
        }

        $fallback = null;

        foreach ($pictures as $picture) {
            if (! is_array($picture)) {
                continue;
            }

            $kind = $picture['picturetype'] ?? null;

            if ($kind === 'Cover (front)') {
                return $picture;
            }

            // A picture without a kind is treated as the front one
            // (some encoders do not write the type).
            if ($fallback === null && ($kind === null || $kind === '')) {
                $fallback = $picture;
            }
        }

        return $fallback;
    }
}
