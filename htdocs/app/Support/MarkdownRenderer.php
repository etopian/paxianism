<?php

declare(strict_types=1);

namespace App\Support;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Render user-supplied markdown to
 * SAFE HTML. The
 * converter is configured with the
 * GitHub-Flavored Markdown (GFM) dialect
 * via `league/commonmark`'s bundled
 * extensions:
 *
 *   - CommonMarkCoreExtension: the base
 *     CommonMark spec (headings, lists,
 *     code, blockquotes, links, emphasis,
 *     etc.)
 *   - TableExtension: pipe-tables, which
 *     are GFM-only and aren't in the base
 *     spec.
 *   - TaskListExtension: `- [ ]` and
 *     `- [x]` checkboxes, also GFM.
 *   - StrikethroughExtension: `~~text~~`
 *     strikethrough.
 *   - AutolinkExtension: auto-link bare
 *     URLs (GFM's autolink.literal
 *     behaviour).
 *
 * The converter is configured with
 * `html_input: 'escape'` and
 * `allow_unsafe_links: false` so the
 * output is safe to insert into a
 * Blade view with `{!! ... !!}` --
 * user-supplied `<script>` tags are
 * escaped, `javascript:` URLs are
 * stripped, and the like.
 *
 * The result is stored on the article
 * row as `body_html` so the read view
 * doesn't re-render on every page load
 * (markdown rendering is ~1ms for
 * typical post sizes, so this is a perf
 * optimisation, not a correctness
 * requirement). The cached HTML is
 * regenerated on every save via
 * `Article::renderAndCacheBody()`.
 *
 * This is the ONLY sanctioned way to turn
 * user markdown into HTML in this app.
 * `Str::markdown()` is NOT safe: it uses
 * league/commonmark's permissive defaults
 * (`html_input: allow`,
 * `allow_unsafe_links: true`), so raw
 * HTML -- `<img src=x onerror=alert(1)>`
 * -- and `javascript:` links survive into
 * the output. Anything rendered with
 * `{!! !!}` must go through this class.
 */
class MarkdownRenderer
{
    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'renderer' => [
                'soft_break' => "<br>\n",
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new TaskListExtension);
        $environment->addExtension(new StrikethroughExtension);
        $environment->addExtension(new AutolinkExtension);

        $this->converter = new MarkdownConverter($environment);
    }

    /**
     * Render markdown to HTML. Returns an
     * empty string for null/empty input
     * (so image-only articles don't get a
     * stray `<p></p>` from the converter).
     */
    public function render(?string $markdown): string
    {
        if ($markdown === null || $markdown === '') {
            return '';
        }

        return (string) $this->converter->convert($markdown);
    }
}
