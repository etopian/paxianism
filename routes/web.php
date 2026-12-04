<?php

use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\AudioStreamController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\AllowEmbedding;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureUserCanAccessAdmin;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\ProcessingTracks as AdminProcessingTracks;
use App\Livewire\Admin\Roles as AdminRoles;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Articles\Editor as ArticleEditor;
use App\Livewire\Articles\Show as ArticleShow;
use App\Livewire\Communities\Banned as CommunityBanned;
use App\Livewire\Communities\Create as CommunityCreate;
use App\Livewire\Communities\Discover as CommunityDiscover;
use App\Livewire\Communities\ModLog as CommunityModLog;
use App\Livewire\Communities\Mods as CommunityMods;
use App\Livewire\Communities\Posts\Show as CommunityPostShow;
use App\Livewire\Communities\Settings as CommunitySettings;
use App\Livewire\Communities\Show as CommunityShow;
use App\Livewire\Communities\Submit as CommunitySubmit;
use App\Livewire\Library\Likes as LibraryLikes;
use App\Livewire\Library\Processing as LibraryProcessing;
use App\Livewire\Library\Tracks as LibraryTracks;
use App\Livewire\Messages\Create as MessagesCreate;
use App\Livewire\Messages\Index as MessagesIndex;
use App\Livewire\Messages\Show as MessagesShow;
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
use App\Models\Playlist;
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

// The embeddable player. A standalone page (no layout, no Vite
// assets, no Livewire) that is meant to be dropped into an iframe
// on somebody else's website -- the "Embed" tab of the share
// modal hands out the snippet.
//
// The URL carries the owner's username as a prefix of the track
// slug (`/embed/demo/midnight-drive`), so an embed link identifies
// its track unambiguously even if the slug is reused by another
// user later on. The controller 404s when the slug does not belong
// to the given user.
//
// It is OUTSIDE the auth+verified middleware group (it has to
// work for anonymous visitors of the embedding site) and it
// carries the `AllowEmbedding` middleware, which removes
// `X-Frame-Options` and sets a permissive
// `Content-Security-Policy: frame-ancestors ...` so a browser
// actually renders the frame.
//
// A webserver that adds its own `X-Frame-Options` AFTER PHP ran
// still blocks the frame -- see EMBEDDING.md in the project root
// for the nginx / Apache / Caddy configuration.
Route::get('/embed/{user:username}/{track:slug}', [EmbedController::class, 'show'])
    ->middleware(AllowEmbedding::class)
    ->name('tracks.embed');

// The articles list lives INSIDE the profile, as the
// "Articles" tab (`/u/{user:username}/articles`). There is
// no separate route for it any more: the profile route's
// `{tab?}` segment takes `articles` and the tab renders
// the `Articles\Index` component. The URL is unchanged, so
// the old links keep working.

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
    ->where('tab', 'popular-tracks|tracks|albums|sets|articles|events|reposts')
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

    // The uploads that are still being processed. A track whose
    // waveform is not ready is hidden from every feed (the
    // `processed` global scope on the Track model), so this is
    // where the owner finds theirs.
    Route::get('/library/processing', LibraryProcessing::class)->name('library.processing');
    Route::get('/notifications', NotificationsIndex::class)->name('notifications.index');

    // Messaging (cmgmyr/messenger). The inbox, the composer and
    // a single conversation. `/messages/new` MUST be declared
    // before `/messages/{thread}` so the literal "new" segment is
    // matched first -- otherwise route-model binding would try to
    // resolve a thread with the id "new" and 404.
    Route::get('/messages', MessagesIndex::class)->name('messages.index');
    Route::get('/messages/new', MessagesCreate::class)->name('messages.create');
    Route::get('/messages/{thread}', MessagesShow::class)->name('messages.show');

    // Playlist management (owner-only enforced in the component).
    // The create page has no playlist in its URL yet, so it keeps
    // the flat `/playlists/new` shape. The EDIT page does name a
    // playlist, so it lives under the owner's namespace like every
    // other playlist URL: `/u/{username}/playlist/{slug}/edit`.
    Route::get('/playlists/new', PlaylistEdit::class)->name('playlists.create');
    Route::get('/u/{user:username}/playlist/{playlist:slug}/edit', PlaylistEdit::class)
        ->name('playlists.edit');

    // Albums. An album is a playlist row with the `is_album`
    // flag (a release rather than a curation), so it uses the
    // same pages -- only the wording and the release date
    // differ. The create page keeps the flat shape (it names no
    // album yet), the show and edit pages live under the
    // owner's namespace like every other playlist URL.
    Route::get('/albums/new', PlaylistEdit::class)
        ->defaults('album', true)
        ->name('albums.create');
    Route::get('/u/{user:username}/album/{playlist:slug}/edit', PlaylistEdit::class)
        ->defaults('album', true)
        ->name('albums.edit');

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

// The admin panel. `/admin` is the custom, styled panel (overview,
// users, roles); `/admin/laratrust` is the panel that ships with the
// package (Laratrust registers its own routes there).
//
// The gate is the `view-admin` PERMISSION and not a role, so a
// custom role with the same capabilities gets access too -- see
// `App\Http\Middleware\EnsureUserCanAccessAdmin`.
Route::middleware(['auth', 'verified', EnsureUserCanAccessAdmin::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', AdminDashboard::class)->name('dashboard');
        Route::get('/users', AdminUsers::class)->name('users');
        Route::get('/roles', AdminRoles::class)->name('roles');

        // The uploads that are stuck waiting for their waveform --
        // the diagnostic view for the admin panel.
        Route::get('/processing', AdminProcessingTracks::class)->name('processing');
    });

// Public playlist page at `/u/{user:username}/playlist/{playlist:slug}`
// -- the owner's username prefixes the playlist slug, exactly like
// the track page (`/u/{username}/track/{slug}`) and the article
// page. The component rejects a playlist that does not belong to
// the user in the URL, so a hand-crafted URL cannot smuggle
// somebody else's playlist.
//
// Private playlists 404 for non-owners via Playlists\Show::mount().
Route::get('/u/{user:username}/playlist/{playlist:slug}', PlaylistShow::class)
    ->name('playlists.show');

// The album page at `/u/{user:username}/album/{playlist:slug}`.
// The same component renders it -- the album flavour comes from
// the playlist's `is_album` flag, so the two pages can never
// drift apart.
Route::get('/u/{user:username}/album/{playlist:slug}', PlaylistShow::class)
    ->defaults('album', true)
    ->name('albums.show');

// The old flat URLs (`/playlists/{slug}`) redirect to the new
// namespace so links that are already out there keep working.
Route::get('/playlists/{playlist:slug}', function (Playlist $playlist) {
    return redirect()->route(
        // An album redirects to its own URL -- the playlist URL
        // 404s for an album.
        $playlist->isAlbum() ? 'albums.show' : 'playlists.show',
        ['user' => $playlist->user->username, 'playlist' => $playlist->slug],
        301,
    );
})->name('playlists.redirect');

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

// The waveform peaks JSON. The peaks are derived from the audio and
// live on the same PRIVATE disk, so they are streamed through the
// controller (with the same visibility rule) instead of being
// served as a static file from the public disk.
Route::get('/audio/{track:slug}/peaks', [AudioStreamController::class, 'peaks'])
    ->name('audio.peaks');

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

// Impersonation ("sign in as"). The `lab404/laravel-impersonate`
// package does the session juggling; the controller is the
// authorization layer in front of it -- ONLY a super admin may
// impersonate, and an account that is already impersonating
// somebody may not impersonate again.
//
// The routes are POST routes: impersonation changes the session,
// so it must not be a GET (a link an attacker could make an
// administrator click).
Route::middleware(['auth', 'verified', EnsureUserCanAccessAdmin::class])
    ->group(function (): void {
        Route::post('/admin/users/{user}/impersonate', [ImpersonateController::class, 'take'])
            ->name('admin.users.impersonate');
    });

// "Stop impersonating". It lives OUTSIDE the admin group: the
// account being impersonated does not necessarily hold the
// `view-admin` permission, and it still has to be able to go back.
Route::middleware(['auth'])
    ->group(function (): void {
        Route::post('/impersonate/leave', [ImpersonateController::class, 'leave'])
            ->name('impersonate.leave');
    });

// The XML sitemap. `/sitemap.xml` is the INDEX (the list of the
// parts) and `/sitemap-{part}.xml` is one part. The site is split
// per content type -- and each type is split further into chunks
// when it outgrows one file -- so the sitemap never hits the
// search engines' limit of 50,000 URLs per file.
//
// Public, like every discovery route: it is read by crawlers, not
// by signed-in visitors. The `where` constraint keeps the part
// name to the characters the parts are made of (the ".xml" is a
// literal), so a request for an unknown part 404s instead of
// reaching the controller.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemap-{part}.xml', [SitemapController::class, 'part'])
    ->where('part', '[a-z0-9-]+')
    ->name('sitemap.part');

// robots.txt. It points the crawlers at the sitemap, so the URL
// has to be absolute -- which means it cannot be a static file
// (it would have to hard-code the host). The route is only reached
// when the webserver does not serve a `public/robots.txt` itself.
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

require __DIR__.'/settings.php';
