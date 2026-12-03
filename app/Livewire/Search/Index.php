<?php

declare(strict_types=1);

namespace App\Livewire\Search;

use App\Concerns\InteractsWithTrackLikesAndReposts;
use App\Concerns\InteractsWithTrackPromotion;
use App\Models\Track;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cross-entity search. Queries track title / description and user
 * name / username with a single `q` URL parameter.
 *
 * Search runs two simple LIKE queries; for an MVP this is plenty.
 * SQLite's LIKE is case-insensitive for ASCII; on Postgres the
 * `LOWER()` wrapping keeps parity. We cap each result set at 25.
 *
 * @property-read Collection<int, Track> $tracks
 * @property-read Collection<int, User>  $users
 */
#[Layout('layouts.landing')]
#[Title('Search')]
class Index extends Component
{
    use InteractsWithTrackLikesAndReposts, InteractsWithTrackPromotion;

    /**
     * Search query, bound to ?q= in the URL.
     */
    #[Url(as: 'q', except: '')]
    public string $query = '';

    private const LIMIT = 25;

    /**
     * The longest query we search for. A longer one is truncated
     * instead of being passed to the database: the query is used
     * in a `LIKE '%...%'` pattern, so an unbounded string means an
     * unbounded scan (and an unbounded URL).
     */
    private const MAX_QUERY_LENGTH = 100;

    /**
     * The (trimmed, length-capped) search query.
     */
    private function searchQuery(): string
    {
        return mb_substr(trim($this->query), 0, self::MAX_QUERY_LENGTH);
    }

    /**
     * @return Collection<int, Track>
     */
    #[Computed]
    public function tracks(): Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new Collection;
        }

        $like = '%'.strtolower($q).'%';

        return Track::query()
            ->where('is_public', true)
            ->where(function ($builder) use ($like): void {
                $builder->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$like]);
            })
            ->with('user:id,name,username,avatar_path')
            ->latest('created_at')
            ->limit(self::LIMIT)
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new Collection;
        }

        $like = '%'.strtolower($q).'%';

        return User::query()
            ->whereRaw('LOWER(name) LIKE ?', [$like])
            ->orWhereRaw('LOWER(username) LIKE ?', [$like])
            ->limit(self::LIMIT)
            ->get();
    }

    /**
     * Distinct tags whose name contains the query. JSON-search
     * syntax varies per DB; for MVP we just `LIKE` the JSON-encoded
     * text. Good enough for small libraries.
     *
     * @return SupportCollection<int, string>
     */
    #[Computed]
    public function tags(): SupportCollection
    {
        $q = $this->searchQuery();

        if ($q === '') {
            return new SupportCollection;
        }

        $like = '%'.strtolower($q).'%';

        return Track::query()
            ->where('is_public', true)
            ->whereNotNull('tags')
            ->whereRaw('LOWER(tags) LIKE ?', [$like])
            ->pluck('tags')
            ->flatten()
            ->unique()
            ->filter(fn (string $tag) => str_contains(strtolower($tag), strtolower($q)))
            ->sort()
            ->values();
    }

    public function render(): View
    {
        return view('livewire.search.index');
    }
}
