<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The main artist may not be a SELF-REFERENCE.
 *
 * "Me" is what an artist types when the track is their own -- and
 * it ends up on the track card, on the track page and in the page
 * titles as the artist's name, where it tells the visitor
 * absolutely nothing ("Freem by Me"). The persona's own name is
 * what belongs there, and a track with an EMPTY artist field falls
 * back to it.
 *
 * The rule reads the comma separated list the form posts, so a
 * real collaborator ("Ali Hassan, Me") is refused as well -- the
 * self-reference has to go, not the whole list.
 */
class NoSelfReference implements ValidationRule
{
    /**
     * The names that are a self-reference.
     *
     * They are compared in lower case, after the whitespace and
     * the trailing punctuation are stripped.
     *
     * @var list<string>
     */
    private const FORBIDDEN = [
        'me',
        'myself',
        'my self',
        'self',
        'me myself',
    ];

    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        foreach (explode(',', $value) as $part) {
            $name = trim($part);

            if ($name === '') {
                continue;
            }

            if (! in_array($this->normalise($name), self::FORBIDDEN, true)) {
                continue;
            }

            $fail(__('Write the name of the artist instead of ":name".', [
                'name' => $name,
            ]));

            return;
        }
    }

    /**
     * The name in the shape the list is compared in: lower case,
     * without the surrounding whitespace and without a trailing
     * full stop ("Me." is still "Me").
     */
    private function normalise(string $name): string
    {
        $name = mb_strtolower(trim($name));

        return rtrim($name, '.!');
    }
}
