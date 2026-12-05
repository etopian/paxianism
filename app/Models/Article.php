<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\GeneratesUniqueArticleSlugs;
use App\Support\MarkdownRenderer;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $persona_id
 * @property int|null $track_id
 * @property string $slug
 * @property string|null $title
 * @property string|null $body_markdown
 * @property string|null $body_html
 * @property string|null $cover_image_path
 * @property bool $is_public
 * @property int $reposts_count
 * @property int $comments_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Persona $persona
 * @property-read Track|null $track
 * @property-read Collection<int, ArticleRepost> $reposts
 * @property-read Collection<int, Comment> $comments
 */
#[Fillable([
    'persona_id',
    'track_id',
    'slug',
    'title',
    'body_markdown',
    'body_html',
    'cover_image_path',
    'is_public',
    'tags',
])]
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use GeneratesUniqueArticleSlugs, HasFactory;

    /**
     * Bootstrap the model. Two concerns
     * live here:
     *
     *  1. Slug auto-generation: if the
     *     slug is empty when creating,
     *     generate one from the title
     *     (or, if no title, a generic
     *     `article` prefix).
     *  2. Markdown rendering: the
     *     `body_markdown` column is
     *     rendered to `body_html` on
     *     every save so the read view
     *     doesn't have to re-parse on
     *     every page load.
     *
     * The boot hook uses a `saving`
     * listener (not `creating`) so the
     * render also runs on UPDATES --
     * when the author edits the
     * markdown, the cached HTML is
     * refreshed in the same DB write.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $article): void {
            if (empty($article->slug)) {
                $article->slug = static::generateUniqueArticleSlug(
                    $article->title ?? '',
                );
            }

            // Always re-render the body_html
            // when body_markdown changes.
            // The renderer is a pure function
            // of the input markdown, so the
            // result is the same on every
            // save -- but we re-run it
            // anyway so the cached HTML
            // never goes stale relative to
            // the markdown source.
            //
            // The renderer is injected via
            // `app()` rather than via the
            // constructor because the model
            // boot hooks run before the
            // container can wire
            // constructor dependencies.
            $article->body_html = app(MarkdownRenderer::class)
                ->render($article->body_markdown);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'reposts_count' => 'integer',
            'comments_count' => 'integer',
        ];
    }

    /**
     * The persona that authored the article.
     *
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * The optional track this article is
     * pinned to. Null when the article
     * stands alone (text-only or
     * image-only posts without a track).
     *
     * @return BelongsTo<Track, $this>
     */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /**
     * All reposts of this article.
     *
     * @return HasMany<ArticleRepost, $this>
     */
    public function reposts(): HasMany
    {
        return $this->hasMany(ArticleRepost::class);
    }

    /**
     * All comments on this article.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Use the slug as the route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Scope to public articles. Used by
     * the public listing / search views
     * so they don't have to remember the
     * `where('is_public', true)` clause
     * everywhere.
     *
     * @param  Builder<Article>  $query
     * @return Builder<Article>
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    /**
     * Scope to articles authored by a
     * given persona. The inverse relation
     * is also available via the
     * `Persona::articles()` hasMany -- use
     * this scope when the caller has a
     * Persona but doesn't want to load
     * the relation.
     *
     * @param  Builder<Article>  $query
     * @return Builder<Article>
     */
    public function scopeByPersona(Builder $query, Persona $persona): Builder
    {
        return $query->where('persona_id', $persona->id);
    }

    /**
     * Extract the URLs of all images
     * referenced in the article's
     * markdown. The read view uses this
     * to decide whether to render the
     * gallery lightbox (3+ images), a
     * single responsive image (1
     * image), or no image treatment
     * (0 images). The list is built by
     * scanning for `![alt](url)`
     * patterns in the raw markdown --
     * the cached `body_html` would also
     * work, but parsing it back out
     * would be more brittle.
     *
     * @return array<int, string>
     */
    public function imageUrls(): array
    {
        $markdown = $this->body_markdown ?? '';
        if ($markdown === '') {
            return [];
        }

        preg_match_all('/!\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * "Text only" means the article has
     * a non-empty markdown body and
     * zero image references. Pure
     * prose posts -- Medium-style
     * essays.
     */
    public function isTextOnly(): bool
    {
        $markdown = $this->body_markdown ?? '';

        return $markdown !== '' && $this->imageUrls() === [];
    }

    /**
     * "Image only" means the markdown
     * body has at least one image
     * reference and no non-image
     * content. Used to decide whether
     * the read view should skip the
     * prose styling and just show the
     * gallery full-bleed.
     */
    public function isImageOnly(): bool
    {
        $markdown = $this->body_markdown ?? '';
        $images = $this->imageUrls();

        if ($images === []) {
            return false;
        }

        // Strip image syntax and any
        // whitespace; if anything is
        // left, the article has prose
        // alongside the images.
        $stripped = (string) preg_replace(
            '/!\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',
            '',
            $markdown,
        );

        return trim($stripped) === '';
    }

    /**
     * Plain-text excerpt for listing
     * cards. The first 200 characters
     * of the rendered HTML, stripped of
     * any HTML tags. Truncated on a
     * word boundary so the trailing
     * fragment doesn't break in the
     * middle of a word.
     */
    public function excerpt(int $length = 200): string
    {
        $text = trim((string) preg_replace(
            '/\s+/',
            ' ',
            strip_tags((string) $this->body_html),
        ));

        if ($text === '' || mb_strlen($text) <= $length) {
            return $text;
        }

        $truncated = mb_substr($text, 0, $length);
        $lastSpace = mb_strrpos($truncated, ' ');

        if ($lastSpace !== false && $lastSpace > $length * 0.5) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return $truncated.'…';
    }
}
