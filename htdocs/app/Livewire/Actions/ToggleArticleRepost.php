<?php

declare(strict_types=1);

namespace App\Livewire\Actions;

use App\Models\Article;
use App\Models\ArticleRepost;
use App\Models\Persona;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Repost / un-repost an article.
 *
 * Mirrors `ToggleRepost` (the track
 * equivalent): look up an existing
 * repost row for the (persona, article)
 * pair; if it exists, delete it; if
 * it doesn't, create one. The
 * underlying `ArticleRepost` model
 * has boot hooks that maintain the
 * article's `reposts_count` counter
 * cache and reject self-reposts.
 *
 * Invoked from the article read view
 * (`App\Livewire\Articles\Show::
 * toggleRepost`) and from the
 * article card's "Repost" button.
 */
class ToggleArticleRepost
{
    public function toggle(Article $article, Persona|int $persona): void
    {
        $personaId = (int) ($persona instanceof Persona ? $persona->id : $persona);

        // The rule lives in the policy (`ArticlePolicy::repost`): the
        // article has to be visible to the visitor.
        if (! Gate::forUser(Auth::user())->allows('repost', $article)) {
            return;
        }

        $existing = ArticleRepost::query()
            ->where('persona_id', $personaId)
            ->where('article_id', $article->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return;
        }

        // Self-repost protection: the
        // `ArticleRepost::creating` boot
        // hook throws if the persona_id
        // matches the article's author.
        // We let the exception propagate
        // up to the caller; the Livewire
        // component catches and silently
        // no-ops (the UI doesn't expose
        // a Repost button to the author
        // anyway).
        ArticleRepost::create([
            'persona_id' => $personaId,
            'article_id' => $article->id,
            'created_at' => now(),
        ]);
    }
}
