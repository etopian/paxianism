<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserPermission;
use App\Models\ResearchManuscript;
use App\Models\User;

/**
 * The authorization of the research manuscripts.
 *
 * A manuscript is USER-scoped: the corresponding author is an
 * account, and the co-authors are named in the manuscript's own
 * author list (they do not have to have accounts at all).
 *
 * There are three kinds of viewer:
 *
 *   - the AUTHOR: the account that owns the submission. It may
 *     see it at every stage, edit it while it is editable, revise
 *     it when the editors ask for changes, and withdraw it.
 *   - the EDITORS: the accounts that hold the `review-research`
 *     permission. They may read every manuscript, decide on it
 *     and publish it.
 *   - EVERYBODY ELSE: a published article, and nothing else.
 */
class ResearchManuscriptPolicy extends Policy
{
    /**
     * Whether the viewer may SEE the manuscript.
     *
     * A published article is public. An unpublished one is
     * visible to its author and to the editors -- and to nobody
     * else: a manuscript under review must not leak.
     */
    public function view(?User $user, ResearchManuscript $manuscript): bool
    {
        if ($manuscript->isPublished()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $manuscript->isOwnedBy($user) || $this->isEditor($user);
    }

    /**
     * Whether the account may open the submission list at all.
     */
    public function viewAny(?User $user): bool
    {
        return $user !== null;
    }

    /**
     * Whether the account may EDIT the manuscript.
     *
     * Only the author, and only while the manuscript is editable
     * (a draft, or one the editors sent back for a revision). A
     * manuscript under review is frozen: the reviewers score what
     * was submitted, so the text may not change under them.
     */
    public function update(User $user, ResearchManuscript $manuscript): bool
    {
        return $manuscript->isOwnedBy($user) && $manuscript->state->isEditable();
    }

    /**
     * Whether the account may SUBMIT a manuscript (and revise
     * one the editors sent back).
     */
    public function submit(User $user, ResearchManuscript $manuscript): bool
    {
        if (! $manuscript->isOwnedBy($user)) {
            return false;
        }

        return $manuscript->state->isEditable();
    }

    /**
     * Whether the account may WITHDRAW a manuscript.
     *
     * A published article cannot be withdrawn -- it is a fact by
     * now. Everything else its author may pull back.
     */
    public function withdraw(User $user, ResearchManuscript $manuscript): bool
    {
        return $manuscript->isOwnedBy($user) && ! $manuscript->isPublished();
    }

    /**
     * Whether the account may DECIDE on the manuscript.
     *
     * The decision (accept, request revisions, reject) belongs to
     * the editors.
     */
    public function decide(User $user, ResearchManuscript $manuscript): bool
    {
        return $this->isEditor($user);
    }

    /**
     * Whether the account may PUBLISH the manuscript.
     */
    public function publish(User $user, ResearchManuscript $manuscript): bool
    {
        return $this->isEditor($user);
    }

    /**
     * Whether the account may read the PEER REVIEW reports of
     * the manuscript.
     *
     * The reports are published with an accepted article, so
     * everybody may read them there. A manuscript that is still
     * in the pipeline is another matter: its reports are read by
     * its author and by the editors.
     */
    public function viewReviews(?User $user, ResearchManuscript $manuscript): bool
    {
        if ($manuscript->isPublished()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $manuscript->isOwnedBy($user) || $this->isEditor($user);
    }

    /**
     * Whether the account may see the SIMILARITY report of the
     * manuscript -- which published article it is closest to.
     */
    public function viewSimilarity(?User $user, ResearchManuscript $manuscript): bool
    {
        if ($manuscript->isPublished()) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $manuscript->isOwnedBy($user) || $this->isEditor($user);
    }

    /**
     * Whether the account may list the manuscripts in the
     * EDITORIAL QUEUE.
     */
    public function viewQueue(?User $user): bool
    {
        return $user !== null && $this->isEditor($user);
    }

    /**
     * Whether the account is one of the journal's EDITORS.
     *
     * The permission is read HERE and nowhere else -- the layer
     * of the authorization reads it, the components and the views
     * ask the policy.
     */
    private function isEditor(User $user): bool
    {
        return $this->permits($user, UserPermission::ReviewResearch);
    }
}
