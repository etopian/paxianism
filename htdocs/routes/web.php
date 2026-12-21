<?php

use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\AudioStreamController;
use App\Http\Controllers\EmbedController;
use App\Http\Controllers\OaiPmhController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\AllowEmbedding;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureUserCanAccessAdmin;
use App\Http\Middleware\FlagSuspectAudioFetch;
use App\Livewire\About;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\Personas as AdminPersonas;
use App\Livewire\Admin\ProcessingTracks as AdminProcessingTracks;
use App\Livewire\Admin\PromotedTracks as AdminPromotedTracks;
use App\Livewire\Admin\Roles as AdminRoles;
use App\Livewire\Admin\TrendingAlbums as AdminTrendingAlbums;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Albums\Index as AlbumsIndex;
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
use App\Livewire\Features;
use App\Livewire\Home\Index as HomeIndex;
use App\Livewire\Install;
use App\Livewire\Legal\Policy as PrivacyPolicy;
use App\Livewire\Legal\Terms;
use App\Livewire\Library\Likes as LibraryLikes;
use App\Livewire\Library\Processing as LibraryProcessing;
use App\Livewire\Library\Tracks as LibraryTracks;
use App\Livewire\Messages\Create as MessagesCreate;
use App\Livewire\Messages\Index as MessagesIndex;
use App\Livewire\Messages\Show as MessagesShow;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Livewire\Personas\Index as PersonasIndex;
use App\Livewire\Personas\Manage as PersonasManage;
use App\Livewire\Playlists\Edit as PlaylistEdit;
use App\Livewire\Playlists\Index as PlaylistIndex;
use App\Livewire\Playlists\Show as PlaylistShow;
use App\Livewire\Pricing;
use App\Livewire\Profiles\Show as ProfileShow;
use App\Livewire\Research\Editorial as ResearchEditorial;
use App\Livewire\Research\Index as ResearchIndex;
use App\Livewire\Research\Show as ResearchShow;
use App\Livewire\Research\Submissions as ResearchSubmissions;
use App\Livewire\Research\SubmissionShow as ResearchSubmissionShow;
use App\Livewire\Research\Submit as ResearchSubmit;
use App\Livewire\Search\Index as SearchIndex;
use App\Livewire\Services\Discover as ServicesDiscover;
use App\Livewire\Services\Editor as ServiceEditor;
use App\Livewire\Stream\Index as StreamIndex;
use App\Livewire\Tags\Show as TagShow;
use App\Livewire\Tracks\Show as TrackShow;
use App\Livewire\Tracks\Stats as TrackStats;
use App\Livewire\Tracks\Upload;
use App\Models\Playlist;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// The broadcaster's auth endpoint (Laravel Reverb). Echo posts here
// when it subscribes to a PRIVATE channel; the authorization answers
// live in routes/channels.php, which asks the policies -- the same
// layer that guards the pages themselves.
Broadcast::routes();

// Public discovery. The FRONT PAGE (`/`) and the STREAM
// (`/stream`) are two pages of their own:
//
//  - `/` is the CURATED face of the platform: the PROMOTED tracks
//    (the ones an administrator put there), with the mission hero
//    for the visitors who have not signed in yet;
//  - `/stream` is the feed of the latest public tracks -- the
//    signed-in user's discovery feed (the header's "Stream" item
//    points at it).
//
// `home` keeps the original route name so existing redirects / nav
// links keep working, `stream.index` is the canonical paginated URL.
Route::get('/', HomeIndex::class)->name('home');
Route::get('/stream', StreamIndex::class)->name('stream.index');

// The EXPLORE ALBUMS page: the whole curated "Hear what's trending"
// list (the front page shows the first twenty of it) and, on its
// second tab, every public album. A PUBLIC page on the landing
// layout, listed in the static part of the sitemap.
Route::get('/albums', AlbumsIndex::class)->name('albums.index');

// The mission statement of the platform ("/about"). It is a PUBLIC
// page on the landing layout -- a visitor who has never signed in
// can read it, and the header links to it for everybody.
Route::get('/about', About::class)->name('about');

// The feature tour ("/features"): what the platform does, shown
// with real screenshots. It is the MARKETING page -- the same copy
// lives in `docs/FEATURES.md` in the repository root. A PUBLIC page
// on the landing layout, like `/about`, with the same two header
// entries (the bar for guests, the "More" popup for signed-in
// users) -- see `App\Navigation\MainMenu`.
Route::get('/features', Features::class)->name('features.show');

// The plans ("/pricing"): the allowances of every tier -- audio
// storage hours and persona limits -- and what every plan includes.
// A PUBLIC page on the landing layout, like `/features`, with the
// same two header entries (the bar for guests, the "More" popup
// for signed-in users) -- see `App\Navigation\MainMenu`.
Route::get('/pricing', Pricing::class)->name('pricing.show');

// The legal pages: the Terms of Service and the Privacy Policy.
// They are PUBLIC and live on the landing layout -- the
// registration form links to them, and a visitor reads them BEFORE
// ticking the agreement checkbox (the checkbox is enforced in
// `App\Actions\Fortify\CreateNewUser`).
Route::get('/terms', Terms::class)->name('terms.show');
Route::get('/privacy', PrivacyPolicy::class)->name('policy.show');

// "Add the app": the public walkthrough for putting Paxianism on
// a phone's home screen as an app icon (the PWA install). It is a
// PUBLIC page on the landing layout, like `/about` -- see
// `App\Navigation\MainMenu` for the two header entries.
Route::get('/install', Install::class)->name('install.show');

// Public track page at `/p/{persona:slug}/track/{track:slug}`.
// Mounted under the owning PERSONA's URL (SoundCloud-style
// `persona/track-name` shape) so the URL itself encodes the
// public identity -- never the account behind it. The route is OUTSIDE the auth+verified middleware group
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
Route::get('/p/{persona:slug}/track/{track:slug}', TrackShow::class)
    ->name('tracks.show');

// The audience of a track: WHO listened to it.
//
// The route only demands an account; the component's `mount()`
// checks that the viewer MANAGES the persona (the artist sees
// their own audience, nobody else does) and that the track
// belongs to the persona in the url.
Route::get('/p/{persona:slug}/track/{track:slug}/stats', TrackStats::class)
    ->middleware(['auth', 'verified'])
    ->name('tracks.stats');

// The embeddable player. A standalone page (no layout, no Vite
// assets, no Livewire) that is meant to be dropped into an iframe
// on somebody else's website -- the "Embed" tab of the share
// modal hands out the snippet.
//
// The URL carries the owner's persona slug as a prefix of the
// track slug (`/embed/demo/midnight-drive`), so an embed link
// identifies its track unambiguously even if the slug is reused
// by another persona later on. The controller 404s when the slug
// does not belong to the given persona. The embed never exposes
// the managing ACCOUNT.
//
// It is OUTSIDE the auth+verified middleware group (it has to
// work for anonymous visitors of the embedding site) and it
// carries the `AllowEmbedding` middleware, which removes
// `X-Frame-Options` and sets a permissive
// `Content-Security-Policy: frame-ancestors ...` so a browser
// actually renders the frame.
//
// A webserver that adds its own `X-Frame-Options` AFTER PHP ran
// still blocks the frame -- see docs/EMBEDDING.md in the repository root
// for the nginx / Apache / Caddy configuration.
Route::get('/embed/{persona:slug}/{track:slug}', [EmbedController::class, 'show'])
    ->middleware(AllowEmbedding::class)
    ->name('tracks.embed');

// The articles list lives INSIDE the persona page, as the
// "Articles" tab (`/p/{persona:slug}/articles`). There is
// no separate route for it: the persona route's `{tab?}`
// segment takes `articles` and the tab renders the
// `Articles\Index` component.

// Public article read view at
// `/p/{persona:slug}/articles/
// {article:slug}`. The article
// route-key is `slug` (see
// `Article::getRouteKeyName()`).
// URL smuggling (navigating to
// /p/demo/articles/other-slug)
// 404s via the owner check in
// `Articles\Show::mount()`.
Route::get('/p/{persona:slug}/articles/{article:slug}', ArticleShow::class)
    ->name('articles.show');

// Public service read view at
// `/p/{persona:slug}/services/{service:slug}`.
// The service route-key is `slug` (see
// `Service::getRouteKeyName()`). The route
// renders the PROFILE component with the
// service bound, so the page carries the
// profile header and the tab bar -- the same
// chrome as the services listing tab -- with
// the Services tab highlighted. URL smuggling
// (navigating to /p/demo/services/other-slug)
// 404s via the persona match in
// `Profiles\Show::mount()`; a private draft
// (and a blocked persona's service) 404 via
// the policy (`ServicePolicy::view`).
// Declared BEFORE the profile route so the
// literal `services` segment wins over the
// profile's `{tab?}` segment.
Route::get('/p/{persona:slug}/services/{service:slug}', ProfileShow::class)
    ->name('services.show');

// Public PERSONA page at `/p/{slug}`. The Persona model is
// route-keyed by `slug`. The optional `tab` segment drives the
// SoundCloud-style tab bar
// (All / Popular tracks / Tracks / Albums / Playlists / Reposts);
// omitting it lands on the "All" feed. The `where` regex pins the
// tab to a known set so a misspelled segment (e.g. /p/demo/foo)
// 404s instead of being treated as a slug. Each tab is rendered by
// the same component -- `Profiles\Show` reads the segment via
// `mount(Persona $persona, ?string $tab = null)` and swaps the
// data layer. The page shows the PERSONA; the accounts that
// manage it are never rendered.
Route::get('/p/{persona:slug}/{tab?}', ProfileShow::class)
    ->where('tab', 'popular-tracks|tracks|albums|sets|articles|services|events|reposts')
    ->name('persona.show');

// -----------------------------------------------------------------
// Persona management (account-only surface)
// -----------------------------------------------------------------
//
// Everything here is behind `auth` + `verified` and none of it is
// linked from any public page: an account's personas are its
// private production setup, like the teams feature is.
Route::middleware(['auth', 'verified'])->prefix('personas')->name('personas.')->group(function (): void {
    // The list of personas the account manages, with a create
    // modal. `App\Livewire\Personas\Index`.
    Route::get('/', PersonasIndex::class)->name('index');

    // The management page of ONE persona: the team (roles,
    // invitations, removal), the ownership transfer + its
    // history, the public profile fields. Owner / admin only --
    // the component enforces the roles.
    Route::get('/{persona:slug}/manage', PersonasManage::class)->name('manage');

    // Switch the ACTIVE persona (the session key behind the
    // banner). A POST route: switching changes the session, so
    // it must not be a GET a crawler or a prefetch could trip.
    Route::post('/{persona:slug}/activate', [PersonaController::class, 'activate'])
        ->name('activate');

    // Back to the ACCOUNT (no persona acting). The banner's
    // "Act as yourself" link.
    Route::post('/deactivate', [PersonaController::class, 'deactivate'])
        ->name('deactivate');
});

// Search + tag facet. Public; anonymous users see the same results
// as authed users (only public tracks / users).
Route::get('/search', SearchIndex::class)->name('search.index');
Route::get('/tags/{tag}', TagShow::class)->name('tags.show');

// The SERVICES DIRECTORY (`/services`) -- the dedicated services
// section, with its own search (services only). PUBLIC: it lists
// the public services of the unblocked personas, like the sitemap
// and the search index do.
Route::get('/services', ServicesDiscover::class)->name('services.index');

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

    // Service editor. The component's
    // `mount()` checks ownership for edits --
    // the route only enforces that the user
    // is authed. The body is written in the
    // Tiptap editor (see
    // `resources/js/service-editor.js`) and
    // sanitized on save.
    Route::get('/services/new', ServiceEditor::class)->name('services.create');
    Route::get('/services/{service:slug}/edit', ServiceEditor::class)->name('services.edit');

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

    // Playlist management (permission enforced in the component).
    // The create page has no playlist in its URL yet, so it keeps
    // the flat `/playlists/new` shape. The EDIT page does name a
    // playlist, so it lives under the owner's namespace like every
    // other playlist URL: `/p/{persona}/playlist/{slug}/edit`.
    Route::get('/playlists/new', PlaylistEdit::class)->name('playlists.create');
    Route::get('/p/{persona:slug}/playlist/{playlist:slug}/edit', PlaylistEdit::class)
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
    Route::get('/p/{persona:slug}/album/{playlist:slug}/edit', PlaylistEdit::class)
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
        Route::get('/personas', AdminPersonas::class)->name('personas');
        Route::get('/roles', AdminRoles::class)->name('roles');

        // The curated list of the FRONT PAGE -- the promoted
        // tracks the visitors see before they sign in, in the
        // order the administrator set.
        Route::get('/promoted', AdminPromotedTracks::class)->name('promoted');

        // The curated "Hear what's trending" row at the TOP of the
        // front page -- the albums an administrator put there, in
        // the order they set.
        Route::get('/trending', AdminTrendingAlbums::class)->name('trending');

        // The uploads that are stuck waiting for their waveform --
        // the diagnostic view for the admin panel.
        Route::get('/processing', AdminProcessingTracks::class)->name('processing');
    });

// Public playlist page at `/p/{persona:slug}/playlist/{playlist:slug}`
// -- the owner's persona slug prefixes the playlist slug, exactly
// like the track page (`/p/{persona}/track/{slug}`) and the
// article page. The component rejects a playlist that does not
// belong to the persona in the URL, so a hand-crafted URL cannot
// smuggle somebody else's playlist.
//
// Private playlists 404 for non-managers via Playlists\Show::mount().
Route::get('/p/{persona:slug}/playlist/{playlist:slug}', PlaylistShow::class)
    ->name('playlists.show');

// The album page at `/p/{persona:slug}/album/{playlist:slug}`.
// The same component renders it -- the album flavour comes from
// the playlist's `is_album` flag, so the two pages can never
// drift apart.
Route::get('/p/{persona:slug}/album/{playlist:slug}', PlaylistShow::class)
    ->defaults('album', true)
    ->name('albums.show');

// The old flat URLs (`/playlists/{slug}`) redirect to the
// persona-namespaced URL so links that are already out there
// keep working.
Route::get('/playlists/{playlist:slug}', function (Playlist $playlist) {
    return redirect()->route(
        // An album redirects to its own URL -- the playlist URL
        // 404s for an album.
        $playlist->isAlbum() ? 'albums.show' : 'playlists.show',
        ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug],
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
//
// The track is addressed by its opaque `stream_key`, not by its slug,
// so the URL can be built CLIENT SIDE (that is what makes playback
// start without a server round trip -- the player constructs
// `/audio/<stream key>` from the payload the cards carry). The URL
// carries NO signature: authorization is the controller's per-request
// visibility rule (`canAccess()`, session + DB), exactly the "validate
// the visitor once, then let them listen" model. What keeps a leaked
// key from being forever: `Track::rotateStreamKey()` is called when a
// persona is blocked and when a track flips private, which invalidates
// every URL minted anywhere, instantly.
//
// `?download=1` changes the disposition and is gated by
// `is_downloadable` plus its own hourly budget in the controller.
//
// `throttle:audio-stream` / `throttle:audio-peaks` are the per-IP (or
// per-account) budgets defined in `AppServiceProvider::configureAudioRateLimits()`,
// and `FlagSuspectAudioFetch` logs (and optionally refuses) fetches that
// carry neither `Sec-Fetch-Dest` nor `Referer`.
Route::get('/audio/{track:stream_key}', [AudioStreamController::class, 'show'])
    ->middleware(['throttle:audio-stream', FlagSuspectAudioFetch::class])
    ->name('audio.stream');

// The waveform peaks JSON. The peaks are derived from the audio and
// live on the same PRIVATE disk, so they are streamed through the
// controller (with the same visibility rule) instead of being
// served as a static file from the public disk.
//
// They stay on the slug and are NOT signed: they are a few KB of
// derived data and every waveform on a page is one request.
Route::get('/audio/{track:slug}/peaks', [AudioStreamController::class, 'peaks'])
    ->middleware(['throttle:audio-peaks', FlagSuspectAudioFetch::class])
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

// ---------------------------------------------------------------------------
// The RESEARCH journal (Iqra Open Research)
// ---------------------------------------------------------------------------
//
// The scholarly publishing engine: an open-access, AI-reviewed
// journal that ships with the application.
//
// The PUBLIC routes are the journal itself:
//
//   /research                     the journal index (the masthead
//                                 and the published articles).
//   /research/articles/{slug}     a published article -- free for
//                                 the world to read, with its
//                                 reviews, its citation
//                                 verification and its revision
//                                 history published beneath it.
//   /research/oai                 the OAI-PMH endpoint the
//                                 harvestERS (OpenAIRE, CORE,
//                                 DOAJ) collect from.
//
// The routes behind `auth` are the working surfaces:
//
//   /research/submit              the submission form.
//   /research/submissions         the account's own manuscripts.
//   /research/submissions/{id}    one manuscript, with the
//                                 revision form when the editors
//                                 asked for changes.
//   /research/editorial           the editors' desk (the
//                                 `review-research` permission).
//
// The OAI-PMH endpoint is PUBLIC -- it is a harvesting API and a
// harvester has no session -- so it lives OUTSIDE the
// auth+verified middleware group.
Route::get('/research', ResearchIndex::class)->name('research.index');
Route::get('/research/oai', OaiPmhController::class)->name('research.oai');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/research/submit', ResearchSubmit::class)->name('research.submit');
    Route::get('/research/submissions', ResearchSubmissions::class)->name('research.submissions');
    Route::get('/research/editorial', ResearchEditorial::class)->name('research.editorial');

    // The submission detail is declared AFTER the list so the
    // literal `submissions` segment wins over the id.
    Route::get('/research/submissions/{manuscript}', ResearchSubmissionShow::class)
        ->name('research.submissions.show');
});

// The published article. It is declared AFTER the working
// surfaces so `/research/submit` and `/research/submissions` are
// not read as article slugs.
Route::get('/research/articles/{manuscript}', ResearchShow::class)->name('research.show');

require __DIR__.'/settings.php';
