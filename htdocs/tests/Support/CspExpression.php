<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * A validator for the inline Alpine expressions of a Blade view.
 *
 * With `livewire.csp_safe` on, Livewire ships the CSP-safe build of
 * Alpine (the one that does not use `eval`). Its expression parser
 * understands a SMALL language:
 *
 *   - literals (numbers, strings, `true`, `false`, `null`, `undefined`);
 *   - identifiers and member access (`foo`, `foo.bar`, `foo[0]`);
 *   - calls (`foo(1)`, `$wire.method()`);
 *   - the usual operators, the ternary and a single assignment;
 *   - array and object LITERALS (`{ key: value }` -- the values are
 *     expressions, the keys are names).
 *
 * It does NOT understand:
 *
 *   - a function body (`init() { ... }`) -- an object literal's
 *     properties must be `name: expression`;
 *   - an arrow function (`() => ...`);
 *   - `new`;
 *   - more than one statement (`a = 1; b = 2`).
 *
 * An expression the parser cannot read is a runtime error in the
 * browser, and the control it drives silently stops working. This
 * class mirrors the grammar exactly, so the test suite can tell --
 * BEFORE the page is loaded -- which attributes would break.
 *
 * The grammar lives in `vendor/livewire/livewire/dist/livewire.csp.js`
 * (the `Tokenizer` and the `Parser` of the CSP-safe Alpine build).
 */
final class CspExpression
{
    /**
     * The Blade constructs that are resolved before the browser sees
     * the attribute. They are replaced with a placeholder so the
     * expression around them still parses.
     */
    private const PLACEHOLDERS = [
        '@js' => '__csp_js',
        '@php' => '__csp_php',
    ];

    /**
     * The attributes whose value is an EXPRESSION (as opposed to a
     * class list, a property path or a name).
     *
     * @var list<string>
     */
    private const EXPRESSION_ATTRIBUTES = [
        'x-data',
        'x-init',
        'x-show',
        'x-text',
        'x-html',
        'x-effect',
        'x-if',
        'x-model',
    ];

    /**
     * Whether the expression is understood by the CSP-safe Alpine
     * parser.
     */
    public static function isSupported(string $expression): bool
    {
        return self::reason($expression) === null;
    }

    /**
     * Why the expression is NOT understood -- null when it is fine.
     */
    public static function reason(string $expression): ?string
    {
        $stripped = self::stripBlade($expression);

        try {
            (new self($stripped))->parse();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Replace the Blade constructs with a placeholder.
     *
     * The placeholder is an IDENTIFIER, so it can stand in for both a
     * PHP value (`{{ $slug }}`) and a JSON-encoded value
     * (`@js($list)`) without changing the shape of the expression.
     */
    public static function stripBlade(string $expression): string
    {
        // {{ ... }} and {!! ... !!}}
        $expression = (string) preg_replace('/\{\{.*?\}\}/s', '__csp_php', $expression);
        $expression = (string) preg_replace('/\{!!.*?!!\}/s', '__csp_php', $expression);

        // @js(...) / @php(...) -- the parentheses may be nested.
        foreach (array_keys(self::PLACEHOLDERS) as $directive) {
            $expression = self::replaceDirective($expression, $directive);
        }

        return $expression;
    }

    /**
     * The browser globals the CSP-safe Alpine build does NOT know.
     *
     * The evaluator of the CSP build resolves an identifier against
     * the Alpine scope (the data stack and the magics) -- the
     * browser globals are NOT part of it. An expression that uses
     * one of them fails at runtime with "Undefined variable: X",
     * and with it the WHOLE Alpine scope: the waveform of a track
     * page disappears, the play button stops working, and the only
     * sign of it is a line in the browser console.
     *
     * @var list<string>
     */
    private const BROWSER_GLOBALS = [
        'window', 'document', 'globalThis', 'self', 'top', 'parent', 'frames',
        'JSON', 'Object', 'Array', 'Math', 'Number', 'String', 'Boolean',
        'Date', 'RegExp', 'Error', 'TypeError', 'Promise', 'Symbol', 'Map', 'Set',
        'WeakMap', 'WeakSet', 'Proxy', 'Reflect', 'Intl', 'BigInt',
        'parseInt', 'parseFloat', 'isNaN', 'isFinite', 'encodeURIComponent',
        'decodeURIComponent', 'encodeURI', 'decodeURI', 'eval', 'Function',
        'setTimeout', 'setInterval', 'clearTimeout', 'clearInterval',
        'requestAnimationFrame', 'cancelAnimationFrame', 'queueMicrotask',
        'fetch', 'XMLHttpRequest', 'EventSource', 'WebSocket',
        'localStorage', 'sessionStorage', 'navigator', 'location', 'history',
        'screen', 'alert', 'confirm', 'prompt', 'crypto', 'performance',
        'console', 'debugger',
        'CustomEvent', 'Event', 'EventTarget', 'MessageChannel', 'Worker',
        'URL', 'URLSearchParams', 'Blob', 'File', 'FileReader', 'FormData',
        'Headers', 'Request', 'Response', 'AbortController', 'TextEncoder',
        'TextDecoder', 'Image', 'Audio', 'HTMLImageElement', 'structuredClone',
        'IntersectionObserver', 'MutationObserver', 'ResizeObserver',
        'getComputedStyle', 'requestIdleCallback', 'matchMedia',
        // The APP's OWN window helpers. They are no more resolvable
        // than the browser globals: the evaluator looks at the
        // Alpine scope, and a helper on `window` is not part of
        // it. `x-on:click="copyToClipboard(...)"` fails with
        // "Undefined variable: copyToClipboard" -- the button does
        // nothing and the only sign of it is a line in the console.
        //
        // (A name that is ALSO a method of the scope -- `initials`
        // in the comment composer -- is fine and must NOT be listed
        // here: the scope's method wins.)
        'copyToClipboard', 'dispatchAppEvent',
    ];

    /**
     * The identifiers an expression uses.
     *
     * They are the names the evaluator has to resolve: the scope's
     * own properties, the Alpine magics (`$wire`, `$store`, ...) or
     * a browser global -- and the last one is not there.
     *
     * @return list<string>
     */
    public static function identifiers(string $expression): array
    {
        $stripped = self::stripBlade($expression);

        $identifiers = [];

        foreach (self::tokenize($stripped) as $token) {
            if ($token['type'] !== 'IDENTIFIER') {
                continue;
            }

            $identifiers[$token['value']] = true;
        }

        return array_keys($identifiers);
    }

    /**
     * The browser globals an expression uses.
     *
     * @return list<string>
     */
    public static function browserGlobals(string $expression): array
    {
        return array_values(array_intersect(
            self::identifiers($expression),
            self::BROWSER_GLOBALS,
        ));
    }

    /**
     * Whether the attribute name carries an Alpine EXPRESSION.
     *
     * The Flux components (and every other Blade component) have
     * their own `:attribute` props, so a `:href` on a `<flux:link>`
     * is a Flux prop and not an Alpine binding.
     */
    public static function isExpressionAttribute(string $name, bool $insideComponent = false): bool
    {
        if (in_array(strtolower($name), self::EXPRESSION_ATTRIBUTES, true)) {
            return true;
        }

        if (str_starts_with(strtolower($name), 'x-on:')) {
            return true;
        }

        if (str_starts_with(strtolower($name), 'x-bind:')) {
            return true;
        }

        // The Alpine shorthand `:class="..."` -- only on a plain HTML
        // element. On a component it is the component's own prop.
        return str_starts_with($name, ':') && ! $insideComponent;
    }

    /**
     * Replace a directive and its (possibly nested) argument.
     */
    private static function replaceDirective(string $expression, string $directive): string
    {
        $placeholder = self::PLACEHOLDERS[$directive];

        while (true) {
            $position = strpos($expression, $directive.'(');

            if ($position === false) {
                return $expression;
            }

            // The argument may contain parentheses, so the closing
            // one has to be found by counting.
            $depth = 0;
            $length = strlen($expression);
            $closing = null;

            for ($i = $position + strlen($directive); $i < $length; $i++) {
                $char = $expression[$i];

                if ($char === '(') {
                    $depth++;
                } elseif ($char === ')') {
                    $depth--;

                    if ($depth === 0) {
                        $closing = $i;
                        break;
                    }
                }
            }

            if ($closing === null) {
                // Unbalanced -- leave it alone; the expression will
                // fail to parse and the test will report it.
                return $expression;
            }

            $expression = substr($expression, 0, $position)
                .$placeholder
                .substr($expression, $closing + 1);
        }
    }

    /**
     * @var list<array{type: string, value: string}>
     */
    private array $tokens;

    private int $position = 0;

    private function __construct(string $expression)
    {
        $this->tokens = self::tokenize($expression);
    }

    /**
     * Mirror of the CSP-safe Alpine tokenizer.
     *
     * @return list<array{type: string, value: string}>
     */
    private static function tokenize(string $input): array
    {
        $tokens = [];
        $length = strlen($input);
        $position = 0;

        $keywords = ['true', 'false', 'null', 'undefined', 'new', 'typeof', 'void', 'delete', 'in', 'instanceof'];
        $operators = ['===', '!==', '==', '!=', '<=', '>=', '&&', '||', '++', '--'];

        while ($position < $length) {
            $char = $input[$position];

            if (trim($char) === '') {
                $position++;

                continue;
            }

            // A line comment.
            if ($char === '/' && ($input[$position + 1] ?? '') === '/') {
                while ($position < $length && $input[$position] !== "\n") {
                    $position++;
                }

                continue;
            }

            // A number.
            if (ctype_digit($char)) {
                $start = $position;
                $hasDecimal = false;

                while ($position < $length) {
                    $current = $input[$position];

                    if (ctype_digit($current)) {
                        $position++;
                    } elseif ($current === '.' && ! $hasDecimal) {
                        $hasDecimal = true;
                        $position++;
                    } else {
                        break;
                    }
                }

                $tokens[] = ['type' => 'NUMBER', 'value' => substr($input, $start, $position - $start)];

                continue;
            }

            // An identifier or a keyword.
            if (ctype_alpha($char) || $char === '_' || $char === '$') {
                $start = $position;

                while ($position < $length && (ctype_alnum($input[$position]) || in_array($input[$position], ['_', '$'], true))) {
                    $position++;
                }

                $value = substr($input, $start, $position - $start);

                $type = match ($value) {
                    'true', 'false' => 'BOOLEAN',
                    'null' => 'NULL',
                    'undefined' => 'UNDEFINED',
                    default => in_array($value, $keywords, true) ? 'KEYWORD' : 'IDENTIFIER',
                };

                $tokens[] = ['type' => $type, 'value' => $value];

                continue;
            }

            // A string.
            if ($char === '"' || $char === "'") {
                $quote = $char;
                $position++;
                $value = '';

                while ($position < $length) {
                    $current = $input[$position];

                    if ($current === '\\') {
                        $value .= $input[$position + 1] ?? '';
                        $position += 2;

                        continue;
                    }

                    if ($current === $quote) {
                        $position++;

                        break;
                    }

                    $value .= $current;
                    $position++;
                }

                $tokens[] = ['type' => 'STRING', 'value' => $value];

                continue;
            }

            // An operator or a punctuation mark.
            $operator = null;

            foreach ($operators as $candidate) {
                if (substr($input, $position, strlen($candidate)) === $candidate) {
                    $operator = $candidate;
                    break;
                }
            }

            if ($operator !== null) {
                $tokens[] = ['type' => 'OPERATOR', 'value' => $operator];
                $position += strlen($operator);

                continue;
            }

            $tokens[] = [
                'type' => str_contains('()[]{},.;:?', $char) ? 'PUNCTUATION' : 'OPERATOR',
                'value' => $char,
            ];
            $position++;
        }

        $tokens[] = ['type' => 'EOF', 'value' => ''];

        return $tokens;
    }

    /**
     * @return array{type: string, value: string}
     */
    private function current(): array
    {
        return $this->tokens[$this->position];
    }

    private function isAtEnd(): bool
    {
        return $this->current()['type'] === 'EOF';
    }

    /**
     * @param  string|list<string>|null  $value
     */
    private function check(string $type, string|array|null $value = null): bool
    {
        $token = $this->current();

        if ($token['type'] !== $type) {
            return false;
        }

        if ($value === null) {
            return true;
        }

        return in_array($token['value'], (array) $value, true);
    }

    /**
     * @param  string|list<string>|null  $value
     */
    private function match(string $type, string|array|null $value = null): bool
    {
        if (! $this->check($type, $value)) {
            return false;
        }

        $this->position++;

        return true;
    }

    /**
     * @param  string|list<string>|null  $value
     */
    private function consume(string $type, string|array|null $value = null): array
    {
        $token = $this->current();

        if (! $this->match($type, $value)) {
            throw new RuntimeException(sprintf(
                'Expected %s%s but found "%s".',
                $type,
                $value === null ? '' : ' "'.(is_array($value) ? implode('" / "', $value) : $value).'"',
                $token['value'],
            ));
        }

        return $token;
    }

    /**
     * Mirror of the CSP-safe Alpine parser.
     */
    private function parse(): void
    {
        $this->parseExpression();

        // A single trailing semicolon is allowed.
        $this->match('PUNCTUATION', ';');

        if (! $this->isAtEnd()) {
            throw new RuntimeException(sprintf(
                'Unexpected token "%s" -- the CSP-safe Alpine parser reads ONE expression.',
                $this->current()['value'],
            ));
        }
    }

    private function parseExpression(): void
    {
        $this->parseAssignment();
    }

    private function parseAssignment(): void
    {
        $this->parseTernary();

        if ($this->match('OPERATOR', '=')) {
            $this->parseAssignment();
        }
    }

    private function parseTernary(): void
    {
        $this->parseLogicalOr();

        if ($this->match('PUNCTUATION', '?')) {
            $this->parseExpression();
            $this->consume('PUNCTUATION', ':');
            $this->parseExpression();
        }
    }

    private function parseLogicalOr(): void
    {
        $this->parseLogicalAnd();

        while ($this->match('OPERATOR', '||')) {
            $this->parseLogicalAnd();
        }
    }

    private function parseLogicalAnd(): void
    {
        $this->parseEquality();

        while ($this->match('OPERATOR', '&&')) {
            $this->parseEquality();
        }
    }

    private function parseEquality(): void
    {
        $this->parseRelational();

        while ($this->match('OPERATOR', ['==', '!=', '===', '!=='])) {
            $this->parseRelational();
        }
    }

    private function parseRelational(): void
    {
        $this->parseAdditive();

        while ($this->match('OPERATOR', ['<', '>', '<=', '>='])) {
            $this->parseAdditive();
        }
    }

    private function parseAdditive(): void
    {
        $this->parseMultiplicative();

        while ($this->match('OPERATOR', ['+', '-'])) {
            $this->parseMultiplicative();
        }
    }

    private function parseMultiplicative(): void
    {
        $this->parseUnary();

        while ($this->match('OPERATOR', ['*', '/', '%'])) {
            $this->parseUnary();
        }
    }

    private function parseUnary(): void
    {
        if ($this->match('OPERATOR', ['!', '-', '+', '~'])) {
            $this->parseUnary();

            return;
        }

        $this->parsePostfix();
    }

    private function parsePostfix(): void
    {
        $this->parsePrimary();

        while (true) {
            if ($this->match('PUNCTUATION', '.')) {
                $this->consume('IDENTIFIER');

                continue;
            }

            if ($this->match('PUNCTUATION', '[')) {
                $this->parseExpression();
                $this->consume('PUNCTUATION', ']');

                continue;
            }

            if ($this->match('PUNCTUATION', '(')) {
                $this->parseArguments();
                $this->consume('PUNCTUATION', ')');

                continue;
            }

            break;
        }
    }

    private function parseArguments(): void
    {
        if (! $this->check('PUNCTUATION', ')')) {
            do {
                $this->parseExpression();
            } while ($this->match('PUNCTUATION', ','));
        }
    }

    private function parsePrimary(): void
    {
        foreach (['NUMBER', 'STRING', 'BOOLEAN', 'NULL', 'UNDEFINED', 'IDENTIFIER'] as $type) {
            if ($this->match($type)) {
                return;
            }
        }

        if ($this->match('PUNCTUATION', '(')) {
            $this->parseExpression();
            $this->consume('PUNCTUATION', ')');

            return;
        }

        if ($this->match('PUNCTUATION', '[')) {
            $this->parseArrayLiteral();
            $this->consume('PUNCTUATION', ']');

            return;
        }

        if ($this->match('PUNCTUATION', '{')) {
            $this->parseObjectLiteral();
            $this->consume('PUNCTUATION', '}');

            return;
        }

        throw new RuntimeException(sprintf(
            'Unexpected token "%s" -- the CSP-safe Alpine parser cannot read it.',
            $this->current()['value'],
        ));
    }

    private function parseArrayLiteral(): void
    {
        while (! $this->check('PUNCTUATION', ']') && ! $this->isAtEnd()) {
            $this->parseExpression();

            if (! $this->match('PUNCTUATION', ',')) {
                break;
            }
        }
    }

    private function parseObjectLiteral(): void
    {
        while (! $this->check('PUNCTUATION', '}') && ! $this->isAtEnd()) {
            if ($this->match('STRING')) {
                // A string key.
            } elseif ($this->check('IDENTIFIER')) {
                $this->consume('IDENTIFIER');
            } elseif ($this->match('PUNCTUATION', '[')) {
                $this->parseExpression();
                $this->consume('PUNCTUATION', ']');
            } else {
                throw new RuntimeException('Expected a property key -- an object literal only takes "name: value" properties.');
            }

            $this->consume('PUNCTUATION', ':');
            $this->parseExpression();

            if (! $this->match('PUNCTUATION', ',')) {
                break;
            }
        }
    }
}
