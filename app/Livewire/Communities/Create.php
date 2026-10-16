<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The community-creation form. Mounted at
 * `/communities/create`. Authenticated users
 * fill in a name and an optional description;
 * on submit a new community is created with the
 * user as owner, AND the owner's
 * `CommunityMember` row is created in the same
 * transaction so the owner is automatically
 * subscribed to their own community.
 *
 * Slug is generated server-side from the name
 * via the `GeneratesUniqueCommunitySlugs`
 * concern (no slug field on the form -- the
 * user types a display name and we derive the
 * URL-safe slug for them).
 *
 * On success the form redirects to the new
 * community's feed page
 * (`route('communities.show', $community)`).
 *
 * The "back" link on the page sends the user
 * to `/communities` (the discover page) so
 * creating a community is always a one-step
 * flow: create -> land on the new community.
 */
#[Layout('layouts.app')]
class Create extends Component
{
    #[Validate('required|string|min:3|max:80')]
    public string $name = '';

    #[Validate('nullable|string|max:500')]
    public string $description = '';

    /**
     * Save the new community. Validation errors
     * are surfaced via the standard Livewire
     * `$errors` bag; the call to `validate()`
     * throws a `ValidationException` which
     * Livewire catches and renders inline.
     */
    public function save(): void
    {
        $this->validate();

        $userId = Auth::id();
        if ($userId === null) {
            $this->redirectRoute('login');

            return;
        }

        // We use a transaction so the community
        // row and the owner's CommunityMember
        // row are created atomically. The boot
        // hook on CommunityMember increments
        // `subscribers_count` on `created` --
        // without the transaction, a crash
        // between the two creates would leave
        // the count off-by-one.
        $community = \DB::transaction(function () use ($userId): Community {
            $community = Community::create([
                'name' => $this->name,
                'description' => $this->description !== '' ? $this->description : null,
                'owner_id' => $userId,
                'is_private' => false,
                'settings' => Community::defaultSettings(),
            ]);

            CommunityMember::create([
                'community_id' => $community->id,
                'user_id' => $userId,
                'role' => CommunityRole::Owner->value,
                'joined_at' => now(),
            ]);

            return $community;
        });

        session()->flash('status', 'Community created.');

        $this->redirectRoute('communities.show', ['community' => $community->slug]);
    }

    public function render(): View
    {
        return view('livewire.communities.create');
    }
}
