<?php

declare(strict_types=1);

namespace App\Concerns;

use RuntimeException;

/**
 * The one-shot guard of the database seeder.
 *
 * Seeding is a destructive operation on a database that already
 * holds data, so it must not happen twice by accident -- a second
 * `php artisan db:seed` (or a `migrate --seed` in a deploy script)
 * would try to write the demo rows on top of the existing ones.
 *
 * The guard is a MARKER FILE in the application root
 * (`base_path('.seeded')`, i.e. `htdocs/.seeded` -- deliberately
 * NOT in the document root `public/`, where a web server could
 * serve it):
 *
 * - a seeder using this trait refuses to run while the file
 *   exists, and says how to unlock it;
 * - a successful run writes the file, so the next one refuses;
 * - an operator who wants to seed again deletes the file by hand.
 *
 * The file is written LAST, so a run that failed half-way leaves
 * no marker behind and can simply be repeated.
 */
trait GuardsAgainstReseeding
{
    /**
     * The name of the marker file, relative to the application root.
     */
    public const SEEDED_MARKER = '.seeded';

    /**
     * The absolute path of the marker file.
     */
    protected function seededMarkerPath(): string
    {
        return base_path(self::SEEDED_MARKER);
    }

    /**
     * Whether the database has already been seeded.
     */
    protected function hasAlreadyBeenSeeded(): bool
    {
        return file_exists($this->seededMarkerPath());
    }

    /**
     * Refuse to seed a database that carries the marker file.
     *
     * @throws RuntimeException when `base_path('.seeded')` exists.
     */
    protected function guardAgainstReseeding(): void
    {
        $path = $this->seededMarkerPath();

        if (! file_exists($path)) {
            return;
        }

        throw new RuntimeException(
            'The database has already been seeded: '.$path.' exists. '
            .'Delete that file to seed again.'
        );
    }

    /**
     * Write the marker file, so the next run refuses.
     */
    protected function markDatabaseAsSeeded(): void
    {
        $path = $this->seededMarkerPath();

        $written = file_put_contents(
            $path,
            'Written by the database seeder on '.date('c').PHP_EOL
            .'Delete this file to seed the database again.'.PHP_EOL
        );

        if ($written === false) {
            throw new RuntimeException('Could not write the seeder marker file: '.$path);
        }
    }
}
