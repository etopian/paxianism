# Community Feature — Implementation Plan

A Reddit-like community feature for the existing SoundCloud MVP. Communities
are top-level entities (alongside the existing user-scoped tracks) where users
can post text/image/link posts, comment, vote, and moderate. Communities have
their own feature toggles, moderator team, and moderation tools.

This is a major new content surface. The existing **Teams** feature stays
as-is (it powers the team-scoped dashboard / library / etc.). Communities
are a separate, public-first feature with their own URL space.

---

## 1. Scope

### In scope

| Area | Feature |
| --- | --- |
| **Communities** | Create / edit / delete communities; public + private; per-community feature toggles |
| **Membership** | Join / leave; subscriber list; "subscribed" feed |
| **Roles** | Owner, Admin, Moderator, Contributor, Member — each with distinct permissions |
| **Moderator management** | Owner promotes/demotes mods; mod list page; mod can step down |
| **Feature toggles** | Per-community on/off: text posts, image posts, link posts, voting, comments, post flair |
| **Posts** | Create / edit / delete posts; text body, image attachments, optional link, optional title, optional flair |
| **Voting** | Upvote / downvote posts and comments; one vote per user per item; net score counter cache |
| **Comments** | Threaded comments on posts; same voting as posts; max depth 5 |
| **Feed** | `/c/{slug}` = subscribed feed; `/c/{slug}/all` = chronological; sort by hot / new / top / controversial |
| **Moderation tools** | Pin posts, lock comments, remove posts/comments, ban users from community, view mod log |
| **Mod log** | Audit trail of every mod action (sticky/lock/remove/ban) visible to mods |
| **User profile** | `/u/{username}/communities` tab listing communities the user mods / is a member of |
| **Sidebar** | Community description, rules, mods list, member count, "join" button |

### Out of scope (post-MVP)

- Cross-posting to multiple communities
- Scheduled posts
- User-to-user DMs originating from a community
- Custom CSS per community
- Wiki pages per community
- Community discovery (browsing all communities) — only "your subscribed feed" + direct URL
- Crosspost auto-attribution
- Awards / karma spending
- Push notifications for new posts
- Email digests
- Image hosting (we use the existing public storage like articles/tracks do)

### Interaction with existing features

- **Tracks / Articles**: A post can optionally pin a Track or Article (one
  or the other, not both). The pinned item renders as an embedded card at
  the top of the post, like a "this post is about X" affordance.
- **Teams**: Unchanged. Communities are a separate entity.
- **Notifications**: When a mod removes your post or a user comments on
  your post, a `Community*` notification row is created (mirroring the
  existing `Track*` notification pattern).
- **Follow**: The `User->following` relation is unchanged. A new
  `Community->subscribers` BelongsToMany is added that does not interfere.

---

## 2. Data Model

### New tables

| Table | Purpose |
| --- | --- |
| `communities` | The community itself (slug, name, description, owner, settings JSON, member_count) |
| `community_members` | Subscriber rows (`community_id`, `user_id`, `role`, `joined_at`) |
| `community_posts` | Posts inside a community (`community_id`, `user_id`, title, body, kind, link_url, pinned_track_id, pinned_article_id, score, comments_count, is_pinned, is_locked, removed_at, flair, created_at) |
| `community_post_votes` | One row per (user, post): value ∈ {-1, +1} |
| `community_comments` | Threaded comments on posts (`post_id`, `user_id`, parent_id, body, score, removed_at, created_at, depth) |
| `community_comment_votes` | One row per (user, comment): value ∈ {-1, +1} |
| `community_bans` | Per-community user bans (`community_id`, `user_id`, banned_by, reason, expires_at, created_at`) |
| `community_mod_log` | Audit trail (`community_id`, `actor_id`, action, target_type, target_id, reason, created_at`) |

### New enums

| Enum | Cases |
| --- | --- |
| `CommunityRole` | `Owner`, `Admin`, `Moderator`, `Contributor`, `Member` |
| `CommunityPermission` | `UpdateCommunity`, `ManageMods`, `ManageBans`, `ManagePosts`, `RemoveContent`, `PinPost`, `LockComments`, `BanUsers`, `ViewModLog`, `Post` |
| `CommunityPostKind` | `Text`, `Image`, `Link` |
| `CommunityModAction` | `PinPost`, `UnpinPost`, `LockComments`, `UnlockComments`, `RemovePost`, `RestorePost`, `RemoveComment`, `RestoreComment`, `BanUser`, `UnbanUser`, `PromoteModerator`, `DemoteModerator`, `UpdateSettings` |

### Counter caches (on `communities`)

- `subscribers_count` (kept on the community itself, not on the user, to
  keep the community sidebar O(1))

### Counter caches (on `community_posts`)

- `score` (net of upvotes - downvotes)
- `comments_count`
- `last_activity_at` (timestamp of the latest comment, used to sort the
  community feed by "hot" / "active")

### Counter caches (on `community_comments`)

- `score`

### Settings JSON on `communities`

A `settings` JSON column holds the per-community feature toggles:

```json
{
  "allow_text_posts": true,
  "allow_image_posts": true,
  "allow_link_posts": true,
  "allow_voting": true,
  "allow_comments": true,
  "allow_post_flair": false,
  "require_post_flair": false,
  "comment_max_depth": 5,
  "min_account_age_days": 0
}
```

The `settings` JSON is denormalised into typed accessors on the model
(`$community->allowTextPosts()` etc.) so views don't have to remember
the array key names. The settings are seeded from defaults at community
creation; the owner (and admins) can edit them from the community
settings page.

### Boot-time counter maintenance

- Subscribing: `community_members::created` → `communities.subscribers_count++`
- Unsubscribing: `community_members::deleted` → `communities.subscribers_count--`
- Voting on a post: `community_post_votes::created/updated/deleted` →
  recompute `community_posts.score` (net of votes)
- Voting on a comment: same pattern for `community_comments.score`
- Commenting: `community_comments::created` → `community_posts.comments_count++`,
  `community_posts.last_activity_at = now()`
- Comment removal: same in reverse (handled by `removed_at`, not hard delete,
  to preserve thread structure)

---

## 3. URL Space

All community URLs are under `/c/{community:slug}` to keep them distinct
from the existing `/u/{username}` user-scoped URLs and the
`/{current_team}/...` team-scoped URLs.

| URL | Name | Component |
| --- | --- | --- |
| `/c/{community:slug}` | `communities.show` | `Communities\Show` (feed for a community) |
| `/c/{community:slug}/all` | `communities.all` | `Communities\All` (chronological) |
| `/c/{community:slug}/submit` | `communities.submit` | `Communities\Submit` (create a post) |
| `/c/{community:slug}/settings` | `communities.settings` | `Communities\Settings` (owner + admin) |
| `/c/{community:slug}/mods` | `communities.mods` | `Communities\Mods` (public mod list) |
| `/c/{community:slug}/modlog` | `communities.modlog` | `Communities\ModLog` (visible to mods) |
| `/c/{community:slug}/banned` | `communities.banned` | `Communities\Banned` (visible to mods) |
| `/c/{community:slug}/post/{post:id}` | `community_posts.show` | `Communities\Posts\Show` (single post + comments) |
| `/c/{community:slug}/post/{post:id}/edit` | `community_posts.edit` | `Communities\Posts\Edit` |
| `/c/{community:slug}/subscribe` | `communities.subscribe` (POST) | `Communities\Actions\Subscribe` |
| `/c/{community:slug}/unsubscribe` | `communities.unsubscribe` (POST) | `Communities\Actions\Unsubscribe` |

**Route ordering**: all `/c/{community:slug}/...` routes must be registered
**before** the catch-all `/c/{community:slug}` route so the literal segments
(`mods`, `modlog`, `banned`, `post`) win over the dynamic post slug. The
existing route file already follows this pattern for `/u/{user}/track/...`.

**Anonymous access**: the public community view, the post view, and the
mod list are all visible to guests (anonymous browsing is a Reddit
expectation). Submit / settings / subscribe / vote / comment require
auth+verified.

---

## 4. Roles & Permissions

Following the existing `TeamRole` + `TeamPermission` pattern
(`app/Enums/TeamRole.php`):

```
CommunityRole::Owner          (creator, irrevocable, one per community)
  └─ all permissions
CommunityRole::Admin          (granted by Owner; cannot be granted to mods)
  └─ UpdateCommunity, ManageMods, ManageBans, PinPost, LockComments,
     BanUsers, ManagePosts, ViewModLog, Post
CommunityRole::Moderator      (granted by Owner or Admin)
  └─ PinPost, LockComments, RemoveContent, BanUsers, ViewModLog, Post
CommunityRole::Contributor    (special: can post without subscribing)
  └─ Post
CommunityRole::Member         (default for subscribers)
  └─ Post (only if subscribed)
```

Anyone is implicitly a "Member" while subscribed. `Contributor` is a
flag for non-subscribers who can still post (used for AMAs, mod
invitations, etc.).

**Ban semantics**: a banned user cannot post, comment, or vote in the
community. They can still VIEW the community. Bans can be temporary
(`expires_at`) or permanent (`expires_at = null`). The auth middleware
on submit / vote / comment routes checks the ban table.

**Self-removal**: a moderator can step down from their role (Owner can
demote mods, mods can remove themselves). The Owner role is permanent
and cannot be transferred (per the MVP scope — multi-owner would need
a "co-owner" role which is out of scope).

---

## 5. Moderation Tools

### Mod actions (all audited in `community_mod_log`)

| Action | Who can do it | Effect |
| --- | --- | --- |
| Pin post | Mod, Admin, Owner | Sets `is_pinned = true`; pinned posts sort to the top of the feed regardless of score |
| Unpin post | Mod, Admin, Owner | Sets `is_pinned = false` |
| Lock comments | Mod, Admin, Owner | Sets `is_locked = true`; new comments are rejected (existing comments remain) |
| Unlock comments | Mod, Admin, Owner | Sets `is_locked = false` |
| Remove post | Mod, Admin, Owner | Sets `removed_at = timestamp`, `removed_by = user_id`; UI shows "[removed]" placeholder |
| Restore post | Mod, Admin, Owner | Clears `removed_at` / `removed_by` |
| Remove comment | Mod, Admin, Owner | Same as post removal, on a comment |
| Restore comment | Mod, Admin, Owner | Same as post restore, on a comment |
| Ban user | Mod, Admin, Owner | Inserts a row in `community_bans`; UI shows a "you are banned" message to that user |
| Unban user | Mod, Admin, Owner | Soft-deletes the `community_bans` row |
| Promote to Moderator | Owner (only) | Updates the user's role on their `community_members` row |
| Demote Moderator | Owner (only) | Demotes back to Member |
| Update settings | Owner, Admin | Modifies the `settings` JSON column |

### Mod log

Every mod action writes a row to `community_mod_log`:

```
community_id, actor_id, action, target_type, target_id, reason, created_at
```

The mod log page (`/c/{slug}/modlog`) shows the last 100 actions, with
the actor's username, the action, the target (with a link if it still
exists), the reason (free-text, optional), and the timestamp. Only
mods and the owner can view it; regular members and guests get a 403.

### Removal vs deletion

We **soft-delete** (`removed_at`, `removed_by`) rather than hard-delete
removed posts and comments. This preserves the comment thread structure
(so replies to a removed comment still render in their original position
under the "[removed]" placeholder) and keeps the mod log entries
referring to existing rows. Hard-delete is only used for user-requested
deletions within the edit window (15 minutes after creation), to keep
the UI clean for the author.

---

## 6. Voting

### Posts

- One vote per (user, post). Stored in `community_post_votes` as
  `value ∈ {-1, +1}`.
- Net `score` is the sum of all votes; cached on
  `community_posts.score` (counter cache, recomputed in the
  `community_post_votes` model boot hooks).
- Voting is per-community. A user's vote on a post in `/c/music` does
  not affect their vote on the same post in another community (but
  crossposting is out of scope, so this is moot in practice).
- If `settings.allow_voting = false`, the voting UI is hidden and
  the vote endpoints return 403.
- "Hot" sort uses `(score - 1) / (age_hours + 2)^1.5` (Reddit's
  algorithm, simplified). "Top" sorts by `score DESC`. "New" sorts
  by `created_at DESC`. "Controversial" sorts by
  `(up + down) * min(up, down) / max(up, down)` (Reddit's formula;
  uses the raw `upvotes` / `downvotes` denormalised counts we keep
  for this purpose).

### Comments

Same model as posts, on `community_comment_votes`. Comments are sorted
by `score DESC, created_at ASC` (Reddit's "best" sort).

### Score denormalisation

We keep two extra columns on each votable table for the controversial
sort:

- `community_posts.upvotes_count`, `community_posts.downvotes_count`
- `community_comments.upvotes_count`, `community_comments.downvotes_count`

These are updated atomically with the score in the vote model boot
hooks. The "top" / "hot" sorts use `score`; only the "controversial"
sort needs the up/down split.

---

## 7. Feeds & Sort Orders

The community feed (`/c/{community:slug}`) is **subscribers-only** by
default — it shows the posts from the community the user is subscribed
to. Wait, that doesn't make sense for a community page. Let me restate:

| URL | Audience | Content |
| --- | --- | --- |
| `/c/{community:slug}` | Anyone (including guests) | Posts in this community, default sort: hot |
| `/c/{community:slug}/all` | Anyone | Same as above but chronological (no hot sort) |
| `/c/` (a future "your communities" page) | Authed | Posts from communities the user is subscribed to, hot sort |

The third URL is **out of scope for the MVP**. In the MVP, the community
page is the only feed; there is no global "your communities" feed yet.
Users browse by direct URL or by clicking a community link in a
notification / their own profile.

Default sort for a community view: `is_pinned DESC, score DESC, created_at DESC`.

Pinned posts always sort to the top regardless of score. Mods pin
announcements, rules posts, weekly threads, etc.

---

## 8. Posts

### Kinds

A post is one of three kinds, determined by the form fields filled in:

- **Text**: title (optional), body (required, markdown). Rendered with
  the same `App\Support\ArticleMarkdownRenderer` used for Articles.
- **Image**: title (optional), one or more image attachments. The body
  is optional. We use the existing `App\Support\ImageProcessor` for
  upload validation and resizing (same pipeline as articles / tracks).
- **Link**: title (optional), a URL (required, validated as
  http/https). The post body is the link preview rendered by the
  Open Graph scraping utility (out of scope — MVP just renders the
  link as a card with the URL and a "visit" button).

A post can additionally **pin a Track or Article** by ID — these
are mutually exclusive (you can pin a Track OR an Article, not both).
The pinned item renders as a card at the top of the post.

### Post form

The submit page has a single form with:
- Kind picker (radio: Text / Image / Link) — only kinds enabled in
  `settings` are shown
- Title (optional, max 300 chars)
- Body (markdown editor for text kind; image dropzone for image kind;
  URL field for link kind)
- "Pin a track" autocomplete (optional, searches the user's own tracks
  via the existing `App\Livewire\Search\Index` infrastructure)
- "Pin an article" autocomplete (optional, same as above)
- Flair (text, max 64 chars, only if `settings.allow_post_flair = true`)

### Edit window

The author can edit their post for **15 minutes** after creation. After
that, the post is locked from author edits (mods can still pin / lock /
remove). The edit window is enforced in the Livewire `Update` action,
not in the DB, so we don't have a "is_editable" column. The
`created_at` is the source of truth.

---

## 9. Comments

### Threading

Comments support one level of `parent_id` (a comment can reply to a
post or to another comment). `depth` is computed from the parent
chain at save time and cached on the row (so we don't need recursive
queries to render the thread). `max depth = 5` is enforced on save
and configurable per-community.

### Voting

Same model as posts. Sort: `score DESC, created_at ASC`.

### Locked threads

If `is_locked = true` on the post, the comment form is hidden and the
POST endpoint returns 403. Existing comments remain.

### Removal

Removed comments show as "[removed]" in the thread, with the comment
body hidden. Children of a removed comment are still rendered (Reddit
behaviour — preserves thread structure).

### Banned users

Banned users cannot post, comment, or vote. They see a banner:
"You're banned from this community." They can still view the
community.

---

## 10. Notifications

Five new notification classes (mirroring the existing
`App\Notifications\TrackCommented` etc. pattern):

| Class | Trigger | Recipient |
| --- | --- | --- |
| `CommunityPostCommented` | A user comments on your post | The post author |
| `CommunityPostVoted` | A user upvotes your post (only for upvotes — Reddit convention) | The post author |
| `CommunityCommentReplied` | A user replies to your comment | The parent comment author |
| `CommunityCommentVoted` | A user upvotes your comment | The comment author |
| `CommunityPostRemoved` | A mod removes your post | The post author |
| `CommunityBanned` | A mod bans you from the community | The banned user |

All of these write a row to the existing `notifications` table (Laravel's
default) using the existing notification rendering pipeline. The
`/notifications` Livewire page is updated to render the new types.

Vote notifications are **rate-limited**: only one notification per
(voter, post) per 24h, to prevent notification spam from rapid voting.

---

## 11. UI / Frontend

### Layout reuse

- The community feed uses the existing `layouts.landing` (public, no
  sidebar).
- The community submit / settings / mod pages use `layouts.app` (authed,
  team-scoped sidebar, but no team context — the `current_team_id` is
  just used for the sidebar's team switcher).
- The community mods / modlog / banned pages use the same layout as
  the feed.

### New Livewire components

| Component | Path | Purpose |
| --- | --- | --- |
| `Communities\Show` | `app/Livewire/Communities/Show.php` | Community feed (sort: hot) |
| `Communities\All` | `app/Livewire/Communities/All.php` | Chronological feed |
| `Communities\Submit` | `app/Livewire/Communities/Submit.php` | Create a post |
| `Communities\Settings` | `app/Livewire/Communities/Settings.php` | Edit settings (owner + admin) |
| `Communities\Mods` | `app/Livewire/Communities/Mods.php` | Public mod list |
| `Communities\ModLog` | `app/Livewire/Communities/ModLog.php` | Mod audit log (mods only) |
| `Communities\Banned` | `app/Livewire/Communities/Banned.php` | Banned user list (mods only) |
| `Communities\Posts\Show` | `app/Livewire/Communities/Posts/Show.php` | Single post + comments |
| `Communities\Posts\Edit` | `app/Livewire/Communities/Posts/Edit.php` | Edit a post (within 15 min) |
| `Communities\Actions\Subscribe` | `app/Livewire/Communities/Actions/Subscribe.php` | Subscribe / unsubscribe |
| `Communities\Actions\Vote` | `app/Livewire/Communities/Actions/Vote.php` | Vote on a post or comment |
| `Communities\Actions\PostComment` | `app/Livewire/Communities/Actions/PostComment.php` | Submit a comment |
| `Communities\Actions\ModAction` | `app/Livewire/Communities/Actions/ModAction.php` | Pin / lock / remove / ban / promote |
| `Communities\Discover` | `app/Livewire/Communities/Discover.php` | `/communities` — list of all public communities (out of scope? — see below) |

Wait, the discover page is in scope actually. Users need a way to find
communities. So:

| `Communities\Discover` | `app/Livewire/Communities/Discover.php` | `/communities` — list of all public communities, sorted by subscriber count |

This goes at `/communities` (NOT `/c/` to avoid collision with the
community slug routes).

### New Blade partials

- `resources/views/components/community-card.blade.php` — used in
  the discover page and the user's communities tab
- `resources/views/components/community-header.blade.php` — the
  header block on every community page (banner, name, description,
  join button, mod badge for moderators)
- `resources/views/components/community-post.blade.php` — a single
  post card (used in feeds and the post page)
- `resources/views/components/community-comment.blade.php` — a single
  comment (recursive, used in the comment thread)

### Sidebar (community page)

The community page has a right-hand sidebar (using the same grid as
the track page) with:

- Community description
- "Created [date]" 
- Subscriber count
- List of mods (links to /u/{username})
- "Join" / "Joined" button (authed) or "Sign in to join" (guest)
- Mod-only: "Mod tools" dropdown (Pin, Lock, Edit settings, View mod log)

### Vote buttons

Upvote / downvote arrows next to each post and comment. Same pattern as
the existing track-page like button. Filled state when the user has
voted that way; hover state shows the opposite arrow.

---

## 12. Tests

### Unit / Feature

| Test file | Pins |
| --- | --- |
| `CommunityModelTest` | Slug generation, settings JSON accessors, role helpers, counter maintenance on subscribe / unsubscribe |
| `CommunityPostModelTest` | Kind enum, pin to track / article, score / comments_count counter maintenance on votes / comments |
| `CommunityCommentModelTest` | Threaded depth computation, soft-delete via `removed_at`, counter maintenance on votes |
| `CommunitySubscribeTest` | Subscribe increments count, unsubscribe decrements, duplicate subscribe is idempotent |
| `CommunityVoteTest` | Vote increments / decrements score; toggling vote direction; removing vote |
| `CommunityFeedTest` | Hot / new / top / controversial sorts; pinned post ordering |
| `CommunitySettingsTest` | Toggling each feature on / off; non-mod gets 403; non-owner gets 403 on mod-management |
| `CommunitySubmitTest` | Create a text / image / link post; pin a track; pin an article; edit within 15 min; edit after 15 min blocked |
| `CommunityCommentsTest` | Reply to a post; reply to a comment; max depth enforced; locked thread rejects new comments; banned user blocked |
| `CommunityModToolsTest` | Pin / unpin / lock / unlock / remove / restore; mod log row created on each action; non-mod gets 403 |
| `CommunityBansTest` | Banning blocks post / comment / vote; unbanning restores; temporary ban auto-expires; mod log row |
| `CommunityModListTest` | Public mods list visible to guests; promote / demote mod (owner only); mod can step down |
| `CommunityRoutingTest` | `/c/{slug}` resolves the right Livewire component; nested routes (`/post/{id}`, `/mods`, etc.) take precedence |
| `CommunityNotificationsTest` | All six notification types fire; vote notifications rate-limited to 1/24h per voter |

### Source-file regression tests (the existing pattern in `JsModulesTest`)

- `tests/Unit/CommunityDeleteAuditTest` — pins the file-loss
  prevention pattern: only the new `App\Livewire\Communities\Actions\*`
  files (specifically `DeleteCommunity`, `DeletePost`, `DeleteComment`)
  may delete files. Any new bulk-delete path fails CI.
- `tests/Unit/CommunityModLogTest` — pins that EVERY mod action
  writes a row to `community_mod_log`. A test greps every
  `ModAction` Livewire method to ensure it has a
  `CommunityModLog::create(...)` call.

---

## 13. Phased Build Plan

The work is broken into 6 phases, each with its own commit(s) and
gates (`composer test` must pass at the end of each phase).

### Phase 1 — Data model & migrations

- [ ] Create `communities` migration (slug, name, description, owner_id,
      is_private, settings JSON, subscribers_count, created_at, deleted_at)
- [ ] Create `community_members` migration (community_id, user_id, role,
      joined_at) with unique (community_id, user_id) index
- [ ] Create `community_posts` migration (community_id, user_id, title,
      body, kind, link_url, pinned_track_id, pinned_article_id, score,
      upvotes_count, downvotes_count, comments_count, last_activity_at,
      is_pinned, is_locked, flair, removed_at, removed_by, created_at)
- [ ] Create `community_post_votes` migration (post_id, user_id, value)
      with unique (post_id, user_id) index
- [ ] Create `community_comments` migration (post_id, user_id, parent_id,
      body, depth, score, upvotes_count, downvotes_count, removed_at,
      removed_by, created_at)
- [ ] Create `community_comment_votes` migration
- [ ] Create `community_bans` migration
- [ ] Create `community_mod_log` migration
- [ ] Create enums: `CommunityRole`, `CommunityPermission`,
      `CommunityPostKind`, `CommunityModAction`
- [ ] Create `App\Concerns\GeneratesUniqueCommunitySlugs`
- [ ] Create `Community` model with settings accessors, role helpers,
      counter maintenance
- [ ] Create `CommunityMember` model (pivot for members + role)
- [ ] Create `CommunityPost` model with score / kind / pin helpers,
      counter maintenance
- [ ] Create `CommunityComment` model with depth computation,
      soft-delete via removed_at
- [ ] Create `CommunityPostVote` / `CommunityCommentVote` models
- [ ] Create `CommunityBan` model
- [ ] Create `CommunityModLog` model
- [ ] Add relations to `User`: `communitiesOwned`, `communityMemberships`,
      `communityPosts`, `communityComments`, `communityBansReceived`
- [ ] Create factories for all the above
- [ ] Unit tests: model creation, slug uniqueness, settings accessors,
      counter cache invariants

### Phase 2 — Roles, permissions, subscribe / unsubscribe

- [ ] `CommunityRole` enum with `level()`, `permissions()`, `hasPermission()`
- [ ] `CommunityPermission` enum
- [ ] `Community::userRole(User $user): ?CommunityRole` helper
- [ ] `Community::userCan(User $user, CommunityPermission $perm): bool` helper
- [ ] `App\Policies\CommunityPolicy` (create / update / delete / manage-mods)
- [ ] `App\Policies\CommunityPostPolicy` (create / update / delete / pin)
- [ ] `App\Policies\CommunityCommentPolicy` (create / update / delete)
- [ ] `App\Livewire\Communities\Actions\Subscribe` (authed; toggles
      subscription; updates subscribers_count)
- [ ] `App\Livewire\Communities\Actions\Unsubscribe` (or merge with
      Subscribe as a toggle)
- [ ] Register routes
- [ ] Test: subscribe / unsubscribe increments / decrements count;
      duplicate subscribe is idempotent; non-member can view; guest
      can view

### Phase 3 — Communities CRUD + discover

- [ ] `App\Livewire\Communities\Discover` (`/communities`) — list of
      all public communities, sorted by subscribers_count
- [ ] `App\Livewire\Communities\Show` (`/c/{slug}`) — community feed
      page (read-only at this phase, posts come in Phase 5)
- [ ] `App\Livewire\Communities\All` (`/c/{slug}/all`) — chronological
- [ ] `App\Livewire\Communities\Mods` (`/c/{slug}/mods`) — public mod list
- [ ] `App\Livewire\Communities\Submit` (Phase 3 stub: form to create
      a community, NOT a post yet) — actually wait, "submit" is for
      POSTS, not communities. Let me re-think.
- [ ] Renaming: `/c/create` or `/communities/create` for the community
      creation form
- [ ] `App\Livewire\Communities\Create` — community creation form
- [ ] `App\Livewire\Communities\Settings` (`/c/{slug}/settings`) —
      edit name, description, settings JSON (owner + admin)
- [ ] `resources/views/components/community-card.blade.php` (used in
      Discover and profile tabs)
- [ ] `resources/views/components/community-header.blade.php` (used in
      every community page)
- [ ] `resources/views/pages/communities/discover.blade.php` Blade view
- [ ] `resources/views/pages/communities/show.blade.php` (layout shell;
      Livewire fills the feed)
- [ ] Tests: create / edit / delete a community; settings persisted;
      non-owner can't edit; slug collision handled

### Phase 4 — Posts (text, image, link)

- [ ] `App\Livewire\Communities\Submit` (`/c/{slug}/submit`) — post
      creation form (kind picker, title, body / image / link,
      pin to track / article, flair)
- [ ] `App\Livewire\Communities\Posts\Show` (`/c/{slug}/post/{id}`)
      — single post + comments placeholder
- [ ] `App\Livewire\Communities\Posts\Edit` (`/c/{slug}/post/{id}/edit`)
      — edit within 15 min window
- [ ] `App\Livewire\Communities\Actions\DeletePost` (Volt-style action;
      owner or mod; within 15 min for author; anytime for mod)
- [ ] `resources/views/components/community-post.blade.php` — single
      post card
- [ ] `resources/views/pages/communities/posts/show.blade.php`
- [ ] Tests: create text / image / link post; pin a track; pin an
      article; edit within 15 min; edit after 15 min blocked; delete
      as author / mod / other

### Phase 5 — Voting + comments

- [ ] `App\Livewire\Communities\Actions\Vote` (upvote / downvote on
      a post OR comment, with a `targetType` and `targetId` props)
- [ ] `App\Livewire\Communities\Actions\PostComment` (authed; max
      depth; rejects on locked / banned)
- [ ] `App\Livewire\Communities\Actions\DeleteComment` (owner or mod)
- [ ] Hot / new / top / controversial sorts on the community feed
- [ ] Pinned post ordering (always top, regardless of score)
- [ ] `resources/views/components/community-comment.blade.php` (recursive)
- [ ] Comment thread UI on the post page
- [ ] Vote arrow component (used by posts and comments)
- [ ] Tests: vote up / down / toggle / remove; score counter
      maintenance; comments thread correctly; max depth enforced;
      locked thread rejects; banned user blocked

### Phase 6 — Moderation + mod log + notifications

- [ ] `App\Livewire\Communities\ModLog` (`/c/{slug}/modlog`)
- [ ] `App\Livewire\Communities\Banned` (`/c/{slug}/banned`)
- [ ] `App\Livewire\Communities\Actions\ModAction` (multi-action
      Livewire method: pin, unpin, lock, unlock, remove, restore,
      ban, unban, promote, demote)
- [ ] `App\Livewire\Communities\Actions\PromoteModerator` /
      `DemoteModerator` (split out for clarity)
- [ ] `App\Notifications\CommunityPostCommented` /
      `CommunityPostVoted` / `CommunityCommentReplied` /
      `CommunityCommentVoted` / `CommunityPostRemoved` /
      `CommunityBanned`
- [ ] Update `App\Livewire\Notifications\Index` to render the new
      notification types
- [ ] Vote notification rate limiter (1 per voter per post per 24h)
- [ ] Banned-user banner on community pages
- [ ] "Mod tools" dropdown in the community sidebar
- [ ] Tests: every mod action writes a mod-log row; non-mod gets 403;
      promote / demote requires owner; ban blocks post / comment / vote;
      temporary ban auto-expires

### Phase 7 — Polish (optional, only if time)

- [ ] User profile tab `/u/{username}/communities` (communities the
      user owns / mods / is a member of)
- [ ] Community sidebar "description" rendering with basic markdown
- [ ] Vote notification preferences (user can opt out of each type)
- [ ] Empty states (no posts, no mods, no banned users, no mod log)
- [ ] Loading skeletons on the feed
- [ ] Infinite scroll on the feed (currently paginated)

---

## 14. Out of scope (locked out, do not build)

- Crossposting
- Scheduled posts
- Custom CSS per community
- Wiki pages
- Awards / karma
- Push notifications
- Email digests
- DMs from community
- Mod transfer (one Owner only; ownership is irrevocable)
- Multiple Owners / co-owners
- Community discovery via tags / categories
- Community analytics / charts
- "Trending" community list (only "by subscribers" sort)
- NSFW flag (deferred to a future "content flags" feature)
- Spoiler tags (deferred)

---

## 15. Risk / Open Questions

1. **Slug collision with usernames**: `/u/hamza` (user) and `/c/hamza`
   (community with slug "hamza") do not collide because the route prefix
   is different. The route loader matches on prefix. But the
   `Community::slug` column should still have a unique index, and so
   should `User::username` — already the case.

2. **Migration order**: the `community_posts` table has FKs to
   `communities`, `users`, `tracks`, and `articles`. Migrations must
   be ordered so the FK targets exist first. The `tracks` and
   `articles` tables already exist (their migrations are in the
   migration list), so the order is: `communities` → `community_members`
   → `community_posts` → `community_post_votes` → `community_comments`
   → `community_comment_votes` → `community_bans` → `community_mod_log`.

3. **Counter cache on `community_posts.score`**: must be recomputed
   on every vote create / update / delete. We use a single source of
   truth: the `CommunityPostVote` model boot hook does a `SUM(value)`
   and writes the new score to `community_posts.score` in the same
   transaction. This is the same pattern the existing
   `InteractsWithTrackLikesAndReposts` trait uses.

4. **Comment depth on the DB vs in code**: the depth is computed
   from the parent chain at save time and cached on the row. This
   means renumbering on a reparent (which Reddit doesn't do either)
   is not supported. If we ever want reparenting, we'd recompute the
   depth chain in a `saving` hook.

5. **Mod log growth**: a busy community could accumulate thousands of
   mod-log rows. We keep the table untruncated for the MVP; if it
   becomes a perf issue, we can add a `cleanup:modlog` artisan command
   that archives rows older than 6 months. The mod-log page already
   paginates to 100 per page, so reads are fine.

6. **Notifications on every vote**: we rate-limit to 1 per (voter,
   post) per 24h to prevent spam. Without this, a popular post with
   1000 upvotes would generate 1000 notifications. With the limit,
   the post author gets at most 1 vote-notification per 24h per
   unique voter. This is the Reddit convention.

7. **Image hosting**: we reuse the existing `App\Support\ImageProcessor`
   which writes to `public` storage. The community-post image is a
   single image (not a gallery — image-only posts have a single image
   attached, not a markdown body with multiple). Multiple images per
   post are out of scope.
