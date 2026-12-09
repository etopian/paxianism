<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Support\AudioMetadata;
use Tests\Support\TaggedAudio;
use Tests\TestCase;

/**
 * The metadata reader behind "fill the upload form from the file".
 *
 * The reader (getID3) tells the app what the music file already
 * knows: its title, its artist, its album, its genre -- and the
 * cover that is EMBEDDED in it.
 */
final class AudioMetadataTest extends TestCase
{
    public function test_it_reads_the_tags_of_a_music_file(): void
    {
        $path = TaggedAudio::withTags(
            $this->fixturePath('tagged.mp3'),
            [
                'TIT2' => 'Midnight Drive',
                'TPE1' => 'Ali Hassan',
                'TALB' => 'Night Drive',
                'TCON' => 'Electronic',
                'TYER' => '2026',
                'COMM' => 'A late night drive.',
            ],
        );

        $metadata = AudioMetadata::read($path);

        $this->assertNotNull($metadata);
        $this->assertSame('Midnight Drive', $metadata->title);
        $this->assertSame('Ali Hassan', $metadata->artist);
        $this->assertSame('Night Drive', $metadata->album);
        $this->assertSame('Electronic', $metadata->genre);
        $this->assertSame('2026', $metadata->year);
        $this->assertSame('A late night drive.', $metadata->comment);
    }

    public function test_it_reads_the_embedded_cover(): void
    {
        $path = TaggedAudio::withTags(
            $this->fixturePath('with-cover.mp3'),
            ['TIT2' => 'Midnight Drive'],
            TaggedAudio::coverBytes(),
        );

        $metadata = AudioMetadata::read($path);

        $this->assertNotNull($metadata);
        $this->assertSame('image/png', $metadata->artworkMime);
        $this->assertSame(TaggedAudio::coverBytes(), $metadata->artworkBytes);
    }

    public function test_a_file_without_a_cover_has_no_artwork(): void
    {
        $path = TaggedAudio::withTags(
            $this->fixturePath('no-cover.mp3'),
            ['TIT2' => 'Midnight Drive'],
        );

        $metadata = AudioMetadata::read($path);

        $this->assertNotNull($metadata);
        $this->assertNull($metadata->artworkBytes);
        $this->assertNull($metadata->artworkMime);
    }

    public function test_a_file_without_tags_has_no_metadata(): void
    {
        // A file that is not music at all: the reader must not make
        // anything up.
        $path = $this->fixturePath('not-music.mp3');
        file_put_contents($path, str_repeat('this is not an audio file', 20));

        $metadata = AudioMetadata::read($path);

        $this->assertNull($metadata);
    }

    public function test_a_missing_file_has_no_metadata(): void
    {
        $this->assertNull(AudioMetadata::read($this->fixturePath('does-not-exist.mp3')));
    }

    /**
     * A path inside the test's own temp directory (removed again by
     * the base test case).
     */
    private function fixturePath(string $name): string
    {
        $directory = storage_path('app/testing/audio-fixtures');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        return $directory.'/'.$name;
    }
}
