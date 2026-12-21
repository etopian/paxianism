<?php

declare(strict_types=1);

namespace App\Enums\Research;

/**
 * The decision the editors took on a manuscript.
 *
 * The decision is part of the published transparency record: a
 * reader sees not only WHAT the reviewers said but what the
 * editors DID about it.
 */
enum EditorialDecision: string
{
    /** Accept it as it stands. */
    case Accept = 'accept';

    /** Accept it after a minor revision. */
    case MinorRevision = 'minor_revision';

    /** Send it back for a major revision. */
    case MajorRevision = 'major_revision';

    /** Turn it down. */
    case Reject = 'reject';

    /**
     * Whether the decision sends the manuscript back to its
     * author.
     */
    public function requestsRevision(): bool
    {
        return $this === self::MinorRevision || $this === self::MajorRevision;
    }

    /**
     * Whether the decision accepts the manuscript.
     */
    public function isAcceptance(): bool
    {
        return $this === self::Accept || $this === self::MinorRevision;
    }

    /**
     * The label shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Accept => __('Accept'),
            self::MinorRevision => __('Accept after minor revisions'),
            self::MajorRevision => __('Major revisions required'),
            self::Reject => __('Reject'),
        };
    }
}
