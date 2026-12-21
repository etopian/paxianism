<?php

declare(strict_types=1);

namespace App\Enums\Research;

/**
 * The reviewer PERSONA of the multi-agent peer review.
 *
 * A manuscript is not judged by one reviewer but by three, each
 * with its own lens and its own rubric criteria:
 *
 *   methodology -- does the method work? are the results
 *                  supported?
 *   literature  -- is the work situated in the scholarship, and
 *                  does it cite it honestly?
 *   clarity    -- can the work be read, understood and reproduced?
 *
 * The personas are the reason the review is worth publishing:
 * three independent lenses produce three independent reports, and
 * a reader can see WHERE the reviewers disagreed.
 *
 * The prompt of each persona is part of the rubric (see
 * `config/research.php`), so it is configurable per discipline.
 */
enum ReviewerPersona: string
{
    case Methodology = 'methodology';
    case Literature = 'literature';
    case Clarity = 'clarity';

    /**
     * The label shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Methodology => __('Methodology & Logic'),
            self::Literature => __('Literature Context'),
            self::Clarity => __('Clarity & Reproducibility'),
        };
    }

    /**
     * What this persona is looking at, in one line.
     *
     * It heads the reviewer's report, so a reader of the published
     * transparency record knows what the reviewer was asked.
     */
    public function remit(): string
    {
        return match ($this) {
            self::Methodology => __('Are the methods sound and do the conclusions follow from the evidence?'),
            self::Literature => __('Is the work placed in the scholarship, and are its references honest?'),
            self::Clarity => __('Can the work be read, understood and reproduced by somebody else?'),
        };
    }

    /**
     * The icon the persona's report carries.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Methodology => 'beaker',
            self::Literature => 'book-open',
            self::Clarity => 'eye',
        };
    }
}
