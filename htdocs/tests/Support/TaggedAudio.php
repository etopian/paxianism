<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Builds the TAGGED music files the tests need: an MP3 with ID3
 * tags and an EMBEDDED cover.
 *
 * The file is written by hand (an ID3v2.3 tag in front of a single
 * silent MPEG frame) so the fixture is tiny, deterministic and needs
 * no binary asset in the repository -- and so the test can state
 * exactly what the file carries.
 */
final class TaggedAudio
{
    /**
     * A 1x1 PNG -- the fallback when GD is not available.
     */
    public const COVER_BYTES = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /**
     * Write an MP3 with the given ID3 tags and an embedded cover.
     *
     * @param  array<string, string>  $tags  the tag name => the value
     * @param  string|null  $cover  the PNG bytes to embed (null: no cover)
     * @param  string|null  $coverMime  the mime type of the embedded cover
     * @return string the path of the written file
     */
    public static function withTags(string $path, array $tags, ?string $cover = null, string $coverMime = 'image/png'): string
    {
        $frames = '';

        foreach ($tags as $name => $value) {
            $frames .= self::frame(strtoupper($name), self::frameData(strtoupper($name), $value));
        }

        if ($cover !== null) {
            $frames .= self::frame('APIC', "\x00".$coverMime."\x00".chr(3)."\x00".$cover);
        }

        // The ID3v2 header: "ID3", the version (2.3), the flags and
        // the SYNCSAFE size of the tag.
        $header = 'ID3'."\x03\x00"."\x00".self::syncsafe(strlen($frames));

        // One MPEG-1 Layer III frame (128 kbps, 44.1 kHz) of silence.
        $audio = "\xFF\xFB\x90\x00".str_repeat("\x00", 413);

        file_put_contents($path, $header.$frames.$audio);

        return $path;
    }

    /**
     * The bytes of the cover the fixture embeds.
     *
     * A real PNG, drawn with GD -- a hand-made base64 blob tends to
     * be a broken image (the header reads, the pixels do not), and
     * the browser then shows nothing at all.
     *
     * TWO colours on purpose: the card's gradient is derived from
     * the two most prominent pixel clusters, and the extractor
     * needs BOTH of them (a single-colour image has one cluster and
     * no palette).
     */
    public static function coverBytes(): string
    {
        $image = imagecreatetruecolor(32, 32);

        if ($image === false) {
            return (string) base64_decode(self::COVER_BYTES, true);
        }

        $rose = imagecolorallocate($image, 244, 63, 94);
        $violet = imagecolorallocate($image, 139, 92, 246);

        imagefilledrectangle($image, 0, 0, 15, 31, $rose);
        imagefilledrectangle($image, 16, 0, 31, 31, $violet);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    /**
     * The data of one frame.
     *
     * The text frames carry the encoding byte and the text; the
     * COMMENT frame carries the language as well ("eng") and a
     * terminator before the text.
     */
    private static function frameData(string $name, string $value): string
    {
        if ($name === 'COMM') {
            return "\x00".'eng'."\x00".$value;
        }

        return "\x00".$value;
    }

    /**
     * One ID3v2 frame: the id, the size, the flags and the data.
     */
    private static function frame(string $id, string $data): string
    {
        return $id.pack('N', strlen($data))."\x00\x00".$data;
    }

    /**
     * A SYNCSAFE integer (seven bits per byte) -- the size the
     * ID3v2 header carries.
     */
    private static function syncsafe(int $size): string
    {
        return chr(($size >> 21) & 0x7F)
            .chr(($size >> 14) & 0x7F)
            .chr(($size >> 7) & 0x7F)
            .chr($size & 0x7F);
    }
}
