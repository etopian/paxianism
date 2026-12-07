<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Str;

/**
 * Finds the inline Alpine expressions of a Blade view.
 *
 * The scan is done on the SOURCE of the view: the Blade
 * constructs inside an attribute are replaced with a placeholder
 * (see `CspExpression::stripBlade()`), and the result is checked
 * against the grammar of the CSP-safe Alpine build.
 *
 * The rules:
 *   - a Blade comment (`{{-- ... --}}`) and an HTML comment are
 *     removed first -- they are documentation, not markup;
 *   - the attributes of a COMPONENT (`<flux:button ...>`) are
 *     treated as component props, so a `:href` on a `<flux:link>`
 *     is not mistaken for an Alpine binding;
 *   - only the attributes that carry an EXPRESSION are checked
 *     (`x-data`, `x-init`, `x-show`, `x-text`, `x-html`,
 *     `x-effect`, `x-on:*` and `x-bind:*`).
 */
final class BladeAlpineScanner
{
    /**
     * The expression attributes of a view.
     *
     * @return list<array{attribute: string, value: string, line: int}>
     */
    public static function expressions(string $view): array
    {
        $source = self::stripComments((string) file_get_contents($view));

        $found = [];

        preg_match_all(
            '/(?<name>[@:\w][\w@:.\-]*)\s*=\s*(?<quote>["\'])(?<value>.*?)\k<quote>/s',
            $source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        foreach ($matches as $match) {
            $name = $match['name'][0];
            $value = trim($match['value'][0]);

            if ($value === '') {
                continue;
            }

            $offset = $match['value'][1];
            $tag = self::enclosingTag($source, $offset);

            if (! CspExpression::isExpressionAttribute($name, self::isComponentTag($tag))) {
                continue;
            }

            $found[] = [
                'attribute' => $name,
                'value' => $value,
                'line' => substr_count(substr($source, 0, $offset), "\n") + 1,
            ];
        }

        return $found;
    }

    /**
     * The inline event handlers of a view.
     *
     * A plain `onclick="..."` attribute is a HTML event handler.
     * It is NOT an Alpine expression -- it is JavaScript in an
     * attribute, and a strict Content Security Policy blocks it
     * (`script-src` without `'unsafe-inline'` forbids inline event
     * handlers, no matter what they contain).
     *
     * The handlers therefore have to move into an Alpine scope
     * (`x-on:click="..."`).
     *
     * @return list<array{attribute: string, value: string, line: int}>
     */
    public static function inlineHandlers(string $view): array
    {
        $source = self::stripComments((string) file_get_contents($view));

        $found = [];

        preg_match_all(
            '/(?<![\w-])(?<name>on[a-z]+)\b\s*=\s*(?<quote>["\'])(?<value>.*?)\k<quote>/s',
            $source,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        foreach ($matches as $match) {
            $value = trim($match['value'][0]);

            if ($value === '') {
                continue;
            }

            $offset = $match['value'][1];

            $found[] = [
                'attribute' => $match['name'][0],
                'value' => $value,
                'line' => substr_count(substr($source, 0, $offset), "\n") + 1,
            ];
        }

        return $found;
    }

    /**
     * Blank out the comments of a Blade view.
     *
     * The comments are replaced with spaces (the line breaks are
     * kept), so the offsets and the line numbers of the remaining
     * markup stay exact.
     */
    private static function stripComments(string $source): string
    {
        return (string) preg_replace_callback(
            '/\{\{--.*?--\}\}|<!--.*?-->/s',
            static function (array $match): string {
                return (string) preg_replace('/[^\n]/', ' ', $match[0]);
            },
            $source,
        );
    }

    /**
     * The name of the tag the given offset sits in.
     */
    private static function enclosingTag(string $source, int $offset): string
    {
        $position = strrpos(substr($source, 0, $offset), '<');

        if ($position === false) {
            return '';
        }

        $rest = substr($source, $position + 1);

        if (! preg_match('/^(?<tag>[a-zA-Z][\w:.\-]*)/', $rest, $match)) {
            return '';
        }

        return $match['tag'];
    }

    /**
     * Whether the tag is a Blade component (and not a plain HTML
     * element). A component's `:attribute` is its own prop.
     */
    private static function isComponentTag(string $tag): bool
    {
        if ($tag === '') {
            return false;
        }

        return Str::contains($tag, ':') || Str::startsWith($tag, 'x-');
    }
}
