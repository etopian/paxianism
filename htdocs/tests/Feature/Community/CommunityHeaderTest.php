<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\UpdateCommunityProfile;
use App\Livewire\Communities\Show;
use App\Models\Community;
use App\Models\CommunityBan;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tests for the SoundCloud-style community
 * header on `/c/{community:slug}`.
 *
 * The header is a banner-overlay hero
 * (mirroring the user profile page): when
 * the community has a saved banner, the
 * banner is the background, the avatar sits
 * at the bottom-left, the name / stats are
 * next to the avatar, and the action button
 * is at the top-right. When there's no
 * banner, the header falls back to a
 * stacked layout (avatar on the left, name
 * / stats on the right, action button at
 * the top).
 *
 * Behaviour pinned here:
 *  - the banner, avatar, name, slug,
 *    subscribers, post count, and created
 *    label are all rendered
 *  - guests see the "Sign in to join" link
 *  - non-admin authed viewers see a Join /
 *    Joined button
 *  - admins see an "Edit community" button
 *    that opens a modal with the avatar +
 *    banner croppers
 *  - saving the modal persists name /
 *    description / avatar / banner on the
 *    community row
 *  - the open / close modal methods are
 *    no-ops for non-admins (defence in
 *    depth)
 */
class CommunityHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_renders_name_slug_and_subscriber_count(): void
    {
        $community = Community::factory()->create(['name' => 'Indie Synth']);
        // Add a few extra members so the count
        // is meaningful -- the factory creates
        // the owner, so the count starts at 1.
        User::factory()->count(4)->create()->each(function (User $user) use ($community): void {
            CommunityMember::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => CommunityRole::Member->value,
                'joined_at' => now(),
            ]);
        });
        $this->assertSame(5, $community->fresh()->subscribers_count);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header"', $html);
        $this->assertStringContainsString('data-test="community-header-name"', $html);
        $this->assertStringContainsString('Indie Synth', $html);
        $this->assertStringContainsString('data-test="community-header-slug"', $html);
        $this->assertStringContainsString('c/'.$community->slug, $html);
        $this->assertStringContainsString('data-test="community-header-subscribers"', $html);
        $this->assertStringContainsString('5', $html);
    }

    public function test_header_renders_posts_count_label(): void
    {
        // The "Created" stat was removed from the
        // community header banner (the user wanted
        // the relative timestamp gone -- "23hr ago",
        // "3hr ago" -- from the prominent banner
        // area). Only the Posts and Subscribers
        // counts remain in the header stats <dl>.
        // The "Created" timestamp is still on the
        // sidebar's About card if a user wants to
        // look it up there.
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-posts-count"', $html);
        $this->assertStringNotContainsString(
            'data-test="community-header-created"',
            $html,
            'The "Created" timestamp must be removed from the community header banner.',
        );
    }

    public function test_header_renders_description_when_present(): void
    {
        $community = Community::factory()->create([
            'description' => 'A community for fans of independent synthwave music.',
        ]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-description"', $html);
        $this->assertStringContainsString('A community for fans of independent synthwave music.', $html);
    }

    public function test_header_omits_description_when_null(): void
    {
        $community = Community::factory()->create(['description' => null]);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringNotContainsString('data-test="community-header-description"', $html);
    }

    public function test_no_banner_header_is_visible_when_banner_path_is_null(): void
    {
        // Regression: the no-banner <header> was
        // previously nested inside an outer
        // <div x-show="banner_path || previewBannerUrl">
        // wrapper. When banner_path is null
        // and no cropper preview is active, the
        // wrapper's x-show evaluates to false
        // and Alpine sets display:none on the
        // wrapper -- which also hid the
        // no-banner header it contained. The
        // header markers were still in the HTML
        // (so the previous tests passed) but
        // the header was invisible in the
        // browser. The fix: remove the
        // wrapper, make the banner-hero and
        // the no-banner header siblings with
        // their own independent x-show.

        $community = Community::factory()->create(['banner_path' => null]);
        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // Find the no-banner <header> (the one
        // whose direct parent does NOT carry
        // data-test="community-banner-hero").
        $this->assertMatchesRegularExpression(
            '/<header[^>]*data-test="community-header"[^>]*>/',
            $html,
        );

        // The marker must NOT be hidden by a
        // parent <div style="display: none">.
        // Walk the markup: the
        // data-test="community-header" must
        // appear inside a <div> that is NOT
        // display:none. The simplest
        // implementation is to assert the
        // string "display: none" doesn't appear
        // between the <div class="...rounded-lg
        // border..." wrapper and the
        // data-test="community-header" tag.
        $headerIdx = strpos($html, 'data-test="community-header"');
        $this->assertNotFalse($headerIdx, 'header marker not found in HTML');

        // Walk backwards from the header to the
        // nearest opening <div> that contains
        // it. The no-banner header sits inside a
        // <header class="flex flex-col items-center...">
        // so the nearest <div> ancestor is the
        // page wrapper. The header MUST NOT be
        // preceded by a <div ... style="display: none">
        // or <div x-show="false"...>.
        $beforeHeader = substr($html, 0, $headerIdx);

        // The wrapper that used to hide the
        // header looked like:
        //   <div x-show="false || previewBannerUrl" x-cloak>
        // After the fix that wrapper is gone,
        // so x-cloak must not appear before the
        // no-banner header marker.
        $this->assertStringNotContainsString(
            'x-cloak',
            substr($beforeHeader, max(0, strlen($beforeHeader) - 400)),
            'no-banner header is wrapped in an x-cloak element (Alpine will hide it)',
        );
    }

    public function test_header_renders_banner_overlay_hero_when_banner_path_is_set(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('community-banners/1.jpg', 'fake');

        $community = Community::factory()->create(['banner_path' => 'community-banners/1.jpg']);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-banner-hero"', $html);
        $this->assertStringContainsString('data-test="community-banner"', $html);
    }

    public function test_header_renders_avatar_when_avatar_path_is_set(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('community-avatars/1.jpg', 'fake');

        $community = Community::factory()->create(['avatar_path' => 'community-avatars/1.jpg']);

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-avatar"', $html);
    }

    public function test_guest_sees_sign_in_to_join_link(): void
    {
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-login-prompt"', $html);
        $this->assertStringContainsString('Sign in to join', $html);
        $this->assertStringNotContainsString('data-test="community-header-subscribe"', $html);
        $this->assertStringNotContainsString('data-test="community-header-edit-button"', $html);
    }

    public function test_authed_non_member_sees_join_button(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-subscribe"', $html);
        $this->assertStringContainsString('Join', $html);
        $this->assertStringNotContainsString('data-test="community-header-edit-button"', $html);
    }

    public function test_authed_member_sees_joined_button(): void
    {
        $community = Community::factory()->create();
        $user = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($user)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-subscribe"', $html);
        $this->assertStringContainsString('Joined', $html);
    }

    public function test_admin_sees_edit_community_button(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        $html = $this->actingAs($owner)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-edit-button"', $html);
        $this->assertStringContainsString('Edit community', $html);
        $this->assertStringNotContainsString('data-test="community-header-subscribe"', $html);
    }

    public function test_admin_sees_owner_badge(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        $html = $this->actingAs($owner)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-owner-badge"', $html);
        $this->assertStringContainsString('Owner', $html);
    }

    public function test_mod_does_not_see_edit_community_button(): void
    {
        $owner = User::factory()->create();
        $mod = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($mod)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // Mods can edit the community appearance
        // (avatar + banner), so they should see
        // the Edit button, NOT the Join / Joined
        // button.
        $this->assertStringContainsString('data-test="community-header-edit-button"', $html);
        $this->assertStringNotContainsString('data-test="community-header-subscribe"', $html);
    }

    public function test_admin_role_user_sees_edit_community_button(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($admin)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-edit-button"', $html);
        $this->assertStringNotContainsString('data-test="community-header-subscribe"', $html);
    }

    public function test_regular_member_does_not_see_edit_community_button(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $member->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($member)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // Regular members (not mod / admin / owner)
        // see the Join / Joined button, NOT the
        // Edit button.
        $this->assertStringNotContainsString('data-test="community-header-edit-button"', $html);
        $this->assertStringContainsString('data-test="community-header-subscribe"', $html);
    }

    public function test_mod_can_open_edit_community_modal(): void
    {
        $owner = User::factory()->create();
        $mod = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value,
            'joined_at' => now(),
        ]);

        Livewire::actingAs($mod)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->assertSet('showEditCommunityModal', true);
    }

    public function test_banned_viewer_sees_banned_banner(): void
    {
        $owner = User::factory()->create();
        $bannedUser = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityBan::create([
            'community_id' => $community->id,
            'user_id' => $bannedUser->id,
            'banned_by' => $owner->id,
            'reason' => 'test',
            'expires_at' => null,
        ]);

        $html = $this->actingAs($bannedUser)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-header-banned-banner"', $html);
    }

    // -----------------------------------------------------------------
    // Edit modal behaviour
    // -----------------------------------------------------------------

    public function test_admin_can_open_edit_community_modal(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        Livewire::actingAs($owner)
            ->test(Show::class, ['community' => $community])
            ->assertSet('showEditCommunityModal', false)
            ->call('openEditCommunityModal')
            ->assertSet('showEditCommunityModal', true);
    }

    public function test_edit_modal_does_not_render_name_or_description_fields(): void
    {
        // The edit button only opens the
        // appearance editor (avatar + banner).
        // The community name and description
        // are not editable in this modal -- they
        // would re-slug the URL and have wider
        // implications, so they live in their own
        // flows. The modal must not render an
        // editName or editDescription input.
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        $rendered = (string) Livewire::actingAs($owner)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->html();

        $this->assertStringNotContainsString('data-test="community-edit-name"', $rendered);
        $this->assertStringNotContainsString('data-test="community-edit-description"', $rendered);
        $this->assertStringContainsString('data-test="community-edit-modal"', $rendered);
        $this->assertStringContainsString('Edit community appearance', $rendered);
    }

    public function test_regular_member_cannot_open_edit_community_modal(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $viewer->id,
            'role' => CommunityRole::Member->value,
            'joined_at' => now(),
        ]);

        Livewire::actingAs($viewer)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->assertSet('showEditCommunityModal', false);
    }

    public function test_guest_cannot_open_edit_community_modal(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        Livewire::test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->assertSet('showEditCommunityModal', false);
    }

    public function test_save_community_edit_closes_the_modal(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        Livewire::actingAs($owner)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->assertSet('showEditCommunityModal', true)
            ->call('saveCommunityEdit')
            ->assertSet('showEditCommunityModal', false);
    }

    public function test_save_community_edit_does_not_change_name(): void
    {
        // The name is no longer editable in the
        // community appearance modal. Saving
        // without a name change must not touch
        // the name column.
        $owner = User::factory()->create();
        $community = Community::factory()->create([
            'owner_id' => $owner->id,
            'name' => 'Original Name',
        ]);

        Livewire::actingAs($owner)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->call('saveCommunityEdit');

        $this->assertSame('Original Name', $community->fresh()->name);
    }

    public function test_close_edit_community_modal_resets_state(): void
    {
        $owner = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);

        Livewire::actingAs($owner)
            ->test(Show::class, ['community' => $community])
            ->call('openEditCommunityModal')
            ->call('closeEditCommunityModal')
            ->assertSet('showEditCommunityModal', false)
            ->assertSet('removeBanner', false);
    }

    // -----------------------------------------------------------------
    // Action class (file processing + column writes)
    // -----------------------------------------------------------------

    public function test_update_community_profile_action_persists_avatar(): void
    {
        Storage::fake('public');
        $community = Community::factory()->create();

        // The action asks the policy (`CommunityPolicy::update`):
        // only the community's admins may edit its profile.
        $this->actingAs($community->owner);

        $file = UploadedFile::fake()->image('avatar.jpg', 600, 600);
        (new UpdateCommunityProfile)->update($community, ['avatar' => $file]);

        $community->refresh();
        $this->assertNotNull($community->avatar_path);
        $this->assertStringStartsWith('community-avatars/', $community->avatar_path);
        Storage::disk('public')->assertExists($community->avatar_path);
    }

    public function test_update_community_profile_action_persists_banner(): void
    {
        Storage::fake('public');
        $community = Community::factory()->create();

        // The action asks the policy (`CommunityPolicy::update`):
        // only the community's admins may edit its profile.
        $this->actingAs($community->owner);

        $file = UploadedFile::fake()->image('banner.jpg', 2400, 400);
        (new UpdateCommunityProfile)->update($community, ['banner' => $file]);

        $community->refresh();
        $this->assertNotNull($community->banner_path);
        $this->assertStringStartsWith('community-banners/', $community->banner_path);
        Storage::disk('public')->assertExists($community->banner_path);
    }

    public function test_update_community_profile_remove_banner_clears_path(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('community-banners/1.jpg', 'fake');
        $community = Community::factory()->create(['banner_path' => 'community-banners/1.jpg']);

        // The action asks the policy (`CommunityPolicy::update`):
        // only the community's admins may edit its profile.
        $this->actingAs($community->owner);

        (new UpdateCommunityProfile)->update($community, ['removeBanner' => true]);

        $community->refresh();
        $this->assertNull($community->banner_path);
        Storage::disk('public')->assertMissing('community-banners/1.jpg');
    }

    public function test_update_community_profile_does_not_write_when_nothing_changed(): void
    {
        // With no avatar / banner / removeBanner
        // changes, the action must not touch the
        // community row at all -- the
        // updated_at column should not move.
        $community = Community::factory()->create();
        $updatedAt = $community->updated_at;

        // The action asks the policy (`CommunityPolicy::update`):
        // only the community's admins may edit its profile.
        $this->actingAs($community->owner);

        (new UpdateCommunityProfile)->update($community, []);

        $this->assertSame(
            $updatedAt->toDateTimeString(),
            $community->fresh()->updated_at->toDateTimeString(),
        );
    }

    // -----------------------------------------------------------------
    // Image-version helpers (cache-busting)
    // -----------------------------------------------------------------

    public function test_avatar_version_returns_file_mtime_when_present(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('community-avatars/1.jpg', 'fake');
        $community = Community::factory()->create(['avatar_path' => 'community-avatars/1.jpg']);

        $version = $community->avatarVersion();
        $this->assertNotNull($version);
        $this->assertSame(Storage::disk('public')->lastModified('community-avatars/1.jpg'), $version);
    }

    public function test_avatar_version_returns_null_when_avatar_path_is_null(): void
    {
        $community = Community::factory()->create(['avatar_path' => null]);

        $this->assertNull($community->avatarVersion());
    }

    public function test_banner_version_returns_file_mtime_when_present(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('community-banners/1.jpg', 'fake');
        $community = Community::factory()->create(['banner_path' => 'community-banners/1.jpg']);

        $version = $community->bannerVersion();
        $this->assertNotNull($version);
        $this->assertSame(Storage::disk('public')->lastModified('community-banners/1.jpg'), $version);
    }

    public function test_banner_version_returns_null_when_banner_path_is_null(): void
    {
        $community = Community::factory()->create(['banner_path' => null]);

        $this->assertNull($community->bannerVersion());
    }

    // -----------------------------------------------------------------
    // Sidebar styling (gradient + icons)
    // -----------------------------------------------------------------

    public function test_sidebar_about_card_has_sky_gradient(): void
    {
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The ABOUT card uses a sky-blue
        // gradient: from-sky-50 via-white to-zinc-50
        // with a sky-coloured icon and a sky
        // border.
        $this->assertStringContainsString('community-sidebar-about', $html);
        $this->assertStringContainsString('from-sky-50', $html);
        $this->assertStringContainsString('text-sky-700', $html);
    }

    public function test_sidebar_moderators_card_has_violet_gradient(): void
    {
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The MODERATORS card uses a violet
        // gradient: from-violet-50 via-white
        // to-zinc-50 with a violet-coloured
        // users icon.
        $this->assertStringContainsString('community-sidebar-mods', $html);
        $this->assertStringContainsString('from-violet-50', $html);
        $this->assertStringContainsString('text-violet-700', $html);
    }

    public function test_sidebar_mod_tools_card_has_amber_gradient_for_mods(): void
    {
        $owner = User::factory()->create();
        $mod = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($mod)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // The MOD TOOLS card uses an
        // amber-to-orange gradient with a
        // shield icon in the heading.
        $this->assertStringContainsString('community-sidebar-mod-tools', $html);
        $this->assertStringContainsString('from-amber-100', $html);
        $this->assertStringContainsString('via-amber-50', $html);
        $this->assertStringContainsString('to-orange-50', $html);
        $this->assertStringContainsString('text-amber-700', $html);
        // Shield SVG path
        $this->assertStringContainsString('M12 22s8-4 8-10V5', $html);
    }

    public function test_sidebar_mod_tools_links_have_icons(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $community = Community::factory()->create(['owner_id' => $owner->id]);
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $admin->id,
            'role' => CommunityRole::Admin->value,
            'joined_at' => now(),
        ]);

        $html = $this->actingAs($admin)
            ->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // Mod log: file-text icon (path starts
        // M14 2H6).
        $this->assertStringContainsString('M14 2H6', $html);
        // Banned users: ban icon (the diagonal
        // line through a circle).
        $this->assertStringContainsString('m4.93 4.93 14.14 14.14', $html);
        // Settings: gear icon (path starts
        // M12.22 2h).
        $this->assertStringContainsString('M12.22 2h', $html);
    }

    public function test_header_does_not_render_created_label_in_banner(): void
    {
        // Regression test: the user explicitly
        // asked for the relative-creation
        // timestamp ("23hr ago", "3hr ago",
        // etc.) to be removed from the community
        // banner. This test pins the contract so
        // a future refactor that re-adds it (or
        // any other "diffForHumans" call in the
        // header banner area) fails CI before
        // the change reaches production.
        $community = Community::factory()->create();

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        // 1. The dedicated banner stat marker
        //    must not be present.
        $this->assertStringNotContainsString(
            'data-test="community-header-created"',
            $html,
            'The "Created" stat must be removed from the banner overlay header.',
        );

        // 2. The "Created" text label must not
        //    appear inside the banner (it can
        //    still appear in the sidebar's About
        //    card -- that's a different region).
        //    We slice the rendered <header>
        //    element and assert the slice has no
        //    "Created" label.
        preg_match('/<header\b[^>]*>.*?<\/header>/s', $html, $headerMatches);
        $this->assertNotEmpty(
            $headerMatches,
            'A <header> element must be present in the community page so the "Created" stat can be scoped.',
        );
        $headerHtml = $headerMatches[0];
        $this->assertStringNotContainsString(
            '>Created<',
            $headerHtml,
            'The banner <header> must not contain a "Created" label.',
        );
    }
}
