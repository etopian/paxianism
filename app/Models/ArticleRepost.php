<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ArticleRepostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A repost of an article: one persona surfacing another persona's
 * article on its own articles tab.
 *
 * @property int $id
 * @property int $persona_id
 * @property int $article_id
 * @property Carbon $created_at
 * @property-read Persona $persona
 * @property-read Article $article
 */
#[Fillable(['persona_id', 'article_id', 'created_at'])]
class ArticleRepost extends Model
{
    /** @use HasFactory<ArticleRepostFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Bootstrap the model. Two concerns:
     *
     *  1. No self-reposts. The unique
     *     (persona_id, article_id) constraint
     *     doesn't cover this case (the
     *     pair is always distinct from the
     *     author's own persona_id + article_id).
     *     Throw at the model layer so the
     *     Livewire action gets a clear
     *     error.
     *  2. Counter cache. The article's
     *     `reposts_count` is incremented /
     *     decremented in the boot hooks
     *     so the read view never has to
     *     issue a COUNT(*).
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $repost): void {
            if ($repost->persona_id === $repost->article->persona_id) {
                throw new \LogicException('You cannot repost your own article.');
            }
        });

        static::created(function (self $repost): void {
            $repost->article()->increment('reposts_count');
        });

        static::deleted(function (self $repost): void {
            $repost->article()->decrement('reposts_count');
        });
    }

    /**
     * @return BelongsTo<Persona, $this>
     */
    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
