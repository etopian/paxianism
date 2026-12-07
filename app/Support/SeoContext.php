<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The SEO metadata of the page that is being rendered.
 *
 * The page components fill it during their `render()` -- the
 * component renders BEFORE the layout, so the metadata is in place
 * by the time the head partial reads it.
 *
 * The payload lives in the REQUEST's attributes, not in the
 * container: the request is the one thing that is guaranteed to be
 * fresh for every page, so the metadata of one page can never
 * leak into the next one (a track's lyrics must not end up on
 * the search page). A long-lived container -- a test suite, an
 * Octane worker -- reuses the container, not the request.
 */
final class SeoContext
{
    /**
     * The key the payload is stored under.
     */
    private const ATTRIBUTE = 'paxianism.seo';

    /**
     * Set the metadata of the page.
     *
     * @param  array<string, mixed>  $payload
     */
    public function set(array $payload): void
    {
        $this->request()->attributes->set(self::ATTRIBUTE, $payload);
    }

    /**
     * The metadata of the page, or null.
     *
     * @return array<string, mixed>|null
     */
    public function payload(): ?array
    {
        $payload = $this->request()->attributes->get(self::ATTRIBUTE);

        return is_array($payload) ? $payload : null;
    }

    /**
     * Forget the metadata.
     */
    public function clear(): void
    {
        $this->request()->attributes->remove(self::ATTRIBUTE);
    }

    /**
     * The current request.
     */
    private function request(): Request
    {
        return request();
    }
}
