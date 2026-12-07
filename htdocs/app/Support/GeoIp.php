<?php

declare(strict_types=1);

namespace App\Support;

use MaxMind\Db\Reader;

/**
 * The country of an IP address.
 *
 * The lookup uses the **GeoLite2 country database** (MaxMind), which
 * ships with the project in `resources/geoip/`. The file is compressed
 * on disk; it is unpacked once into the storage directory and read
 * from there.
 *
 * Only the COUNTRY is resolved -- the city is a coarse name that comes
 * from the proxy (a header), never from a database. The address
 * itself is never stored: it is looked up and thrown away.
 *
 * The lookup is best effort. A missing database, an address that is
 * not in it (a private range, a reserved one) or a broken file all
 * answer "unknown", and the play is still counted.
 */
final class GeoIp
{
    /**
     * The compressed database that ships with the project.
     */
    public const DATABASE_FILE = 'GeoLite2-Country.mmdb.gz';

    /**
     * The name of the unpacked database in the storage directory.
     */
    public const UNPACKED_DATABASE_FILE = 'GeoLite2-Country.mmdb';

    /**
     * The reader is expensive to open and safe to share: it only
     * reads the file.
     */
    private ?Reader $reader = null;

    private bool $readerTried = false;

    public function __construct(
        private readonly ?string $sourcePath = null,
        private readonly ?string $cachePath = null,
    ) {}

    /**
     * The country of an address.
     *
     * @return array{code: string, name: string}|null
     */
    public function country(?string $ip): ?array
    {
        if ($ip === null || trim($ip) === '') {
            return null;
        }

        $reader = $this->reader();

        if ($reader === null) {
            return null;
        }

        try {
            $record = $reader->get(trim($ip));
        } catch (\Throwable) {
            // An address that is not an address, or a database that
            // does not know it.
            return null;
        }

        if (! is_array($record)) {
            return null;
        }

        $country = $record['country'] ?? null;

        if (! is_array($country)) {
            return null;
        }

        $code = $country['iso_code'] ?? null;

        if (! is_string($code) || trim($code) === '') {
            return null;
        }

        $code = strtoupper(trim($code));
        $names = $country['names'] ?? [];
        $name = is_array($names) && is_string($names['en'] ?? null) ? $names['en'] : null;

        return [
            'code' => $code,
            'name' => $name !== null && $name !== '' ? $name : $this->countryName($code),
        ];
    }

    /**
     * The English name of a country code ("EG" -> "Egypt").
     *
     * The name of the database is used when it has one; the intl
     * extension is the fallback for a code the database does not know.
     */
    public function countryName(string $code): string
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return '';
        }

        if (class_exists(\Locale::class)) {
            try {
                $name = \Locale::getDisplayRegion('-'.$code, 'en');

                if (is_string($name) && $name !== $code) {
                    return $name;
                }
            } catch (\Throwable) {
                // Fall through to the raw code.
            }
        }

        return $code;
    }

    /**
     * Whether the database is there and can be read.
     */
    public function isAvailable(): bool
    {
        return $this->reader() !== null;
    }

    /**
     * The reader, opened on first use.
     */
    private function reader(): ?Reader
    {
        if ($this->readerTried) {
            return $this->reader;
        }

        $this->readerTried = true;

        $path = $this->databasePath();

        if ($path === null) {
            return null;
        }

        try {
            $this->reader = new Reader($path);
        } catch (\Throwable) {
            $this->reader = null;
        }

        return $this->reader;
    }

    /**
     * The uncompressed database, unpacked on first use.
     */
    private function databasePath(): ?string
    {
        $source = $this->sourcePath ?? config('analytics.geoip.source');

        if (! is_string($source) || ! is_file($source)) {
            return null;
        }

        $cache = $this->cachePath ?? config('analytics.geoip.cache');

        if (! is_string($cache) || $cache === '') {
            return null;
        }

        if (is_file($cache)) {
            return $cache;
        }

        return $this->unpack($source, $cache);
    }

    /**
     * Unpack the compressed database into the cache.
     */
    private function unpack(string $source, string $cache): ?string
    {
        $directory = dirname($cache);

        if (! is_dir($directory) && ! @mkdir($directory, 0o755, true) && ! is_dir($directory)) {
            // A read-only storage: fall back to the temporary
            // directory, which is always writable.
            $cache = sys_get_temp_dir().'/'.basename($cache);

            if (is_file($cache)) {
                return $cache;
            }

            $directory = dirname($cache);

            if (! is_dir($directory) && ! @mkdir($directory, 0o755, true) && ! is_dir($directory)) {
                return null;
            }
        }

        $contents = @file_get_contents($source);

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        $unpacked = @gzdecode($contents);

        if (! is_string($unpacked) || $unpacked === '') {
            return null;
        }

        // Write to a temporary name and move it into place, so a
        // failed write never leaves a half file behind.
        $temporary = $cache.'.'.getmypid().'.tmp';

        if (@file_put_contents($temporary, $unpacked) === false) {
            @unlink($temporary);

            return null;
        }

        if (! @rename($temporary, $cache)) {
            @unlink($temporary);

            return null;
        }

        return $cache;
    }
}
