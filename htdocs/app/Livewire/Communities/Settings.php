<?php

declare(strict_types=1);

namespace App\Livewire\Communities;

use App\Livewire\Communities\Actions\ModAction;
use App\Models\Community;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Community settings page. Mounted at
 * `/c/{community:slug}/settings`.
 * Admin / owner only -- the mount-time
 * check 403s for non-admins.
 *
 * The form has the community's
 * editable fields:
 *  - name (3-80 chars)
 *  - description (max 500 chars)
 *  - feature toggles:
 *    - allow_text_posts
 *    - allow_image_posts
 *    - allow_link_posts
 *    - allow_voting
 *    - allow_comments
 *    - allow_post_flair
 *    - require_post_flair
 *    - comment_max_depth (1-10)
 *    - min_account_age_days (0+)
 *
 * `save()` validates and writes via
 * the `ModAction::updateSettings()`
 * helper (so the change is logged to
 * the mod log with the actor + reason
 * context).
 */
#[Layout('layouts.app')]
class Settings extends Component
{
    #[Locked]
    public Community $community;

    #[Validate('required|string|min:3|max:80')]
    public string $name = '';

    #[Validate('nullable|string|max:500')]
    public string $description = '';

    public bool $allowTextPosts = true;

    public bool $allowImagePosts = true;

    public bool $allowLinkPosts = true;

    public bool $allowVoting = true;

    public bool $allowComments = true;

    public bool $allowPostFlair = true;

    public bool $requirePostFlair = false;

    public int $commentMaxDepth = 5;

    public int $minAccountAgeDays = 0;

    public function mount(Community $community): void
    {
        // The rule lives in the policy (`CommunityPolicy::update`):
        // the community's admins may edit its settings.
        if (! Gate::forUser(Auth::user())->allows('update', $community)) {
            abort(403);
        }

        $this->community = $community;
        $this->name = $community->name;
        $this->description = $community->description ?? '';
        $merged = $community->mergedSettings();
        $this->allowTextPosts = (bool) $merged['allow_text_posts'];
        $this->allowImagePosts = (bool) $merged['allow_image_posts'];
        $this->allowLinkPosts = (bool) $merged['allow_link_posts'];
        $this->allowVoting = (bool) $merged['allow_voting'];
        $this->allowComments = (bool) $merged['allow_comments'];
        $this->allowPostFlair = (bool) $merged['allow_post_flair'];
        $this->requirePostFlair = (bool) $merged['require_post_flair'];
        $this->commentMaxDepth = (int) $merged['comment_max_depth'];
        $this->minAccountAgeDays = (int) $merged['min_account_age_days'];
    }

    public function save(): void
    {
        $this->validate();

        $this->validate([
            'commentMaxDepth' => 'required|integer|min:1|max:10',
            'minAccountAgeDays' => 'required|integer|min:0|max:365',
        ]);

        // Update the name and description.
        $this->community->update([
            'name' => $this->name,
            'description' => $this->description !== '' ? $this->description : null,
        ]);

        // Update the settings JSON via
        // the ModAction helper so the
        // change is logged.
        (new ModAction)->updateSettings(
            $this->community,
            [
                'allow_text_posts' => $this->allowTextPosts,
                'allow_image_posts' => $this->allowImagePosts,
                'allow_link_posts' => $this->allowLinkPosts,
                'allow_voting' => $this->allowVoting,
                'allow_comments' => $this->allowComments,
                'allow_post_flair' => $this->allowPostFlair,
                'require_post_flair' => $this->requirePostFlair,
                'comment_max_depth' => $this->commentMaxDepth,
                'min_account_age_days' => $this->minAccountAgeDays,
            ],
            reason: null,
        );

        session()->flash('status', 'Settings saved.');
        $this->redirectRoute('communities.settings', ['community' => $this->community->slug]);
    }

    public function render(): View
    {
        return view('livewire.communities.settings');
    }
}
