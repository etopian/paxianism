<?php

declare(strict_types=1);

namespace App\Concerns;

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
}
