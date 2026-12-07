<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The field handling shared by the event actions
 * (`CreateEvent` and `UpdateEvent`).
 *
 * Both actions write the same columns, so both must agree on
 * what a valid value is: the title is trimmed and length
 * checked, the dates are parsed from the `Y-m-d\TH:i` shape a
 * `datetime-local` input posts, and an empty text field is
 * stored as NULL rather than as an empty string.
 */
trait NormalizesEventAttributes
{
    /**
     * Trim the title and refuse one that does not fit the
     * column. SQLite ignores the column length, so without this
     * check an over-long title would only blow up on MySQL /
     * Postgres.
     */
    protected function normaliseEventTitle(string $title): string
    {
        $title = trim($title);

        if (mb_strlen($title) > 255) {
            throw ValidationException::withMessages([
                'title' => [__('The event title may not be longer than 255 characters.')],
            ]);
        }

        return $title;
    }

    /**
     * Parse a `Y-m-d\TH:i` value (what a `datetime-local` input
     * posts) into a Carbon instance.
     */
    protected function parseEventDate(string $value): Carbon
    {
        $parsed = Carbon::createFromFormat('Y-m-d\TH:i', $value);

        if ($parsed === null) {
            throw ValidationException::withMessages([
                'starts_at' => [__('The date and time are not valid.')],
            ]);
        }

        return $parsed;
    }

    /**
     * The end of the event, or NULL when it has no fixed end.
     */
    protected function normaliseEventEnd(?string $value, Carbon $startsAt): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $endsAt = $this->parseEventDate($value);

        if ($endsAt->lessThan($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => [__('The event cannot end before it starts.')],
            ]);
        }

        return $endsAt;
    }

    /**
     * Trim a value and turn an empty string into NULL.
     */
    protected function cleanEventField(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Clean the list of extra links.
     *
     * A row without a url is dropped (it is a row the artist
     * started and left empty), the label is trimmed and capped, and
     * the url has to be an http(s) url -- the links end up in an
     * `href`, so a `javascript:` url has no place here.
     *
     * At most `Event::MAX_LINKS` links are kept; the rest are
     * dropped.
     *
     * @param  array<int, mixed>|null  $links
     * @return list<array{label: string, url: string}>|null
     */
    protected function normaliseEventLinks(?array $links): ?array
    {
        if ($links === null || $links === []) {
            return null;
        }

        $clean = [];

        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }

            $url = $this->cleanEventField(
                is_string($link['url'] ?? null) ? $link['url'] : null,
            );

            // An empty row: the artist started a link and left it
            // alone. It is not an error, it is just not a link.
            if ($url === null) {
                continue;
            }

            if (! $this->isSafeEventUrl($url)) {
                throw ValidationException::withMessages([
                    'eventLinks' => [__('The links have to be http or https addresses.')],
                ]);
            }

            $label = $this->cleanEventField(
                is_string($link['label'] ?? null) ? $link['label'] : null,
            );

            $clean[] = [
                'label' => $label !== null ? mb_substr($label, 0, 60) : __('Link'),
                'url' => $url,
            ];

            if (count($clean) >= Event::MAX_LINKS) {
                break;
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * Whether a link is an address the browser may follow.
     */
    protected function isSafeEventUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }
}
