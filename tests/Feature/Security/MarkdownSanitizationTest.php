<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\CommunityPostKind;
use App\Livewire\Communities\Posts\Show as CommunityPostShow;
use App\Models\CommunityPost;
use App\Support\MarkdownRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * XSS regression tests (checklist §6, audit finding C-1).
 *
 * A community text post's body is rendered as markdown with
 * `{!! !!}`, so it must go through `App\Support\MarkdownRenderer`
 * -- the only markdown -> HTML path in the app that escapes raw
 * HTML and strips `javascript:` links.
 *
 * The assertion looks for the RAW tag. The escaped form
 * (`&lt;img src=x ...&gt;`) is inert text and therefore harmless.
 */
class MarkdownSanitizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function payloads(): array
    {
        return [
            'img onerror' => ['<img src=x onerror=alert(1)>', '<img src=x onerror=alert(1)>'],
            'svg onload' => ['<svg onload=alert(1)>', '<svg onload=alert(1)>'],
            'javascript link' => ['[click](javascript:alert(1))', 'javascript:alert(1)'],
            'inline script' => ['<script>alert(1)</script>', '<script>alert(1)</script>'],
            'iframe' => ['<iframe src="javascript:alert(1)"></iframe>', '<iframe src="javascript:alert(1)"'],
            'body onload' => ['<body onload=alert(1)>', '<body onload=alert(1)>'],
            'details ontoggle' => ['<details open ontoggle=alert(1)>', '<details open ontoggle=alert(1)>'],
        ];
    }

    #[DataProvider('payloads')]
    public function test_a_community_post_body_cannot_smuggle_html(string $payload, string $forbidden): void
    {
        $post = CommunityPost::factory()->create([
            'kind' => CommunityPostKind::Text,
            'body' => $payload,
        ]);

        $html = Livewire::test(CommunityPostShow::class, [
            'community' => $post->community,
            'post' => $post,
        ])->html();

        $this->assertStringNotContainsString(
            $forbidden,
            $html,
            'The rendered post body still contains executable markup.',
        );
    }

    public function test_a_community_post_body_is_still_rendered_as_markdown(): void
    {
        $post = CommunityPost::factory()->create([
            'kind' => CommunityPostKind::Text,
            'body' => 'Hello **world**',
        ]);

        $html = Livewire::test(CommunityPostShow::class, [
            'community' => $post->community,
            'post' => $post,
        ])->html();

        $this->assertStringContainsString('<strong>world</strong>', $html);
    }

    public function test_the_markdown_renderer_escapes_raw_html(): void
    {
        $html = app(MarkdownRenderer::class)->render('<img src=x onerror=alert(1)>');

        // The tag is inert text, not markup: the `<` is escaped so
        // the browser never sees an element.
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;', $html);
    }

    public function test_the_markdown_renderer_strips_javascript_links(): void
    {
        $html = app(MarkdownRenderer::class)->render('[click](javascript:alert(1))');

        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_the_markdown_renderer_keeps_safe_markdown(): void
    {
        $html = app(MarkdownRenderer::class)->render('Hello **world** and [docs](https://example.com)');

        $this->assertStringContainsString('<strong>world</strong>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
    }
}
