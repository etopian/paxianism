<?php

use App\Http\Controllers\AudioStreamController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Livewire\Articles\Editor as ArticleEditor;
use App\Livewire\Communities\Banned as CommunityBanned;
use App\Livewire\Communities\Create as CommunityCreate;
use App\Livewire\Communities\Discover as CommunityDiscover;
use App\Livewire\Communities\ModLog as CommunityModLog;
use App\Livewire\Communities\Mods as CommunityMods;
use App\Livewire\Communities\Posts\Show as CommunityPostShow;
use App\Livewire\Communities\Settings as CommunitySettings;
use App\Livewire\Communities\Show as CommunityShow;
use App\Livewire\Communities\Submit as CommunitySubmit;
use App\Livewire\Articles\Index as ArticleIndex;
use App\Livewire\Articles\Show as ArticleShow;
use App\Livewire\Library\Likes as LibraryLikes;
use App\Livewire\Library\Tracks as LibraryTracks;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Livewire\Playlists\Edit as PlaylistEdit;
use App\Livewire\Playlists\Index as PlaylistIndex;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Livewire\Profiles\Show as ProfileShow;
use App\Livewire\Search\Index as SearchIndex;
use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tags\Show as TagShow;
use App\Livewire\Tracks\Show as TrackShow;
use App\Livewire\Tracks\Upload;
use Illuminate\Support\Facades\Route;

// Public discovery. Both `/` and `/stream` render the same component;
// `home` keeps the original route name so existing redirects / nav
// links keep working, `stream.index` is the canonical paginated URL.
Route::get('/', StreamIndex::class)->name('home');
Route::get('/stream', StreamIndex::class)->name('stream.index');

// Public track page at `/u/{user:username}/track/{track:slug}`.
// Mounted under the owning user's profile URL (SoundCloud-style
// `username/track-name` shape) so the URL itself encodes the
// owner. The route is OUTSIDE the auth+verified middleware group
// because anonymous users must be able to view public tracks
// (browsers, link previews, embedders). The component enforces
// its own visibility rules: `Tracks\Show::mount()` 404s for
// private tracks viewed by non-owners, and the public audio
// stream endpoint has the same 404-to-non-owners rule.
//
// Declared BEFORE the profile route so the literal `track`
// segment wins over the profile's `{tab?}` segment -- even
// though the profile's `where('tab', ...)` constraint would
// not match the literal `track` string either way, putting
// the more specific route first is the conventional Laravel
// pattern and makes the precedence obvious to readers.
Route::get('/u/{user:username}/track/{track:slug}', TrackShow::class)
    ->name('tracks.show');

// Public articles list at
// `/u/{user:username}/articles`. The
// list merges the user's authored
// articles and articles they've
// reposted, sorted by latest
// activity. Declared BEFORE the
// profile route so the literal
// `articles` segment wins (mirrors
// the `track` segment above).
Route::get('/u/{user:username}/articles', ArticleIndex::class)
    ->name('articles.index');

// Public article read view at
// `/u/{user:username}/articles/
// {article:slug}`. The article
// route-key is `slug` (see
// `Article::getRouteKeyName()`).
// URL smuggling (alice navigating
// to /u/alice/articles/bob-slug)
// 404s via the owner check in
// `Articles\Show::mount()`.
Route::get('/u/{user:username}/articles/{article:slug}', ArticleShow::class)
    ->name('articles.show');

// Public user profile at `/u/{username}`. The User model is route-keyed
// by `username` (already configured in Phase 1). The optional `tab`
// segment drives the SoundCloud-style tab bar
// (All / Popular tracks / Tracks / Albums / Playlists / Reposts);
// omitting it lands on the "All" feed. The `where` regex pins the
// tab to a known set so a misspelled segment (e.g. /u/alice/foo) 404s
// instead of being treated as a username. Each tab is rendered by
// the same component -- `Profiles\Show` reads the segment via
// `mount(User $user, ?string $tab = null)` and swaps the data layer.
Route::get('/u/{user:username}/{tab?}', ProfileShow::class)
    ->where('tab', 'popular-tracks|tracks|albums|sets|reposts')
    ->name('profile.show');

// Search + tag facet. Public; anonymous users see the same results
// as authed users (only public tracks / users).
Route::get('/search', SearchIndex::class)->name('search.index');
Route::get('/tags/{tag}', TagShow::class)->name('tags.show');

// Music (SoundCloud MVP). User-scoped top-level routes — they do not
// conflict with the team-scoped group below, which uses slug-based
// {current_team} URLs.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/upload', Upload::class)->name('tracks.upload');

    // Article editor. The component's
    // `mount()` checks ownership for
    // edits -- the route only enforces
    // that the user is authed.
    // `?article={slug}` on `/articles/new`
    // is the "edit existing" path.
    Route::get('/articles/new', ArticleEditor::class)->name('articles.create');
    Route::get('/articles/{article:slug}/edit', ArticleEditor::class)->name('articles.edit');

    // Auth-gated library pages.
    Route::get('/library/tracks', LibraryTracks::class)->name('library.tracks');
    Route::get('/library/likes', LibraryLikes::class)->name('library.likes');
    Route::get('/library/playlists', PlaylistIndex::class)->name('library.playlists');
    Route::get('/notifications', NotificationsIndex::class)->name('notifications.index');

    // Playlist management (owner-only enforced in the component).
    // Declared BEFORE the public Playlists\Show route so the literal
    // "new" / "edit" segments aren't swallowed by the
    // {playlist:slug} parameter — otherwise Laravel matches
    // `/playlists/new` against the show route, looks for a playlist
    // with slug "new", fails route-model binding, and 404s.
    Route::get('/playlists/new', PlaylistEdit::class)->name('playlists.create');
    Route::get('/playlists/{playlist:slug}/edit', PlaylistEdit::class)->name('playlists.edit');

    // Community creation form. Submit / settings / post
    // management are registered below the public community
    // route group in subsequent phases.
    Route::get('/communities/create', CommunityCreate::class)->name('communities.create');
    // Post submission form. Auth-only. The form's
    // `save()` checks the community's `allow_*_posts`
    // settings before creating the post.
    Route::get('/c/{community:slug}/submit', CommunitySubmit::class)->name('communities.submit');
    // Community settings. Admin / owner only -- the
    // component 403s for non-admins. Stub for Phase 6.
    Route::get('/c/{community:slug}/settings', CommunitySettings::class)->name('communities.settings');
});

// Public playlist page. Private playlists 404 for non-owners via
// Playlists\Show::mount(). MUST come after the create / edit routes
// above so the literal "new" / "edit" segments are matched first.
Route::get('/playlists/{playlist:slug}', PlaylistShow::class)->name('playlists.show');

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');
    });

// Audio streaming is intentionally outside the auth+verified middleware
// group: the controller enforces its own visibility rules (public tracks
// stream to anyone, private tracks 404 to non-owners). Keeping it
// middleware-free lets `Range:` clients (browsers, WaveSurfer.js) hit it
// without an auth cookie for public tracks.
Route::get('/audio/{track:slug}', [AudioStreamController::class, 'show'])
    ->name('audio.stream');

// Communities. Public discovery at `/communities` is the
// "browse all public communities" page. The community feed
// at `/c/{community:slug}` is also public (anonymous users
// can read posts). The create / submit / settings pages are
// inside the auth+verified group below. The "create
// community" form is at `/communities/create`.
Route::get('/communities', CommunityDiscover::class)->name('communities.discover');
Route::get('/c/{community:slug}', CommunityShow::class)->name('communities.show');
// Public mod list. Visible to anyone (guests and authed
// users alike). Declared BEFORE the post route so the
// literal "mods" segment wins over the dynamic post id.
Route::get('/c/{community:slug}/mods', CommunityMods::class)->name('communities.mods');
// Single post page. Uses the post's `id` (not `slug`)
// as the URL parameter.
Route::get('/c/{community:slug}/post/{post}', CommunityPostShow::class)
    ->name('community_posts.show');
// Mod log. Mods only -- the component 403s
// for non-mods. Stubs for Phase 6 are in
// place so the build-out can wire the rest.
Route::get('/c/{community:slug}/modlog', CommunityModLog::class)->name('communities.modlog');
Route::get('/c/{community:slug}/banned', CommunityBanned::class)->name('communities.banned');

require __DIR__.'/settings.php';
