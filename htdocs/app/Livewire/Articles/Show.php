<?php

declare(strict_types=1);

namespace App\Livewire\Articles;

use App\Livewire\Actions\ToggleArticleRepost;
use App\Models\Article;
use App\Models\Persona;
use App\Support\ActingPersona;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public read view for an Article. The
 * URL is `/p/{persona:slug}/articles/
 * {article:slug}` (mirroring the track
 * page's owner-encoded URL pattern).
 *
 * Visibility: public articles are
 * open to anonymous viewers; private
 * articles (the `is_public` flag is
 * off) are 404 to non-owners so the
 * existence of a private slug doesn't
 * leak.
 *
 * Rendering strategy: the article's
 * `body_html` was rendered to safe
 * HTML on save and stored in the DB
 * (see `Article::boot()`'s `saving`
 * hook + `MarkdownRenderer`).
 * The view just `echo`s the cached
 * HTML inside a Tailwind
 * `prose` container -- no re-parsing
 * on every page load.
 *
 * Track embed: when the article has
 * a `track_id`, the view renders the
 * SoundCloud-style card just above
 * the article body. The card uses
 * the existing `cardWaveform` Alpine
 * factory so the global player can
 * pick up the embedded track on
 * click -- the same play-head
 * coordination as the track card on
 * listing pages.
 *
 * Layout: `layouts.landing` -- the
 * read view is public-friendly, with
 * the global player at the bottom.
 */
#[Layout('layouts.landing')]
#[Title('Article')]
class Show extends Component
{
    #[Locked]
    public Article $article;

    public function mount(Persona $persona, Article $article): void
    {
        // Owner validation: the URL is
        // `/p/{persona}/articles/{slug}` so
        // the slug must match the
        // article's author. URL smuggling
        // (navigating to
        // /p/demo/articles/other-slug) 404s.
        abort_unless((int) $article->persona_id === (int) $persona->id, 404);

        // Visibility: private articles
        // 404 for anybody who does not
        // manage the publishing persona,
        // and a BLOCKED persona's articles
        // are hidden with the rest of its
        // public content (the managers and
        // a `moderate-content` holder keep
        // access).
        //
        // The rule lives in the policy
        // (`ArticlePolicy::view`). We do it
        // here (not in the route) so
        // public/anonymous viewers get the
        // same 404 for a non-existent slug,
        // a private slug, and a
        // URL-smuggled slug.
        if (! Gate::forUser(Auth::user())->allows('view', $article)) {
            abort(404);
        }

        $this->article = $article;
    }

    /**
     * The current viewer has already
     * reposted this article. Used by
     * the "Repost" button to flip its
     * label / state without a
     * roundtrip to a separate
     * "is_reposted" endpoint.
     */
    #[Computed]
    public function viewerHasReposted(): bool
    {
        $viewerPersonaId = ActingPersona::id();
        if ($viewerPersonaId === null) {
            return false;
        }

        return $this->article->reposts()
            ->where('persona_id', $viewerPersonaId)
            ->exists();
    }

    /**
     * The current viewer is the
     * author. Used to hide the
     * "Repost" button on the
     * author's own article (the
     * boot hook on `ArticleRepost`
     * would reject a self-repost
     * anyway, but the UI should
     * hide the affordance so the
     * user doesn't try).
     */
    #[Computed]
    public function isOwner(): bool
    {
        $viewer = Auth::user();

        // The rule lives in the policy (`ArticlePolicy::update`).
        return $viewer !== null && Gate::forUser($viewer)->allows('update', $this->article);
    }

    /**
     * Invoked by the "Repost" button.
     * Delegates to the `ToggleArticleRepost`
     * action so the same logic is
     * reachable from any UI surface
     * (e.g. a "Repost to my profile"
     * menu on the article card).
     */
    public function toggleRepost(): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            return;
        }

        try {
            (new ToggleArticleRepost)->toggle($this->article, (int) $userId);
        } catch (\LogicException $e) {
            // Self-repost attempt --
            // shouldn't happen because
            // the button is hidden for
            // the author, but a
            // crafted request could
            // still hit this path. We
            // silently no-op rather
            // than throw, because
            // the action threw for a
            // domain-rule reason, not
            // a server error.
            return;
        }

        $this->article->refresh();
    }

    public function render(): View
    {
        // The SEO metadata of the article.
        app(SeoContext::class)->set(Seo::forArticle($this->article));

        return view('livewire.articles.show', [
            'article' => $this->article,
        ]);
    }
}
