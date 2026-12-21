<?php

declare(strict_types=1);

namespace App\Enums\Research;

/**
 * The state of a single CITATION of a manuscript.
 *
 * The verifier asks OpenAlex and Crossref about every reference
 * the author wrote, and each reference lands in one of these
 * states:
 *
 *   verified  -- the DOI (or the title) was found, and the record
 *                the API returned MATCHES the reference the
 *                author wrote (the similarity is above the
 *                threshold in `config/research.php`).
 *   mismatch  -- the record was found, but it says something
 *                ELSE: a different title, a different year. This
 *                is the hallucinated citation -- the reference
 *                EXISTS, it just is not the one the author
 *                meant to cite.
 *   not_found -- nothing was found for the DOI or the title. The
 *                reference does not resolve at all.
 *   pending  -- the verification has not run yet.
 *
 * The distinction between `mismatch` and `not_found` is the
 * point of the whole exercise: a broken DOI is a typo, a mismatch
 * is a citation to the wrong work.
 */
enum CitationStatus: string
{
    /** The verification has not run yet. */
    case Pending = 'pending';

    /** The reference resolves and matches. */
    case Verified = 'verified';

    /** The reference resolves, but to a different work. */
    case Mismatch = 'mismatch';

    /** The reference does not resolve at all. */
    case NotFound = 'not_found';

    /**
     * Whether the reference resolved to a real work.
     *
     * A mismatch resolved too -- it is the author's problem, not
     * a broken link.
     */
    public function isResolved(): bool
    {
        return $this === self::Verified || $this === self::Mismatch;
    }

    /**
     * Whether the citation needs the author's attention.
     */
    public function isProblem(): bool
    {
        return $this === self::Mismatch || $this === self::NotFound;
    }

    /**
     * The label shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Verified => __('Verified'),
            self::Mismatch => __('Mismatch'),
            self::NotFound => __('Not found'),
        };
    }

    /**
     * The tone the badge carries in the interface.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'zinc',
            self::Verified => 'emerald',
            self::Mismatch => 'amber',
            self::NotFound => 'rose',
        };
    }
}
