<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Article;
use App\Models\User;

/**
 * Authorization for the articles.
 *
 * An article belongs to a persona, so the question is whether the
 * account may manage the content of the persona that published it.
 */
class ArticlePolicy extends Policy
{
    /**
     * Whether the viewer may SEE the article.
     */
    public function view(?User $user, Article $article): bool
    {
        // A BLOCKED persona's articles are hidden with the rest of
        // its public content -- the managers and a `moderate-content`
        // holder keep access.
        if (! $article->persona->visibleTo($user)) {
            return false;
        }

        if ($article->is_public) {
            return true;
        }

        return $user !== null && $article->persona->isManagedBy($user);
    }

    /**
     * Whether the account may edit the article.
     */
    public function update(User $user, Article $article): bool
    {
        return $this->managesPersonaContent($user, $article->persona);
    }

    /**
     * Whether the account may delete the article.
     */
    public function delete(User $user, Article $article): bool
    {
        return $this->managesPersonaContent($user, $article->persona);
    }

    /**
     * Whether the account may repost the article to its own profile.
     */
    public function repost(?User $user, Article $article): bool
    {
        // A private article is not shared -- and neither is the
        // article of a BLOCKED persona.
        //
        // The user is optional: the repost is posted AS a persona,
        // and the article's own visibility is what decides.
        return $article->is_public && ! $article->persona->isBlocked();
    }
}
