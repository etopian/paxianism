<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Livewire\Communities\Actions\ToggleSubscription;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The communities index -- a paginated list of
 * every public community, sorted by
 * `subscribers_count DESC`. Lives at
 * `/communities`.
 *
 * The MVP doesn't have a "your communities"
 * feed (a per-user list of subscribed
 * communities), so the index is the only
 * discovery surface. Users can also reach a
 * community via direct URL
 * (`/c/{community:slug}`), or by clicking
 * a community link in a notification / on a
 * user's profile.
 *
 * Each row shows the community's name, a
 * one-line description, and the subscriber
 * count. The "join" / "joined" button toggles
 * the subscription via the
 * `Communities\Actions\ToggleSubscription`
 * action -- for guests the button is hidden
 * and a "Sign in to join" link is shown
 * instead.
 */
#[Layout('layouts.landing')]
class Discover extends Component
{
    use WithPagination;

    /**
     * Disable the URL `?page=N` query
     * string. The discover page uses
     * simple page numbers (`?page=2`,
     * `?page=3`) for SEO and so shared
     * links survive a refresh; Livewire's
     * default URL state would otherwise
     * prefix the page with the current
     * Livewire component's snapshot,
     * which is uglier.
     *
     * @var array<string, mixed>
     */
    protected $queryString = [];

    /**
     * Toggle the subscription for a given
     * community. Called from the
     * `community-card` partial via
     * `wire:click="toggleSubscription(N)"`.
     * Delegates to the
     * `ToggleSubscription` action, which
     * enforces the auth / ban / owner
     * guards in one place.
     *
     * After the toggle we re-query the
     * `subscribedIds` collection so the
     * card flips from "Join" to "Joined"
     * without a full refresh.
     */
    public function toggleSubscription(int $communityId): void
    {
        if (Auth::id() === null) {
            $this->redirectRoute('login');

            return;
        }

        $community = Community::find($communityId);
        if ($community === null) {
            return;
        }

        (new ToggleSubscription)->toggle($community);
    }

    public function render(): View
    {
        // The SEO metadata of the communities directory.
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Communities',
            __('Find the communities of :site: the places where the listeners of a scene, a genre or a cause meet.', [
                'site' => (string) config('app.name', 'Paxianism'),
            ]),
            route('communities.discover'),
        ));

        $userId = Auth::id();

        $communities = Community::query()
            ->orderByDesc('subscribers_count')
            ->orderBy('name')
            ->paginate(24);

        // Pre-compute which communities the current
        // user is subscribed to so the card list can
        // show a "Joined" badge without a per-row
        // query. The IDs are returned in a flat array
        // so the view can do a cheap `in_array` check.
        $subscribedIds = $userId === null
            ? []
            : CommunityMember::query()
                ->where('user_id', $userId)
                ->whereIn('community_id', $communities->getCollection()->pluck('id'))
                ->pluck('community_id')
                ->all();

        return view('livewire.communities.discover', [
            'communities' => $communities,
            'subscribedIds' => $subscribedIds,
        ]);
    }
}
