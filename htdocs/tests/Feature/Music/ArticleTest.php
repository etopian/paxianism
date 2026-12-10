<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Actions\ToggleArticleRepost;
use App\Livewire\Articles\Editor;
use App\Livewire\Articles\Index;
use App\Models\Article;
use App\Models\ArticleRepost;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for the long-form Article
 * content type. The user said:
 * "add a artcile content type that
 * is related to a track, a track
 * can have one or more articles.
 * this is a long form article that
 * should have a markdown editor as
 * well as text rendered as
 * markdown. articles should have
 * their own tab on the user's
 * profile sorting by latest.
 * article may be just text, just
 * images, or a combination of
 * those. if it's an image then
 * render just the image in
 * responsive. if multiple images
 * then use a js gallery lightbox.
 * the article card should also
 * [allow] any user to repost
 * articles from another user to
 * their own articles tab. if
 * linked to a track (optional)
 * then there should [be] a track
 * player card on top of the
 * article."
 *
 * These tests pin the data-layer
 * contracts: model relationships,
 * counter caches, the
 * `body_markdown` -> `body_html`
 * caching on save, the article
 * shape helpers (`isTextOnly`,
 * `isImageOnly`, `imageUrls`,
 * `excerpt`), the read-view
 * visibility, the reposting flow
 * (counter cache + self-repost
 * rejection), the editor (validation
 * + save + image uploads), and the
 * article list (own + reposted,
 * sorted by latest).
 */
class ArticleTest extends TestCase
{
    use RefreshDatabase;

    private function makeArticle(User $user, array $overrides = []): Article
    {
        return Article::factory()->for(PersonaTest::personaOf($user))->create($overrides);
    }

    public function test_article_has_a_user_relation(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user);

        $this->assertTrue($article->persona->isManagedBy($user));
    }

    public function test_article_can_be_pinned_to_a_track(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $article = $this->makeArticle($user, ['track_id' => $track->id]);

        $this->assertSame($track->id, $article->track->id);
    }

    public function test_article_can_stand_alone_without_a_track(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, ['track_id' => null]);

        $this->assertNull($article->track);
    }

    public function test_saving_an_article_caches_the_rendered_body_html(): void
    {
        // The `body_html` column is the
        // cached output of the
        // markdown renderer, refreshed
        // on every save. Pin that the
        // `saving` boot hook actually
        // populates it -- otherwise the
        // read view would render empty
        // body content.
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "# Hello\n\nThis is **bold**.",
        ]);

        $this->assertNotNull($article->fresh()->body_html);
        $this->assertStringContainsString('<h1>Hello</h1>', $article->fresh()->body_html);
        $this->assertStringContainsString('<strong>bold</strong>', $article->fresh()->body_html);
    }

    public function test_editing_an_article_refreshes_the_cached_html(): void
    {
        // The cache must be invalidated
        // on edit. A user changing
        // `body_markdown` from "old"
        // to "new" should see the
        // updated `body_html` -- not
        // the stale cached version.
        $user = User::factory()->create();
        $article = $this->makeArticle($user, ['body_markdown' => 'old content']);
        $this->assertStringContainsString('old content', $article->fresh()->body_html);

        $article->update(['body_markdown' => 'fresh content']);
        $this->assertStringNotContainsString('old content', $article->fresh()->body_html);
        $this->assertStringContainsString('fresh content', $article->fresh()->body_html);
    }

    public function test_html_input_is_escaped_to_prevent_xss(): void
    {
        // The renderer is configured
        // with `html_input: 'escape'`
        // and `allow_unsafe_links:
        // false`. A user pasting raw
        // `<script>` HTML into the
        // markdown body must NOT have
        // it executed on the read view.
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "Hello\n\n<script>alert('xss')</script>\n\nClick [me](javascript:alert('xss'))",
        ]);

        $html = $article->fresh()->body_html;
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_is_text_only_returns_true_for_pure_prose(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => 'Just some prose. No images.',
        ]);

        $this->assertTrue($article->isTextOnly());
        $this->assertFalse($article->isImageOnly());
    }

    public function test_is_image_only_returns_true_when_only_images(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "![One](https://example.com/a.jpg)\n\n![Two](https://example.com/b.jpg)\n\n![Three](https://example.com/c.jpg)",
        ]);

        $this->assertFalse($article->isTextOnly());
        $this->assertTrue($article->isImageOnly());
    }

    public function test_combined_text_and_images_is_neither_text_only_nor_image_only(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "Intro paragraph.\n\n![One](https://example.com/a.jpg)\n\nConclusion.",
        ]);

        $this->assertFalse($article->isTextOnly());
        $this->assertFalse($article->isImageOnly());
    }

    public function test_image_urls_extracts_distinct_image_urls(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "![A](https://example.com/a.jpg)\n\n![B](https://example.com/b.jpg)\n\n![A again](https://example.com/a.jpg)",
        ]);

        $urls = $article->imageUrls();
        $this->assertCount(2, $urls);
        $this->assertContains('https://example.com/a.jpg', $urls);
        $this->assertContains('https://example.com/b.jpg', $urls);
    }

    public function test_excerpt_returns_a_truncated_plain_text_summary(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => str_repeat('word ', 100),
        ]);

        $excerpt = $article->excerpt(50);
        $this->assertLessThanOrEqual(55, mb_strlen($excerpt));
        $this->assertStringEndsWith('…', $excerpt);
    }

    public function test_article_read_view_returns_200_for_public_article(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, ['is_public' => true]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($user),
            'article' => $article->slug,
        ]));

        $response->assertOk();
    }

    public function test_article_read_view_404s_for_private_article_to_non_owner(): void
    {
        // Private articles 404 to
        // non-owners (not 403, so the
        // existence of a private slug
        // doesn't leak).
        $author = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => false]);

        $otherUser = User::factory()->create();
        $response = $this->actingAs($otherUser)->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($author),
            'article' => $article->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_article_read_view_404s_to_guest_for_private_article(): void
    {
        $author = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => false]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($author),
            'article' => $article->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_article_read_view_404s_for_url_smuggling(): void
    {
        // The URL is
        // `/u/{user}/articles/{slug}`.
        // A user trying to view an
        // article they don't own
        // under their own username
        // (e.g. /u/alice/articles/
        // bob-slug) gets a 404 via
        // the `abort_unless($article->
        // user_id === $user->id, 404)`
        // check in the mount.
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $article = $this->makeArticle($bob, ['is_public' => true]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($alice),
            'article' => $article->slug,
        ]));

        $response->assertNotFound();
    }

    public function test_article_index_lists_user_articles_sorted_latest_first(): void
    {
        $user = User::factory()->create();
        $older = $this->makeArticle($user, ['created_at' => now()->subDays(5)]);
        $newer = $this->makeArticle($user, ['created_at' => now()]);

        $response = $this->get(route('persona.show', ['persona' => PersonaTest::personaOf($user), 'tab' => 'articles']));
        $response->assertOk();

        $html = (string) $response->getContent();
        $posNewer = strpos($html, $newer->title);
        $posOlder = strpos($html, $older->title);

        $this->assertNotFalse($posNewer);
        $this->assertNotFalse($posOlder);
        $this->assertLessThan($posOlder, $posNewer, 'Newer article must appear before older article.');
    }

    public function test_article_index_includes_reposted_articles(): void
    {
        $author = User::factory()->create();
        $reposter = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => true]);

        // Reposter reposts the article.
        ArticleRepost::create([
            'persona_id' => PersonaTest::personaOf($reposter)->id,
            'article_id' => $article->id,
            'created_at' => now(),
        ]);

        $response = $this->get(route('persona.show', ['persona' => PersonaTest::personaOf($reposter), 'tab' => 'articles']));
        $response->assertOk();

        $html = (string) $response->getContent();
        $this->assertStringContainsString($article->title, $html);
        $this->assertStringContainsString('Reposted by', $html);
    }

    public function test_article_index_excludes_reposted_private_articles(): void
    {
        // Reposts of private articles
        // should NOT surface on the
        // reposter's articles tab --
        // the original article is
        // private, so the repost
        // wouldn't be visible to
        // anyone except the author
        // anyway.
        $author = User::factory()->create();
        $reposter = User::factory()->create();
        $privateArticle = $this->makeArticle($author, ['is_public' => false]);

        ArticleRepost::create([
            'persona_id' => PersonaTest::personaOf($reposter)->id,
            'article_id' => $privateArticle->id,
            'created_at' => now(),
        ]);

        $response = $this->get(route('persona.show', ['persona' => PersonaTest::personaOf($reposter), 'tab' => 'articles']));
        $response->assertOk();

        $html = (string) $response->getContent();
        $this->assertStringNotContainsString($privateArticle->title, $html);
    }

    public function test_toggle_article_repost_creates_a_repost_row(): void
    {
        $author = User::factory()->create();
        $reposter = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => true]);

        (new ToggleArticleRepost)->toggle($article, PersonaTest::personaOf($reposter));

        $this->assertTrue(
            ArticleRepost::where('persona_id', PersonaTest::personaOf($reposter)->id)
                ->where('article_id', $article->id)
                ->exists(),
        );
    }

    public function test_toggle_article_repost_increments_the_reposts_counter(): void
    {
        $author = User::factory()->create();
        $reposter = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => true, 'reposts_count' => 0]);

        (new ToggleArticleRepost)->toggle($article, PersonaTest::personaOf($reposter));

        $this->assertSame(1, $article->fresh()->reposts_count);
    }

    public function test_toggle_article_repost_a_second_time_deletes_the_repost(): void
    {
        $author = User::factory()->create();
        $reposter = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => true]);

        (new ToggleArticleRepost)->toggle($article, PersonaTest::personaOf($reposter));
        $this->assertSame(1, $article->fresh()->reposts_count);

        (new ToggleArticleRepost)->toggle($article, PersonaTest::personaOf($reposter));
        $this->assertSame(0, $article->fresh()->reposts_count);

        $this->assertFalse(
            ArticleRepost::where('persona_id', PersonaTest::personaOf($reposter)->id)
                ->where('article_id', $article->id)
                ->exists(),
        );
    }

    public function test_self_repost_is_rejected_at_the_model_layer(): void
    {
        // The author can't repost
        // their own article. The
        // boot hook on `ArticleRepost`
        // throws a LogicException.
        $author = User::factory()->create();
        $article = $this->makeArticle($author, ['is_public' => true]);

        $this->expectException(\LogicException::class);
        (new ToggleArticleRepost)->toggle($article, PersonaTest::personaOf($author));
    }

    public function test_editor_save_persists_a_new_article(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'My first article')
            ->set('bodyMarkdown', '# Heading')
            ->set('isPublic', true)
            ->call('save')
            ->assertHasNoErrors();

        $article = Article::where('persona_id', PersonaTest::personaOf($user)->id)->first();
        $this->assertNotNull($article);
        $this->assertSame('My first article', $article->title);
        $this->assertStringContainsString('<h1>Heading</h1>', $article->body_html);
    }

    /**
     * The "Insert image" button used to be wired to `coverImage`:
     * picking a file silently replaced the article's cover and
     * inserted NOTHING into the body. The input now uploads into
     * the body.
     */
    public function test_the_insert_image_button_uploads_into_the_body_not_the_cover(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->assertSeeHtml('onImagePick($event)')
            ->assertDontSeeHtml('wire:model="coverImage"');
    }

    public function test_an_uploaded_image_is_inserted_into_the_markdown(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('bodyMarkdown', 'Hello world')
            ->set('bodyImage', UploadedFile::fake()->image('my-photo.png'))
            // The caret is at the end of "Hello".
            ->call('insertImage', 5)
            ->assertHasNoErrors();

        $body = (string) $component->get('bodyMarkdown');

        // The image lands WHERE THE CARET WAS, and it carries the
        // file name as its alt text.
        $this->assertStringStartsWith('Hello![my-photo](/storage/article-images/', $body);
        $this->assertStringEndsWith(' world', $body);
    }

    public function test_the_uploaded_image_is_stored_on_the_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();

        $component = Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('bodyImage', UploadedFile::fake()->image('my-photo.png'))
            ->assertHasNoErrors();

        $url = (string) $component->get('uploadedImageUrl');

        $this->assertStringStartsWith('/storage/article-images/', $url);

        Storage::disk('public')->assertExists(str_replace('/storage/', '', $url));
    }

    public function test_a_non_image_is_refused(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('bodyImage', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))
            ->assertHasErrors(['bodyImage']);
    }

    public function test_editor_save_with_a_blank_title_fails_validation(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', '')
            ->set('bodyMarkdown', 'body')
            ->call('save')
            ->assertHasErrors(['title' => 'required']);
    }

    public function test_editor_save_pins_to_a_track_when_selected(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'About my track')
            ->set('bodyMarkdown', 'Notes about this song.')
            ->set('trackId', $track->id)
            ->call('save')
            ->assertHasNoErrors();

        $article = Article::where('persona_id', PersonaTest::personaOf($user)->id)->first();
        $this->assertSame($track->id, $article->track_id);
    }

    public function test_editor_save_with_invalid_track_id_fails_validation(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'Article')
            ->set('bodyMarkdown', 'body')
            ->set('trackId', 99999) // non-existent
            ->call('save')
            ->assertHasErrors(['trackId' => 'exists']);
    }

    public function test_editor_for_existing_article_loads_existing_values(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'title' => 'Original title',
            'body_markdown' => 'Original body',
        ]);

        $component = Livewire::actingAs($user)
            ->test(Editor::class, ['article' => $article])
            ->assertSet('title', 'Original title')
            ->assertSet('bodyMarkdown', 'Original body');
    }

    public function test_editor_403s_for_non_owner_via_the_route(): void
    {
        // The editor route lives in
        // the auth+verified group,
        // but the component's
        // `mount()` additionally
        // aborts with 403 if the
        // viewer is not the article's
        // author. Tested through the
        // HTTP layer (not the Livewire
        // harness) because Livewire's
        // test runner catches the
        // HttpException -- the real
        // route's middleware stack
        // propagates it to a proper
        // 403 response.
        $author = User::factory()->create();
        $otherUser = User::factory()->create();
        $article = $this->makeArticle($author);

        $response = $this->actingAs($otherUser)
            ->get(route('articles.edit', $article));

        $response->assertForbidden();
    }

    public function test_article_show_renders_track_embed_when_pinned(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();
        $article = $this->makeArticle($user, [
            'track_id' => $track->id,
            'is_public' => true,
        ]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($user),
            'article' => $article->slug,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('data-test="article-track-embed"', (string) $response->getContent());
    }

    public function test_article_show_does_not_render_track_embed_when_not_pinned(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'track_id' => null,
            'is_public' => true,
        ]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($user),
            'article' => $article->slug,
        ]));

        $response->assertOk();
        $this->assertStringNotContainsString('data-test="article-track-embed"', (string) $response->getContent());
    }

    public function test_article_show_renders_body_html_in_prose_container(): void
    {
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => '# A heading',
            'is_public' => true,
        ]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($user),
            'article' => $article->slug,
        ]));

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('data-test="article-body"', $html);
        $this->assertStringContainsString('<h1>A heading</h1>', $html);
    }

    public function test_article_show_uses_image_only_layout_for_image_only_articles(): void
    {
        // The read view swaps the body
        // container class for
        // `data-test="article-body-image-only"`
        // when the article has only
        // images -- that's the hook
        // the JS gallery lightbox
        // attaches to.
        $user = User::factory()->create();
        $article = $this->makeArticle($user, [
            'body_markdown' => "![One](https://example.com/a.jpg)\n\n![Two](https://example.com/b.jpg)",
            'is_public' => true,
        ]);

        $response = $this->get(route('articles.show', [
            'persona' => PersonaTest::personaOf($user),
            'article' => $article->slug,
        ]));

        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('data-test="article-body-image-only"', $html);
        $this->assertStringContainsString('data-article-gallery', $html);
    }

    /**
     * The articles are a TAB of the profile, not a separate page:
     * the tab bar links to `/u/{username}/articles` and that URL
     * renders the profile with the articles list under the header.
     */
    public function test_the_articles_are_a_tab_of_the_profile(): void
    {
        $user = User::factory()->create(['username' => 'writer']);
        $article = $this->makeArticle($user, ['is_public' => true]);

        $response = $this->get(route('persona.show', ['persona' => PersonaTest::personaOf($user), 'tab' => 'articles']));
        $response->assertOk();

        $html = (string) $response->getContent();

        // The profile chrome is there...
        $this->assertStringContainsString('data-test="profile-tabs"', $html);
        // ...the articles tab is the active one...
        $this->assertStringContainsString('data-tab="articles"', $html);
        // ...and the list is inside the profile (the standalone
        // page's own header is NOT rendered).
        $this->assertStringContainsString($article->title, $html);
        $this->assertStringNotContainsString('data-test="articles-index-title"', $html);
    }

    public function test_the_articles_tab_is_in_the_profile_tab_bar(): void
    {
        $user = User::factory()->create(['username' => 'writer']);

        $html = $this->get(route('persona.show', PersonaTest::personaOf($user)))->assertOk()->getContent();

        $this->assertStringContainsString(
            'href="'.route('persona.show', ['persona' => PersonaTest::personaOf($user), 'tab' => 'articles']).'"',
            $html,
        );
    }

    public function test_the_article_card_renders_the_number_of_images(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $this->makeArticle($owner, [
            'body_markdown' => "![One](https://example.com/a.jpg)\n\n![Two](https://example.com/b.jpg)",
        ]);

        // The card counts the images with `count(...)`. It used to
        // use the Blade pipe `|count`, which is not a filter --
        // PHP read it as a bitwise-or and looked for a CONSTANT
        // called "count", so the page died with
        // "Undefined constant count".
        $html = Livewire::actingAs($owner)
            ->test(Index::class, ['persona' => PersonaTest::personaOf($owner)])
            ->html();

        $this->assertStringContainsString('data-test="article-card-image-only-pill"', $html);
        $this->assertStringContainsString('2 images', $html);

        // One image reads "1 image", not "1 images".
        $this->makeArticle($owner, [
            'body_markdown' => '![One](https://example.com/only.jpg)',
        ]);

        $single = Livewire::actingAs($owner)
            ->test(Index::class, ['persona' => PersonaTest::personaOf($owner)])
            ->html();

        $this->assertStringContainsString('1 image', $single);
        $this->assertStringNotContainsString('1 images', $single);
    }

    public function test_articles_index_shows_write_article_button_to_the_owner(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($owner)
            ->test(Index::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertSeeHtml('data-test="articles-index-write-button"')
            ->assertSee('Write article')
            ->assertSeeHtml('href="'.route('articles.create').'"', false);
    }

    public function test_articles_index_does_not_show_write_article_button_to_others(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        Livewire::actingAs($other)
            ->test(Index::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="articles-index-write-button"');
    }

    public function test_articles_index_does_not_show_write_article_button_to_guests(): void
    {
        $owner = User::factory()->create(['username' => 'sami']);
        Livewire::test(Index::class, ['persona' => PersonaTest::personaOf($owner)])
            ->assertDontSeeHtml('data-test="articles-index-write-button"');
    }

    public function test_articles_create_route_redirects_guests_to_login(): void
    {
        $user = User::factory()->create(['username' => 'sami']);
        $response = $this->get(route('articles.create'));
        $response->assertRedirect(route('login'));
    }

    public function test_articles_create_route_renders_editor_for_authed_user(): void
    {
        $user = User::factory()->create(['username' => 'sami']);
        $response = $this->actingAs($user)->get(route('articles.create'));
        $response->assertOk();
        $html = (string) $response->getContent();
        $this->assertStringContainsString('data-test="article-editor"', $html);
        $this->assertStringContainsString('New article', $html);
    }

    public function test_articles_create_route_pins_a_track_when_query_param_provided(): void
    {
        // The create page accepts
        // `?track={id}` to pre-fill
        // the track-pinning dropdown
        // -- useful for the "Write
        // about this track" affordance
        // on the track page. We
        // exercise the editor's
        // mount() directly with
        // `withQueryParams()` so the
        // query string is on the
        // request the Livewire
        // component boots with.
        $user = User::factory()->create(['username' => 'sami']);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create();

        Livewire::actingAs($user)
            ->withQueryParams(['track' => $track->id])
            ->test(Editor::class)
            ->assertSet('trackId', $track->id);
    }

    public function test_articles_create_route_pins_any_public_track(): void
    {
        // ANYBODY may write about ANY track: an article is a
        // piece of writing ABOUT a song, and the pinned track is a
        // reference -- not a possession. The deep link from the
        // track page's sidebar therefore pre-pins the track.
        $user = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        $otherTrack = Track::factory()->for(PersonaTest::personaOf($other))->create(['is_public' => true]);

        Livewire::actingAs($user)
            ->withQueryParams(['track' => $otherTrack->id])
            ->test(Editor::class)
            ->assertSet('trackId', $otherTrack->id);
    }

    public function test_articles_create_route_ignores_a_private_track_of_somebody_else(): void
    {
        // A private track of somebody else must stay out of
        // reach: the article's page renders the pinned track's
        // title.
        $user = User::factory()->create(['username' => 'sami']);
        $other = User::factory()->create(['username' => 'other']);
        $privateTrack = Track::factory()
            ->for(PersonaTest::personaOf($other))
            ->create(['is_public' => false]);

        Livewire::actingAs($user)
            ->withQueryParams(['track' => $privateTrack->id])
            ->test(Editor::class)
            ->assertSet('trackId', null);
    }

    public function test_articles_editor_save_creates_a_new_article_and_redirects_to_read_view(): void
    {
        $user = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', 'Hello world')
            ->set('bodyMarkdown', "# Heading\n\nSome **bold** text.")
            ->set('isPublic', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $persona = PersonaTest::personaOf($user);
        $article = $persona->articles()->where('title', 'Hello world')->first();
        $this->assertNotNull($article);
        $this->assertSame(1, $persona->articles()->count());
        $this->assertStringContainsString('<h1>Heading</h1>', (string) $article->body_html);
        $this->assertStringContainsString('<strong>bold</strong>', (string) $article->body_html);
    }

    public function test_articles_editor_save_with_no_title_fails_validation(): void
    {
        $user = User::factory()->create(['username' => 'sami']);
        Livewire::actingAs($user)
            ->test(Editor::class)
            ->set('title', '')
            ->set('bodyMarkdown', 'body')
            ->call('save')
            ->assertHasErrors(['title' => 'required']);
    }
}
