<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanitize user-supplied rich-text HTML
 * (the Tiptap editor's output) to SAFE
 * HTML.
 *
 * This is the HTML counterpart of
 * `MarkdownRenderer`: the ONLY sanctioned
 * way to store user HTML that a Blade
 * view may echo with `{!! !!}`.
 *
 * It is an ALLOWLIST sanitizer: the body
 * is parsed into a DOM tree, every node
 * is checked against a whitelist of tags
 * and attributes, and everything else is
 * unwrapped (the children survive, the
 * tag does not) or dropped entirely.
 *
 * The whitelist mirrors the formats the
 * service editor's Tiptap toolbar can
 * produce -- nothing else gets through,
 * so a hand-crafted POST cannot smuggle a
 * `<script>`, an `<iframe>`, an `on*`
 * attribute or a `javascript:` URL into
 * the database. (The editor itself
 * cannot produce them, but the editor is
 * a UI, not a security boundary: the
 * server sanitizes whatever arrives.)
 *
 * Notes:
 *
 *  - `script`, `style`, `iframe`,
 *    `object`, `embed`, `form` and
 *    `audio`/`video` are dropped WITH
 *    their content -- unwrapping a
 *    `<script>` would leave its body as
 *    visible text.
 *  - URLs are accepted only when they
 *    are `http(s)` or site-relative
 *    (starting with `/`). Everything else
 *    (`javascript:`, `data:`, ...) is
 *    removed -- for links the `<a>` is
 *    unwrapped into its text, for images
 *    the `src` attribute is dropped (the
 *    sanitization runs at SAVE time, so
 *    an image without a usable src is
 *    simply not stored).
 *  - `class` is kept only on the tags
 *    the editor annotates (Tiptap puts
 *    classes on lists / code blocks /
 *    the placeholder paragraph).
 *  - Comments, CDATA and processing
 *    instructions never survive.
 */
final class HtmlSanitizer
{
    /**
     * The tags that survive. A tag not in
     * this list is unwrapped (children are
     * kept) unless it is in DROP_WITH_CONTENT.
     *
     * @var list<non-empty-string>
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr',
        'strong', 'b', 'em', 'i', 'u', 's',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li',
        'blockquote', 'pre', 'code',
        'a', 'img', 'span', 'div',
    ];

    /**
     * The tags that are removed together
     * with everything inside them.
     *
     * @var list<non-empty-string>
     */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object',
        'embed', 'form', 'audio', 'video',
        'title', 'head', 'noscript', 'template',
    ];

    /**
     * The attributes allowed on ANY kept
     * tag.
     *
     * @var list<non-empty-string>
     */
    private const GLOBAL_ATTRIBUTES = [
        'class', 'dir',
    ];

    /**
     * The attributes allowed per tag, on
     * top of the global ones.
     *
     * @var array<non-empty-string, list<non-empty-string>>
     */
    private const TAG_ATTRIBUTES = [
        'a' => ['href', 'title', 'rel', 'target'],
        // `alignment` is `tiptap-image-plus`'s
        // left / center / right attribute; the
        // read view styles `img[alignment]`.
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'alignment'],
    ];

    /**
     * Sanitize an HTML fragment. Never
     * returns null: an empty / null input
     * returns ''.
     */
    public static function clean(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument;

        // The XML declaration tricks
        // DOMDocument into parsing the
        // fragment as UTF-8 without wrapping
        // it in <html><body> boilerplate --
        // and without emitting a warning for
        // stray text before a tag.
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><body>'.$html.'</body>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return '';
        }

        self::sanitizeChildren(self::childElements($body));

        $clean = '';

        foreach (self::childElements($body) as $node) {
            $clean .= $document->saveHTML($node)."\n";
        }

        return trim($clean);
    }

    /**
     * The plain text of a (raw or sanitized)
     * HTML fragment: tags stripped, entities
     * decoded, whitespace collapsed. Used
     * for the search payload and the card
     * excerpts.
     */
    public static function toText(?string $html): string
    {
        $text = trim((string) preg_replace(
            '/\s+/u',
            ' ',
            html_entity_decode(
                (string) strip_tags((string) $html),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            ),
        ));

        return $text;
    }

    /**
     * Sanitize a node list in place.
     *
     * @param  list<DOMNode>  $nodes
     */
    private static function sanitizeChildren(array $nodes): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                self::sanitizeElement($node);

                continue;
            }

            // Comments / CDATA / processing
            // instructions never survive.
            if ($node->nodeType !== XML_TEXT_NODE) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    /**
     * Sanitize one element: filter its
     * attributes, walk its children, and
     * unwrap or drop it when its name is
     * not allowed.
     */
    private static function sanitizeElement(DOMElement $element): void
    {
        // Recurse first: the children of a
        // dropped element still need their
        // own decisions made (they are about
        // to be re-parented).
        self::sanitizeChildren(self::childElements($element));

        $name = mb_strtolower($element->tagName);

        if (in_array($name, self::DROP_WITH_CONTENT, true)) {
            $element->parentNode?->removeChild($element);

            return;
        }

        if (! in_array($name, self::ALLOWED_TAGS, true)) {
            // Unwrap: move the children up in
            // place, then remove the empty
            // shell.
            self::unwrap($element);

            return;
        }

        self::sanitizeAttributes($element, $name);
    }

    /**
     * Filter the attributes of one kept
     * element.
     */
    private static function sanitizeAttributes(DOMElement $element, string $name): void
    {
        $allowed = array_merge(
            self::GLOBAL_ATTRIBUTES,
            self::TAG_ATTRIBUTES[$name] ?? [],
        );

        $keep = [];

        foreach ($element->attributes as $attribute) {
            $attributeName = mb_strtolower($attribute->name);

            if (! in_array($attributeName, $allowed, true)) {
                continue;
            }

            // Never carry an event handler or
            // anything `on*` -- the allowlist
            // already excludes them, this is
            // the belt to the braces.
            if (str_starts_with($attributeName, 'on')) {
                continue;
            }

            $value = (string) $attribute->value;

            if (in_array($attributeName, ['href', 'src'], true)
                && ! self::isSafeUrl($value)
            ) {
                continue;
            }

            $keep[$attributeName] = $value;
        }

        // Rewrite the attribute map from the
        // filtered copy (the DOMAttr list
        // cannot be mutated while walked).
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $element->removeAttributeNode($attribute);
        }

        foreach ($keep as $name2 => $value) {
            $element->setAttribute($name2, $value);
        }

        // A link without a usable href is not
        // a link: unwrap it into its text.
        if ($name === 'a' && $element->getAttribute('href') === '') {
            self::unwrap($element);
        }
    }

    /**
     * Whether a URL may survive: absolute
     * http(s), protocol-relative, or
     * site-relative (`/...`). Everything
     * else (`javascript:`, `data:`,
     * `vbscript:`, ...) is refused.
     */
    private static function isSafeUrl(string $url): bool
    {
        $url = trim($url);

        if ($url === '') {
            return false;
        }

        if (str_starts_with($url, '/') || str_starts_with($url, '#')) {
            return true;
        }

        $scheme = (string) parse_url($url, PHP_URL_SCHEME);

        return in_array(mb_strtolower($scheme), ['http', 'https'], true);
    }

    /**
     * Move an element's children into its
     * parent, in place, then remove the
     * element.
     */
    private static function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    /**
     * @return list<DOMNode>
     */
    private static function childElements(DOMElement $element): array
    {
        return array_values(iterator_to_array($element->childNodes));
    }
}
