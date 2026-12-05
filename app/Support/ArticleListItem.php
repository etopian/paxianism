<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Article;
use App\Models\Persona;
use Carbon\CarbonInterface;

/**
 * Normalised list-item shape used by
 * `App\Livewire\Articles\Index` and
 * the article card partial.
 *
 * The list merges two sources --
 * articles the persona authored and
 * articles the persona has reposted --
 * so the card needs a uniform
 * payload for both. Using a
 * readonly class rather than a
 * `stdClass` lets PHPStan (and
 * humans) follow the field types.
 */
final readonly class ArticleListItem
{
    public function __construct(
        public Article $article,
        public Persona $originalAuthor,
        public ?Persona $repostedBy,
        public CarbonInterface $sortAt,
    ) {}
}
