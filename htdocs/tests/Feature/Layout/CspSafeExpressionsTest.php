<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use Illuminate\Support\Str;
use Tests\Support\BladeAlpineScanner;
use Tests\Support\CspExpression;
use Tests\TestCase;

/**
 * The inline Alpine expressions have to live in the little language
 * the CSP-safe build of Alpine understands.
 *
 * With `livewire.csp_safe` on, Livewire ships the CSP-safe build of
 * Alpine (the one that does not use `eval`). Its expression parser
 * understands literals, property access, calls, the ternary and a
 * single assignment -- and NOTHING else:
 *
 *   - no function body (`init() { ... }`);
 *   - no arrow function (`() => ...`);
 *   - no `new`;
 *   - no `typeof`;
 *   - no optional chaining (`?.`);
 *   - no nullish coalescing (`??`);
 *   - no template literal (a backtick);
 *   - no second statement (`a = 1; b = 2`).
 *
 * An expression the parser cannot read is a runtime error in the
 * browser, and the control it drives silently stops working -- which
 * is why the check runs on the SOURCE of the views, before the page
 * is ever loaded.
 *
 * The test also looks for the plain HTML event handlers
 * (`onclick="..."`): a strict Content Security Policy blocks them
 * whatever they contain (`script-src` without `'unsafe-inline'`
 * forbids inline event handlers).
 *
 * @see CspExpression
 * @see BladeAlpineScanner
 */
class CspSafeExpressionsTest extends TestCase
{
    /**
     * The directory the views live in.
     */
    private function viewsPath(): string
    {
        return resource_path('views');
    }

    /**
     * Every Blade view of the application.
     *
     * @return list<string>
     */
    private function views(): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->viewsPath(), \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The path of a view, relative to the views directory.
     */
    private function relative(string $path): string
    {
        return Str::after($path, $this->viewsPath().DIRECTORY_SEPARATOR);
    }

    public function test_the_csp_safe_build_of_alpine_is_enabled(): void
    {
        $this->assertTrue(
            (bool) config('livewire.csp_safe'),
            'The CSP-safe build of Alpine is not enabled (`livewire.csp_safe`).',
        );
    }

    public function test_every_inline_alpine_expression_is_understood_by_the_csp_safe_parser(): void
    {
        $broken = [];

        foreach ($this->views() as $view) {
            foreach (BladeAlpineScanner::expressions($view) as $expression) {
                $reason = CspExpression::reason($expression['value']);

                if ($reason === null) {
                    continue;
                }

                $broken[] = sprintf(
                    '%s:%d  [%s]  %s -- %s',
                    $this->relative($view),
                    $expression['line'],
                    $expression['attribute'],
                    trim(preg_replace('/\s+/', ' ', $expression['value']) ?? ''),
                    $reason,
                );
            }
        }

        $this->assertSame(
            [],
            $broken,
            "These inline Alpine expressions cannot be read by the CSP-safe build of Alpine:\n\n"
            .implode("\n", $broken)
            ."\n\nMove the scope into a module under `resources/js/` (an `Alpine.data(...)` factory),"
            ."\nor rewrite the expression in the little language the parser understands.",
        );
    }

    public function test_no_inline_expression_uses_a_browser_global(): void
    {
        // The evaluator of the CSP-safe build resolves an identifier
        // against the Alpine scope (the data stack and the magics).
        // The browser globals are NOT part of it: `window.foo()`,
        // `JSON.parse(...)` or `Math.floor(...)` in an attribute
        // fail at runtime with "Undefined variable: X" -- and with
        // them the WHOLE scope (no waveform, no play button, no
        // counter).
        //
        // The fix is always the same: a method on the scope (a
        // factory in `resources/js/`) or a magic (`$dispatch`,
        // `$wire`, `$store`).
        $offenders = [];

        foreach ($this->views() as $view) {
            foreach (BladeAlpineScanner::expressions($view) as $expression) {
                $globals = CspExpression::browserGlobals($expression['value']);

                if ($globals === []) {
                    continue;
                }

                $offenders[] = sprintf(
                    '%s:%d  [%s]  %s -- uses %s',
                    $this->relative($view),
                    $expression['line'],
                    $expression['attribute'],
                    trim(preg_replace('/\s+/', ' ', $expression['value']) ?? ''),
                    implode(', ', $globals),
                );
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "These inline Alpine expressions use a browser global the CSP-safe build cannot resolve:\n\n"
            .implode("\n", $offenders)
            ."\n\nMove the code into a method of the scope (a factory under `resources/js/`)."
            ."\nA payload that has to travel as data goes as a JSON STRING (the factory decodes it),"
            .'\nand an event is dispatched with `$dispatch(...)` (not with `window.dispatchEvent`).',
        );
    }

    public function test_the_browser_global_check_agrees_with_the_grammar(): void
    {
        // The globals are the names the evaluator cannot resolve.
        foreach (['window', 'JSON', 'Math', 'URL', 'document', 'console'] as $global) {
            $this->assertContains(
                $global,
                CspExpression::browserGlobals($global.'.foo()'),
                sprintf('The expression "%s.foo()" uses a browser global.', $global),
            );
        }

        // The magics and the scope's own properties are fine.
        foreach (['$wire.method()', '$store.foo', '$dispatch("x")', 'foo.bar()'] as $expression) {
            $this->assertSame(
                [],
                CspExpression::browserGlobals($expression),
                sprintf('The expression "%s" must not be reported as a browser global.', $expression),
            );
        }
    }

    public function test_no_view_carries_a_plain_inline_event_handler(): void
    {
        $handlers = [];

        foreach ($this->views() as $view) {
            foreach (BladeAlpineScanner::inlineHandlers($view) as $handler) {
                $handlers[] = sprintf(
                    '%s:%d  [%s]  %s',
                    $this->relative($view),
                    $handler['line'],
                    $handler['attribute'],
                    trim(preg_replace('/\s+/', ' ', $handler['value']) ?? ''),
                );
            }
        }

        $this->assertSame(
            [],
            $handlers,
            "These views carry a plain HTML event handler:\n\n"
            .implode("\n", $handlers)
            ."\n\nA strict Content Security Policy blocks an inline event handler."
            ."\nUse `x-on:click=\"...\"` (Alpine) or `wire:click=\"...\"` (Livewire) instead.",
        );
    }

    public function test_the_parser_agrees_with_the_csp_safe_alpine_build(): void
    {
        // The parser is a MIRROR of the grammar of the CSP-safe
        // build of Alpine. These are the expressions the parser has
        // to accept -- and the ones it has to reject. A change in
        // Livewire's grammar would have to be mirrored here.
        $supported = [
            'foo',
            'foo.bar',
            'foo[0]',
            'foo(1)',
            '$wire.method()',
            'a = b',
            'a ? b : c',
            '[1, 2, 3]',
            '{ key: value }',
            'foo({ key: value })',
            'foo.bar(baz)',
            '! foo',
            'foo && bar',
            'foo === bar',
            'a + b * c',
            "foo === 'bar'",
        ];

        foreach ($supported as $expression) {
            $this->assertNull(
                CspExpression::reason($expression),
                sprintf('The expression "%s" should be supported.', $expression),
            );
        }

        $unsupported = [
            'init() { this.foo = 1 }',
            '() => this.foo',
            "new CustomEvent('x')",
            'typeof foo',
            'foo?.bar',
            'foo ?? bar',
            '`a ${b} c`',
            'a = 1; b = 2',
            '{ foo() { return 1 } }',
        ];

        foreach ($unsupported as $expression) {
            $this->assertNotNull(
                CspExpression::reason($expression),
                sprintf('The expression "%s" should NOT be supported.', $expression),
            );
        }
    }
}
