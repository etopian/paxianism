<?php

declare(strict_types=1);

namespace App\Enums\Research;

/**
 * The state of a research manuscript.
 *
 * The pipeline is a straight line, and the states are the stops
 * along it:
 *
 *   draft ──submit──▶ submitted ──▶ under_review ──┬─▶ accepted ──▶ published
 *                         │                          │
 *                         │                          └─▶ revision_requested ──▶ ...
 *                         │                                             (back to under_review)
 *                         └─▶ rejected
 *
 * The ORDER of the pipeline lives in the JOBS, not in the states:
 * the citation verification job finishes and THEN dispatches the
 * peer review, so the queue itself decides what runs first. The
 * states only say where a manuscript stands.
 *
 * `accepted` and `published` are two states on purpose: an
 * accepted article is a decision, a published article is a fact
 * (it has a DOI, a date and a permanent URL).
 */
enum ManuscriptStatus: string
{
    /** Written but not submitted. Only its author sees it. */
    case Draft = 'draft';

    /** Submitted; the citation verification is queued or running. */
    case Submitted = 'submitted';

    /** The AI peer review is queued or running. */
    case UnderReview = 'under_review';

    /** The editors asked for changes; the author may revise. */
    case RevisionRequested = 'revision_requested';

    /** The editors accepted it. Not yet published. */
    case Accepted = 'accepted';

    /** Published: it has a DOI, a date and a permanent URL. */
    case Published = 'published';

    /** The editors turned it down. */
    case Rejected = 'rejected';

    /**
     * The states a manuscript may still be EDITED in.
     *
     * A manuscript under review is frozen: the reviewers score
     * what was submitted, so the text may not change under them.
     * A revision is a NEW VERSION, not an edit in place -- the
     * revision history is part of the published transparency
     * record.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::RevisionRequested;
    }

    /**
     * Whether the manuscript is visible to the public.
     *
     * Only a PUBLISHED article is: everything else is either the
     * author's own draft or the editors' business.
     */
    public function isPublic(): bool
    {
        return $this === self::Published;
    }

    /**
     * Whether the peer review may still run for it.
     */
    public function isReviewable(): bool
    {
        return $this === self::Submitted || $this === self::UnderReview || $this === self::RevisionRequested;
    }

    /**
     * The label shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Submitted => __('Submitted'),
            self::UnderReview => __('Under review'),
            self::RevisionRequested => __('Revision requested'),
            self::Accepted => __('Accepted'),
            self::Published => __('Published'),
            self::Rejected => __('Rejected'),
        };
    }

    /**
     * The tone the badge carries in the interface.
     *
     * The tone is a plain string so the view does not have to know
     * which states exist -- the view asks the enum.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Submitted, self::UnderReview => 'amber',
            self::RevisionRequested => 'amber',
            self::Accepted => 'sky',
            self::Published => 'emerald',
            self::Rejected => 'rose',
        };
    }
}
