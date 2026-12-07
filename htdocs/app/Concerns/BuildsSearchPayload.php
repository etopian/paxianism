<?php

declare(strict_types=1);

namespace App\Concerns;

/**
 * Helpers for the models that are indexed for the search
 * (Laravel Scout / Typesense).
 *
 * The index holds plain values: a string, a number or a list of
 * strings. Anything else (a relation, a Carbon instance, a nested
 * array) would have to be flattened before it can be stored, so the
 * payloads of the searchable models share these two helpers.
 */
trait BuildsSearchPayload
{
    /**
     * The searchable strings of a JSON array column.
     *
     * The column is filled by the browser, so it can hold anything:
     * numbers, nested arrays, nulls. Typesense only takes strings,
     * and a null would break the field.
     *
     * @param  array<int, mixed>|null  $values
     * @return array<int, string>
     */
    protected function searchableStrings(?array $values): array
    {
        return array_values(array_filter(
            array_map(
                static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '',
                $values ?? []
            ),
            static fn (string $value): bool => $value !== ''
        ));
    }

    /**
     * A timestamp as the number Typesense stores.
     */
    protected function searchableTimestamp(mixed $value): int
    {
        return $value instanceof \DateTimeInterface ? (int) $value->getTimestamp() : 0;
    }
}
