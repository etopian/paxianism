# AGENTS.md

Guidance for AI coding agents working on this project. Read this first.

## Project Overview

A **Laravel 13 + Livewire 4** application built on the official
`livewire-starter-kit`, customised with a **Teams** feature (multi-tenant,
team-scoped URLs). Authentication is provided by **Laravel Fortify** with
**passkeys** enabled. The UI uses **Livewire Flux** components styled with
**Tailwind CSS v4** via **Vite Plus**.

The project is **actively being extended into a SoundCloud-style music MVP**
on top of this base. The full implementation plan lives in
[`docs/PLAN.md`](./docs/PLAN.md) — read it before starting new work. Key principle:
music data (tracks, playlists, likes, follows, comments) is **user-scoped**
and lives under top-level routes (`/u/{username}`, `/track/{slug}`); the
existing Teams feature is **not** repurposed for music.

| Concern   | Tool                                           |
| --------- | ---------------------------------------------- |
| Framework | Laravel 13 (`laravel/framework: ^13.17`)       |
| Frontend  | Livewire 4, Flux 2, Blaze, Tailwind v4         |
| Bundler   | Vite Plus (`vp build`, `vp dev`)               |
| Auth      | Fortify + `@laravel/passkeys`                  |
| DB        | SQLite (default), Eloquent ORM                 |
| Tests     | PHPUnit 12 (Unit + Feature, dedicated `database/database.testing.sqlite`) |
| Lint      | Pint (Laravel preset)                          |
| Types     | Larastan (PHPStan level 7)                     |
| PHP       | ^8.3                                           |

## Repository Layout

The **git repository** is the project root; it holds the docker stack,
`AGENTS.md` (this file), `README.md` and the `docs/` folder, while the
**Laravel application lives in `htdocs/`**:

```
paxianism/            the git repository
├── docker/           the docker stack (Dockerfiles, compose files, nginx,
│                     supervisor, php config) -- NOT mounted into the
│                     application containers
├── htdocs/           the Laravel application -- this is the base_path()
│   ├── app/          Actions/       Single-purpose invokable classes (Fortify, Roles, Teams)
│   │                 Concerns/      Shared traits (HasTeams, GeneratesUniqueTeamSlugs, *Rules)
│   │                 Data/          Readonly DTOs (UserTeam, TeamPermissions)
│   │                 Enums/         PHP 8.1 backed enums (TeamRole, TeamPermission, UserRole, UserPermission)
│   │                 Http/          Controllers + middleware (EnsureTeamMembership, SetTeamUrlDefaults)
│   │                 Livewire/      Full-page components + Livewire/Actions for Volt-style actions
│   │                 Models/        Eloquent models (User, Team, Membership, TeamInvitation, Role, Permission)
│   │                 Notifications/ Team-related mailables
│   │                 Policies/      TeamPolicy
│   │                 Rules/         Custom validation rules (TeamName, UniqueTeamInvitation)
│   │                 Support/       Shared helpers (Vite, TrackUrl, StorageQuota, SearchEngine)
│   ├── bootstrap/    Providers + the application bootstrap
│   ├── config/       Standard Laravel config
│   ├── database/     Factories, seeders, migrations
│   ├── public/       The document root (index.php, assets, favicons)
│   ├── resources/    views/ (Blade templates, Flux components, layouts, pages), css/, js/, geoip/
│   ├── routes/       web.php, settings.php, console.php
│   ├── storage/      Logs, caches, uploads (the private `tracks` disk)
│   ├── tests/        Feature + Unit (PHPUnit)
│   └── artisan, composer.json, package.json, phpunit.xml, phpstan.neon, .env
├── docs/           the project's documents (see "Documentation" below)
├── AGENTS.md       this file -- the guidance for AI coding agents
└── README.md       the entry point for a human
```

**Everything Laravel touches is inside `htdocs/`** -- the docker
configuration (`docker/`) is mounted separately (`../htdocs:/app`), so
the application container never sees it.

## Documentation

**Every document of the project except `AGENTS.md` and `README.md`
lives in `docs/`** (the repository root, next to `docker/` -- NOT
inside `htdocs/`, which the application container mounts):

| File | What it is |
| --- | --- |
| [`docs/PLAN.md`](./docs/PLAN.md) | the implementation plan of the music MVP -- read it before starting new work |
| [`docs/EMBEDDING.md`](./docs/EMBEDDING.md) | the nginx / Apache / Caddy configuration that lets a third-party site frame the embed player |
| [`docs/SECURITY_AUDIT.md`](./docs/SECURITY_AUDIT.md) | the point-in-time security audit -- read it before touching anything security-sensitive |
| [`docs/SECURITY_TODO.md`](./docs/SECURITY_TODO.md) | what is still open from that audit |
| [`docs/COMMUNITY-FEATURE.md`](./docs/COMMUNITY-FEATURE.md) | the communities feature |
| [`docs/FEATURES.md`](./docs/FEATURES.md) | the feature tour -- what the platform does, with the screenshots the `/features` page shows |
| [`docs/TURNSTILE.md`](./docs/TURNSTILE.md) | the design for gating the audio hand-out (and the auth forms) with Cloudflare Turnstile |
| [`docs/IQRA.md`](./docs/IQRA.md) | the research journal (Iqra Open Research) -- the scholarly publishing engine |

**When you write a new document, put it in `docs/`** and link it from
this table (and from `README.md` when a human needs it). `AGENTS.md`
stays in the repository root, where every coding agent looks for it
first, and `README.md` stays there too, because the forge renders it
as the landing page. Two documents that belong somewhere else and must
not be moved: `htdocs/resources/geoip/README.md` (the attribution and
the refresh command of the GeoLite2 database, read by the app) and the
package READMEs.

Paths inside a `docs/` file are relative to `docs/`: the repository
root is `..`, the application is `../htdocs/`, the docker stack is
`../docker/`. A file in `htdocs/` that has to point at a document
names it as `docs/<FILE>.md` in the repository root.

## Setup & Common Commands

All commands run from **`htdocs/`** (the Laravel application), not from
the repository root:

```bash
cd htdocs
```

Composer scripts wrap the most useful ones — prefer them over
hand-rolled invocations.

```bash
composer setup           # First-time install (composer + .env + key + migrate + npm + build)
composer dev            # Run artisan dev (server + queue + logs + vite) concurrently
composer test           # Full CI gate: config:clear + lint:check + types:check + phpunit
composer test:browser   # The browser smoke tests (Playwright + the console guard)
composer lint           # Pint --parallel (auto-fix)
composer lint:check     # Pint --parallel --test (CI, no fixes)
composer types:check    # phpstan analyse (level 7)
```

NPM scripts (`npm run dev`, `npm run build`) call `vp` (Vite Plus).

The docker stack is driven from **`docker/`**:

```bash
cd docker
docker compose up -d --build
```

## Code Style

- **Formatting**: Pint with the `laravel` preset — 4-space indent, LF line
  endings, final newline. Run `composer lint:check` in CI.
- **EditorConfig** matches: UTF-8, LF, 4 spaces, trim trailing whitespace
  (except `.md`).
- **PHP 8.3+**: use modern syntax (readonly classes, constructor promotion,
  named arguments, enums, `match`, attributes).
- **Strict types**: keep `declare(strict_types=1);` in new files.

### Every button carries an icon

- **Every `<button>` and every `<flux:button>` in the app carries an
  icon.** A bare text button is easy to miss and easy to mistake
  for a label; an icon gives the control a shape the eye can find
  and says what it does before it is read.
- The icons come from **Flux** (`<flux:icon.heart class="h-4 w-4" />`)
  or from an **inline `<svg>`** (the brand glyphs, the Simple Icons
  paths). The Flux icons are Heroicons-based; the full list is in
  `vendor/livewire/flux/stubs/resources/views/flux/icon/`.
- **The icon is decorative.** The accessible name comes from the
  button's text or its `aria-label` — never from the icon. A
  `<flux:icon>` renders an `aria-hidden` SVG by itself, and it must
  not carry a `title` attribute (that would be announced twice).
- A **text button** gets the icon BEFORE its label and needs
  `inline-flex items-center gap-1.5` so the two sit on one line
  (an icon next to text without a flex parent stacks them ✗).
- A **stateful button** swaps the icon with its state: `plus` →
  `check` for Join/Follow, `check` → `trash` for Clear, a play
  triangle → the pause bars while the track is playing.
- The only buttons WITHOUT an icon are the three that show
  something better than an icon: the comment marker and the
  mention suggestion (both show an avatar) and the pagination's
  page number (the number IS its content).
- **An icon-only button also carries a TOOLTIP.** The icon says
  what the control looks like, the `title` says what it does
  ("Like", "Repost", "Share", "Queue"). A button that shows a text
  label needs no tooltip -- the text IS the tooltip.
  - The play button's tooltip FOLLOWS the state
    (`:title="showPauseIcon ? 'Pause' : 'Play'"`) ✓.
  - Guard: `tests/Feature/Layout/TrackCardTooltipsTest.php`.
- **Guard:** `tests/Feature/Layout/ButtonIconsTest.php` walks every
  Blade view and fails when a button has no icon, when a
  `<flux:button>` has no `icon` attribute and no icon in its slot,
  or when an icon carries a `title` attribute. It counts an ICON
  BLADE COMPONENT (`<x-share-nodes-icon />`, `<x-share-icon … />`)
  as an icon too. Add the icon when
  you add the button — the test will tell you.

### The section headings (`<x-section-heading>`)

- A page-section heading is
  `resources/views/components/section-heading.blade.php`:
  a plain `<h2>` styled as a **dark gray bar** a shade darker
  than the page (`bg-zinc-800 text-white` on the light page,
  `dark:bg-[#121212] dark:text-zinc-100` on the dark one, whose
  background is `#191919`), rounded, `px-3.5 py-2`, with a
  **Flux icon on the left**. It used to be the site's rose.
  ```blade
  <x-section-heading icon="musical-note">{{ __('Latest tracks') }}</x-section-heading>
  ```
  - `icon` is a Flux icon NAME (`users`, `rectangle-stack`, `tag`,
    `chat-bubble-left-right`, `document-text`, ...). It is
    decorative; the accessible name is the slot text.
  - `tone` is `gray` (the default) or `red` (the destructive
    sections -- a "Danger zone" must not look like everything
    else).
  - A count next to the label reads better in `text-zinc-300`
    (`<span class="text-zinc-300">&middot; {{ $count }}</span>`).
  - Extra attributes pass through (`id="comments"`,
    `class="scroll-mt-4"`).
- It is applied to the PAGE-level section headings: the front
  page / stream, the search results (Tracks / Personas /
  Playlists / Tags), the track page's comments, a community
  post's comments, the About / Terms / Privacy sections, the
  persona manage page and the admin overview.
- **Left alone on purpose:** the admin MODAL titles (`Edit the
  account`, `Roles`, `Permissions`, ...) -- a modal has its own
  header -- and the small UPPERCASE labels in the sidebars
  (`track-sidebar`, the community page's coloured labels, `About
  this community`). They are a quieter register; wrap them in
  `<x-section-heading>` if they should follow.
- The classes are in the BUILT bundle: after a change run
  `npm run build`, or the new classes are missing and the bar
  renders unstyled.

### The empty states of the owner's own pages

- When a page belongs to the OWNER (their profile tab, their
  library), an empty list shows **only the create button** -- no
  "you haven't created anything yet" text. The button sits
  right-aligned, exactly where it sits when the list has rows.
  - The profile's tabs: `profile-playlists-empty-add`
    ("New playlist"), `profile-albums-empty-add` ("New album"),
    `profile-tracks-empty-add` ("Upload track").
  - The library's playlists and tracks pages carry their create
    button in the HEADER, so their empty state says nothing at
    all.
- A **visitor** has no create button, so their empty state keeps
  a quiet line ("No public playlists yet.") -- without it the tab
  would be silently blank.
- The rule is the same everywhere: the message repeats the button
  that is already on the page, and the owner does not need to be
  told what an empty list means.

### Conventions specific to this codebase

- Eloquent models use **PHP attributes** for fillable/casts where appropriate
  (see `app/Models/Team.php`) and PHPDoc `@property` blocks for IDE support.
- Models implement the `HasFactory` docblock pattern:
  `/** @use HasFactory<ModelFactory> */`.
- Relationships return **generic-typed PHPDoc**:
  `@return HasMany<Membership, $this>` and
  `@return BelongsToMany<User, $this, Membership, 'pivot'>`.
- Collections are typed: `Collection<int, TeamInvitation>`.
- Routes are **team-scoped** via the `{current_team}` URL parameter
  (see `routes/web.php`). The `SetTeamUrlDefaults` middleware and
  `EnsureTeamMembership` middleware enforce this.
- The `Team` model uses **`slug` as its route key**, not `id`.
- Soft deletes are used on `Team` (`SoftDeletes` trait).

## Architecture Notes

### Teams feature

- `User` has many `Team`s through `Membership` (with a `role` pivot).
- Each user has a **personal team** (`is_personal = true`) created on
  registration.
- `TeamRole` enum: `Owner`, plus standard roles.
- `TeamPermission` enum powers a policy/permission gate system used by
  `App\Data\TeamPermissions`.
- `Membership` is a custom pivot model (extends nothing special, has its own
  model class for typed access).
- `TeamInvitation` handles email-based invites with a `UniqueTeamInvitation`
  validation rule.
- Slug generation lives in `App\Concerns\GeneratesUniqueTeamSlugs` and runs in
  the `Team` model's `creating`/`updating` hooks.

### Authentication

- Fortify handles login, registration, password reset, two-factor
  (migration `2025_08_14_170933_add_two_factor_columns_to_users_table.php`),
  and passkeys (`@laravel/passkeys` + migration
  `2024_01_01_000000_create_passkeys_table.php`).
- Fortify action classes live in `app/Actions/Fortify/` and follow Fortify's
  overridable-action pattern.

### Livewire

- Uses **Livewire 4 + Flux 2 + Blaze** for components.
- Full-page components live in `app/Livewire/`; their Blade views live under
  `resources/views/livewire/` or `resources/views/pages/`.
- **Volt-style single-file components** go in `app/Livewire/Actions/` — keep
  them small and action-oriented.

### The CSP-safe Alpine build (`livewire.csp_safe`)

- **ON** (`config/livewire.php`). Livewire ships a CSP-safe build of
  Alpine (no `eval`): its expression parser understands a SMALL
  language — literals, property access, calls, the ternary, a single
  assignment, and array / object literals.
- It does **NOT** understand a function body (`init() { ... }`), an
  arrow function, `new`, `typeof`, optional chaining (`?.`), nullish
  coalescing (`??`), a template literal, or a second statement.
- It also **does not know the browser globals**. The evaluator
  resolves an identifier against the Alpine scope (the data stack +
  the magics), so `window.foo()`, `JSON.parse(...)`, `Math.floor(...)`
  and `URL.createObjectURL(...)` in an attribute fail at runtime with
  "Undefined variable: X" — **and with them the whole scope**: the
  waveform of a track page disappears, the play button stops working
  and the counters freeze. The only sign of it is a line in the
  browser console.
  - **THE APP'S OWN WINDOW HELPERS ARE JUST AS UNRESOLVABLE**
    (`copyToClipboard`, `dispatchAppEvent`, ...): a helper on
    `window` is not part of the Alpine scope either. They sit in
    the guard (`tests/Support/CspExpression.php`) next to the
    browser globals.
  - **A NAME THAT IS ALSO A METHOD OF THE SCOPE IS FINE**
    (`initials` in the comment composer): the scope's method wins —
    so such a name must NOT be listed.
- **The rules:**
  - a scope with methods lives in a module under `resources/js/`
    (`Alpine.data('name', () => ({ ... }))`) — the view then says
    `x-data="name({ ... })"`;
  - a payload that travels as data goes as a **JSON STRING**
    (`@js(json_encode($payload))`) and the factory decodes it — an
    array in an attribute would need `JSON.parse(...)`;
  - an event is dispatched with **`$dispatch('name', { ... })`**
    (Alpine's magic — it bubbles to the window, where the listeners
    sit) and not with `window.dispatchEvent(new CustomEvent(...))`;
  - the labels the server translates travel as `data-*` attributes
    (the factory reads `this.$el.dataset`), not as arguments of the
    factory call.
- **The guard:** `tests/Feature/Layout/CspSafeExpressionsTest.php`
  walks every view and checks that every inline expression parses
  under the grammar of the CSP build, that no expression uses a
  browser global and that no view carries a plain `onclick` handler.
  `tests/Support/CspExpression.php` mirrors the grammar of the CSP
  build (the `Tokenizer` / `Parser` of
  `vendor/livewire/livewire/dist/livewire.csp.js`).
- The **browser smoke tests** (`tests/Browser/`) are the second
  guard: they open the public pages in a real browser and fail on
  any console output (see "The browser smoke tests" below).

### The Content Security Policy (the nonce)

- `App\Http\Middleware\SecurityHeaders` builds the policy from
  `config/app.php` (`csp.directives`) and adds the **nonce** of the
  request to `script-src` — so `'unsafe-inline'` is not needed (and
  must not be there: a browser ignores it as soon as a nonce is
  present).
- The nonce lives in `App\Support\Csp` (a **scoped** binding — under
  Octane the application outlives the request). The middleware sets
  it on Vite (`Vite::useCspNonce()`), and Livewire puts it on its
  own script and on its `<style>` block.
- The three inline scripts of the page carry it: the anti-flicker
  script (`resources/views/partials/head.blade.php`), Flux's
  appearance script (`@fluxAppearance(['nonce' => ...])`) and the
  embed player's script (`resources/views/embed/track.blade.php`).
- The inline **styles** still need `'unsafe-inline'`: Alpine binds
  styles as attributes, and a nonce in `style-src` would switch
  `'unsafe-inline'` off for the whole directive.
- `CSP_ENABLED=false` turns the policy off — the local dev server
  needs it off (the Vite dev server serves its assets from another
  origin and uses inline eval).
- Coverage: `tests/Feature/Security/CspNonceTest.php`,
  `tests/Feature/Security/SecurityHeadersTest.php`.

### Profile hero visibility (banner vs. stacked)

- The profile page renders **two** heroes: the banner-overlay one and
  the stacked one. Both are always in the markup; Alpine decides
  which one is visible:
  - banner hero: `x-show="@js((bool) $user->banner_path) || previewBannerUrl"`
  - stacked hero: `x-show="!@js((bool) $user->banner_path) && !previewBannerUrl"`
- **A newly created persona starts WITH a banner** -- the shared
  default (`Persona::DEFAULT_BANNER_PATH`, see the personas section
  below), so new profiles open on the banner hero. `banner_path =
  NULL` means the owner explicitly removed theirs; the stacked hero
  is then the visible one.
- **The banner hero must stay in the markup even when the user has
  no saved banner** -- `previewBannerUrl` is a *runtime* Alpine
  value, so a freshly cropped banner can only be previewed if the
  banner markup is always rendered. The `src` is therefore
  null-safe (`$user->banner_path ? ... : ''`).
- The stacked hero carries `data-stacked-hero="1"` so tests can
  address it unambiguously (the banner hero also uses
  `data-test="profile-header"`).
- Regression test: `test_no_banner_falls_back_to_stacked_hero_layout`
  in `tests/Feature/Music/ProfileShowTest.php` evaluates the
  `x-show` expressions. A bug once hid the whole hero for users
  without a banner because both heroes shared one wrapper whose
  `x-show` only looked at the banner.

### The "Add to queue" button on a track card

- It sits at the **TOP RIGHT** of the card (on the title row),
  not in the footer action row -- it is a per-track action the
  user reaches for while scanning a list.
- **It is 30% BIGGER than the other icon buttons of the card** --
  at EVERY breakpoint, not only on a phone. The button is padded
  `px-[0.65rem] py-[0.325rem]` and its glyph is
  `h-[1.1375rem] w-[1.1375rem]`, while the footer buttons keep
  `h-3.5 w-3.5` and `px-2 py-1`. The queue is the action a
  listener reaches for most, so it is the one that may be found
  without reading.
  Guard: `tests/Feature/Layout/TrackCardMobileSizesTest.php`.
- **It lights up (rose, "Queued") when the track is already in
  the queue.** The queue belongs to the global player, which
  lives in a DIFFERENT Alpine scope than the card, so the
  player publishes the queued track ids into the shared store
  (`Alpine.store('playerPosition').queuedIds`, written by
  `GlobalPlayer::_publishQueue()`) and the card reads them
  through its `isQueued` getter (`resources/js/player/card-waveform.js`).
  The store is the only channel between the two.

### The cover's DERIVATIVES (the thumbnail and the large variant)

- Every cover gets TWO square derivatives when it is stored
  (`App\Support\CoverThumbs`), each with the same basename as the
  cover and its own directory:
  - the **THUMBNAIL** (512x512, `covers/thumbs/`) -- what the
    card-sized artwork surfaces render (`Track::coverThumbUrl()`);
  - the **LARGE variant** (1024x1024, `covers/large/`) -- what the
    cover LIGHTBOX opens (`Track::coverLargeUrl()`), because the
    overlay blows the picture up to the size of the screen and the
    512px thumbnail would be soft there. A cover that came from
    somewhere else (the artwork embedded in an audio file, an old
    upload) can be smaller than the screen to begin with, so the
    variant is scaled up to its square as well.
- The size, the quality and the directory live in `config/media.php`
  (`cover_thumb` and `cover_large`).
- **A derivative's path is DERIVED from the cover's path** -- so a
  derivative dies with its cover and the callers never have to
  remember a second column when they delete files
  (`CoverThumbs::deleteForCover()` removes both).
- The columns (`tracks.cover_thumb_path`, `tracks.cover_large_path`)
  are NULLABLE on purpose: a track whose derivative could not be
  generated (a broken GD must never block the cover) falls back to
  the FULL cover, and the tracks that predate a variant get it from
  `php artisan covers:regenerate-thumbs`.
- The command re-derives both variants from the stored cover. Its
  `--only` option has **no default value** on purpose: `--only=square`
  in a Laravel signature means "the default value is square", and the
  command would then skip every thumbnail it had just rebuilt.

### The cover LIGHTBOX

- The **full cover** opens in an overlay -- from the track card
  (the small button in the corner of the artwork) and from the
  track page's hero (the hero's cover IS the button). The arrows
  page through the covers of the page.
- It is the **`alpine-tailwind-lightbox`** plugin
  (https://github.com/oli-laban/alpine-tailwind-lightbox, MIT)
  plus `@alpinejs/focus` (the `x-trap` directive the overlay uses
  to keep the focus inside it). Both are registered on
  `alpine:init` in `resources/js/app.js` -- that event fires
  right before Alpine walks the DOM, which is late enough for
  `window.Alpine` to exist and early enough for the plugin's
  `x-lightbox` directive to be picked up by the walk.
- **THE APP SHIPS ITS OWN TEMPLATE**
  (`resources/views/components/lightbox.blade.php`), mounted once
  per page by the two layouts. The plugin injects ITS markup when
  no element with the id `#lightbox-{group}` exists -- so the
  component (the id `lightbox-covers`, the group `covers`) takes
  its place.
  - The reason is the CSP-safe build of Alpine: the plugin's
    markup uses three expressions it cannot read -- an arrow
    function inside an `x-effect`, a template literal in an
    `aria-label` and optional chaining in an `x-show`. One
    unreadable expression throws in the browser, and the browser
    smoke tests fail on ANY console output.
  - Our template drops the `x-effect` (it only paused videos),
    replaces the optional chaining with `&&` and renders the
    position of the image as text instead of a template literal.
    The store gets one helper of our own for it
    (`$store.lightbox.position(group)` -- see `resources/js/app.js`).
  - The group is CREATED in the JS (`items.covers = []`): the
    template reads `items[group].length` before anybody opened a
    lightbox, and a missing group is a null the Alpine scope would
    trip over.
- **The card's trigger is a SIBLING of the cover link**, not a
  child of it (a button inside a link is not valid HTML): it sits
  over the artwork, so the artwork column carries `relative`. The
  cover LINK still opens the track page.
- The track page's hero cover is a `<button>` (the image is its
  content), so it is exempt from the "every button carries an
  icon" rule -- like the media manager's pick button.
- Coverage: `tests/Feature/Layout/CoverLightboxTest.php`.

### The track card's ARTWORK (the square cover)

- The SoundCloud card (`<x-track-card-soundcloud>`) shows the
  artwork as a big **SQUARE** on the left -- as large as the card's
  height -- with the waveform, the title and the actions to its
  right in the content column.
  - On `sm`+ the artwork column is a **fixed-width** column
    (`sm:w-44` = 154 px at the app's 14 px root) and the cover
    FILLS it as a square (`sm:h-auto sm:w-full sm:aspect-square`).
    The column's width has to be DEFINITE: a cover whose width is
    derived from its HEIGHT (`aspect-ratio` + `h-full`) is measured
    before the card knows how tall it is, so the column collapses to
    a couple of pixels and the artwork OVERLAPS the title and the
    waveform.
  - `sm:h-auto` is load-bearing: the base `h-20` would be a
    definite height, and an aspect ratio only computes the height
    when it is not.
  - Below `sm` NOTHING changes: the artwork column is hidden and
    the second copy of the cover -- the one inside the header row,
    left of the play button -- keeps its 80 px size.
- The artwork itself is the **square 512x512 thumbnail**
  (`App\Support\CoverThumbs`): the artwork is scaled to FILL the
  box and cropped from the center, so the thumb is ALWAYS a square
  whatever the source's aspect ratio is. A "fitted" thumb (the
  source's aspect ratio kept: "512x*") left a non-square picture in
  the square frame of the card.
  - The thumbnails written before that change are rebuilt with
    `php artisan covers:regenerate-thumbs` (the cover is the source
    of truth; the thumb's path is derived from the cover's path).
- Guard: `tests/Feature/Layout/TrackCardArtworkSizeTest.php`,
  `tests/Feature/Music/CoverThumbsTest.php`,
  `tests/Feature/Music/RegenerateCoverThumbsTest.php`.

### The cover COLORS (the card's gradient) and the pickers

- The four colors the card (and the waveform) are painted with live
  in ONE JSON column, `tracks.cover_colors`, with four keys:
  `color_one_light`, `color_one_dark`, `color_two_light`,
  `color_two_dark`.
  - `color_one_*` is the **primary**: the card's gradient fades it
    into a lighter variation of ITSELF (the card passes
    `primaryOnly: true`), and it is the waveform bars' tint.
  - `color_two_*` is the **secondary**: the track page's hero and
    the sidebar fade the primary into it.
  - The `_light` / `_dark` suffix names the PAGE the color is used
    on: the `*_light` pair is the one the DARK page uses, the
    `*_dark` pair the one the LIGHT page uses.
- They are **EXTRACTED from the cover image** when the cover is
  uploaded (`App\Support\CoverColorExtractor` + `ColorThief`), and
  stored on the track -- so the gradient is right on first paint
  (no canvas, no client-side extraction, no CORS).
- **THE CARD'S WAVEFORM IS TWO-TONE.** The unplayed bars wear the
  cover's primary tint (`color_one_*`); the PLAYED bars wear the
  site's **rose accent** (`PROGRESS_BARS` in
  `resources/js/player/card-waveform.js`) -- the same colour the
  default (cover-less) waveform already used for its progress, so
  the listener can SEE the progress as the track plays. The
  waveform factory takes the switch as a config flag
  (`twoTone: true`), and only the CARD (and the article's track
  embed) pass it: the track page's hero keeps ONE uniform bar
  colour -- its 1 px playhead cursor says where the track stands,
  and two different bar colours there caused a "double wave" on
  upload. The `color_two_*` pair stays off the bars entirely
  (it belongs to the gradient).
- The card's waveform is a PEAKS-ONLY WaveSurfer (`interact:
  false`): it never fetches the audio, and the playhead follows
  the global player through the shared
  `Alpine.store('playerPosition')`.
- **The artist can change every one of them** from the edit modal's
  "Advanced" tab: four HTML5 `<input type="color">` pickers
  (`data-test="edit-color-{key}"`), each with its hex next to it,
  and a preview bar that paints the card's gradient as the color
  is picked.
- The pickers live in the edit modal's Alpine scope
  (`resources/js/track-cover-upload.js`, `trackEditForm`): the
  colors travel as a JSON STRING (`colorsJson`) and are decoded in
  the module -- the CSP-safe Alpine build has no `JSON`, so
  `@js($array)` (which compiles to `JSON.parse(...)`) would throw
  "Undefined variable: JSON" and kill the whole scope.
- **The server owns the rule "the artist changed something"**:
  `Show::validatedCoverColors()` returns null when the pickers are
  UNCHANGED, and the action then keeps the track's colors (and
  re-extracts them if the cover changed). Otherwise every metadata
  edit would stamp the brand palette onto a track that has no
  colors of its own.
- The BRAND palette (what a track without extracted colors falls
  back to) lives in `CoverColorExtractor::DEFAULTS` -- and the
  client-side fallback in `resources/js/cover-tint.js`
  (`DEFAULT_TINT`) MUST agree with it.
- Coverage: `tests/Feature/Music/TracksShowTest.php`,
  `tests/Unit/JsModulesTest.php`.

### Lyrics

- Tracks have a `lyrics` column (plain text, nullable, added by
  `database/migrations/2026_12_03_000001_add_lyrics_to_tracks_table.php`).
  It is edited by the OWNER in the edit track modal's **"Lyrics"
  tab** (the third tab, next to "Details" and "Advanced") and
  shown to everyone in the lyrics modal.
- The lyrics are ALSO editable **while uploading**
  (`App\Livewire\Tracks\Upload::$lyrics`, pasted in the modal's
  compose mode) -- they are stored with the track, and empty
  lyrics are stored as NULL.
- The lyrics modal is a **layout-level** component
  (`<livewire:tracks.lyrics-modal />`, mounted in both
  `layouts/app/header.blade.php` and `layouts/landing.blade.php`),
  so the "Lyrics" button on the track page AND the one on any
  track card can open it from any page.
- **The opener is a window event, and the listener is Alpine** --
  NOT a Livewire `#[On]` handler: Livewire v4 only catches
  events that carry Livewire's own marker, so a plain
  `window.dispatchEvent(new CustomEvent('show-track-lyrics', ...))`
  would never reach an `#[On]` handler. The modal's view listens
  with `x-on:show-track-lyrics.window="$wire.openLyrics($event.detail.id)"`.
  The listener sits on the `<flux:modal>` element (the wrapper),
  because the modal's CONTENT is only rendered once a track is
  loaded.
- **The modal has a COMPOSE mode**, used by the upload form (there
  is no track yet to look up). The upload form's "Add lyrics"
  button dispatches the window event
  `show-track-lyrics-compose`; the modal's Alpine listener calls
  `openComposer($event.detail.lyrics ?? '')` and shows an editor
  instead of the viewer.
- **The text comes back as a Livewire event**, not a window event:
  the modal dispatches `lyrics-composed` (`$this->dispatch(...)`)
  and the upload form listens with `#[On('lyrics-composed')]`.
  A Livewire event is the right tool for that leg -- it is
  dispatched by ONE component and received by ANOTHER one on the
  same page. (The window event is the right tool for the OTHER
  leg: the browser tells the modal to open.)
- The track card shows the lyrics button **only when the track
  has lyrics** -- an empty lyrics button would only clutter the
  feed. The track page always shows it (next to Follow).

### The "copied to the clipboard" confirmation

- Only the BROWSER can write to the clipboard, so the
  confirmation is client side too. `window.copyToClipboard(text,
  message)` (`resources/js/app.js`) writes the text (with the
  `document.execCommand('copy')` fallback for browsers without
  the async clipboard API) and dispatches an `app:copied` window
  event.
- The event is heard by `resources/views/components/copy-toast.blade.php`
  (`<x-copy-toast />`), which is mounted in the layouts next to
  the Flux toast group. It shows a small toast with the message
  for 2.5 seconds (`role="status"` + `aria-live="polite"`, so a
  screen reader announces it).
- The event carries whether the copy WORKED (`detail.ok`): when
  the clipboard refused the text, the toast says "Could not copy
  -- select the text and copy it by hand" instead of claiming
  success.
- Every "Copy link" button goes through the helper -- the playlist
  toolbar, the playlist rows, the playlist edit modal's permalink.
  The share modal has its own inline "Copied!" / "Copy failed"
  label (it swaps the button's text) -- it predates the toast.
- **THE BUTTONS MAY NOT CALL THE HELPER FROM AN ATTRIBUTE.** The
  CSP-safe build of Alpine resolves an identifier against the
  Alpine scope (the data stack and the magics), so
  `x-on:click="copyToClipboard(...)"` fails at runtime with
  "Undefined variable: copyToClipboard" -- the button silently
  does nothing, and the only sign of it is a line in the console.
  The same holds for the app's own window helpers
  (`dispatchAppEvent`, ...).
  The buttons therefore carry the text in a **`data-copy-text`**
  attribute (and the message in `data-copy-message`), and ONE
  delegated listener in `resources/js/app.js` does the copy:
  ```blade
  <button type="button" data-copy-text="{{ $url }}"
          data-copy-message="{{ __('Link copied.') }}">
  ```
  A button that copies a LIVE value (the permalink of a playlist
  that is not saved yet) points at the field with
  **`data-copy-from`** (the selector of the input the text is
  read from).
  The listener runs in the **CAPTURE** phase: a button inside a
  row carries `@click.stop` (the row's other actions stop the
  click there), and a listener on the bubble phase would never
  see the click.
- Coverage: `tests/Feature/Layout/CopyToastTest.php`.

### The share modal

- **The SHARE GLYPH is one Blade component**:
  `resources/views/components/share-nodes-icon.blade.php`
  (`<x-share-nodes-icon />`, `h-4 w-4` by default; pass
  `class="h-3.5 w-3.5"` for the small card / row buttons). It is
  the three-nodes-and-two-links mark, traced from the reference
  artwork (`resources/images/share-nodes-source.png`) on a `0 0 512 512`
  viewBox: rings with an outer radius of 96 and an inner radius of
  62 (a 34 unit stroke) at (396, 96), (115, 255.5) and (396, 415),
  joined by two 34 unit links that stop at the MIDDLE of the ring
  band (79 units from each centre) so they never show inside the
  rings' holes. Every "Share" control uses it -- the track card,
  the track page, the playlist row, the playlist toolbar, the
  share modal's "Share" tab and its "Share via device" button.
  It is NOT the same thing as `x-share-icon` (that one holds the
  per-network BRAND glyphs).
- `App\Livewire\Tracks\ShareModal` +
  `resources/views/livewire/tracks/share-modal.blade.php` are a
  **layout-level** component (`<livewire:tracks.share-modal />`
  in both `layouts/app/header.blade.php` and
  `layouts/landing.blade.php`), so the "Share" button on the
  track page (next to "Lyrics") AND the one on any track card
  open it from any page.
- **Same wire protocol as the lyrics modal:** the opener
  dispatches a `show-track-share` window event with the track id
  and the modal's view listens with Alpine
  (`x-on:show-track-share.window="$wire.openShare($event.detail.id)"`).
- The modal shows the track preview, a **selectable link field**
  plus a **Copy link** button, and per-network share targets
  (X, Facebook, WhatsApp, Telegram, Reddit, Email) that are
  built **server side** in `ShareModal::shareTargets()` so they
  always point at the track's CURRENT url (a renamed user or a
  re-slugged track must not hand out a stale link).
- The brand glyphs live in
  `resources/views/components/share-icon.blade.php`
  (`<x-share-icon name="x" />`). The paths are inlined from
  Simple Icons (CC0-1.0) because the app ships no icon library;
  each one is a single `<path>` on a "0 0 24 24" viewBox.
  **The size classes are part of the component's class merge** --
  an `<svg>` without width/height has no intrinsic size, so
  without `h-4 w-4` it collapses to 0x0 inside the flex row.
  "email" is not a brand and uses the Heroicons envelope.
- Each target is a **button-like link with the icon + the
  label**; the label of the X target is `sr-only` (the glyph is
  the word).
- The copy button is **client side only**
  (`navigator.clipboard.writeText` with an `execCommand`
  fallback). It only claims "Copied!" when the clipboard really
  took the link, otherwise it says "Copy failed" (the link field
  next to it is selectable by hand).
- The **native share sheet** button (`navigator.share`) is
  hidden on platforms that do not have it (`x-show` +
  `x-cloak`).
- **Only public tracks can be shared** -- a private track's page
  is not reachable by anyone else, so the share button is only
  rendered for public tracks and `openShare()` refuses to open
  for a private one.
- Coverage: `tests/Feature/Music/ShareModalTest.php`.

### The embeddable player

- `GET /embed/{user:username}/{track:slug}` renders a
  **standalone** player page
  (`resources/views/embed/track.blade.php`): no layout, no Vite
  assets, no Livewire, no Alpine, the CSS and the JS are inlined.
  It is loaded inside an iframe on somebody else's site, so it
  must not depend on the host page or on the built assets.
- **The URL carries the owner's username as a prefix of the
  track slug** (`/embed/demo/midnight-drive`) so an embed link
  identifies its track unambiguously. The controller 404s when
  the slug does not belong to that user.
- The audio comes from the public stream endpoint
  (`/audio/{track}`), which supports HTTP Range requests, so
  seeking works inside the frame.
- Visibility: public tracks are embeddable by anyone; a private
  track is embeddable by its owner only (as a preview).
- **Framing headers:** the route carries the
  `App\Http\Middleware\AllowEmbedding` middleware, which removes
  `X-Frame-Options` and sets
  `Content-Security-Policy: frame-ancestors <EMBED_FRAME_ANCESTORS>`
  (`config/app.php`, default `*`). A webserver that adds its own
  `X-Frame-Options` AFTER PHP ran still wins -- the nginx /
  Apache / Caddy configuration for that lives in
  **`docs/EMBEDDING.md` in the repository root** (next to `docker/`,
  not inside `htdocs/`).
- The share modal has **two tabs**: "Share" (link, copy button,
  per-network targets) and "Embed" (the ready-to-paste iframe
  snippet, a live preview and the instructions). The snippet is
  built server side by `ShareModal::embedCode()`.
- Coverage: `tests/Feature/Music/EmbedTest.php`.

### The notification bell (header)

- `App\Livewire\Notifications\Bell` is the bell in the header
  bar (`<livewire:notifications.bell />`). It shows the unread
  count, "lights up" (rose) while there is something new, and
  opens a dropdown with the five most recent notifications plus
  a link to the notifications page.
  - The dropdown is opened by **Alpine** (`x-data="{ open: false }"`),
    not by a Livewire property -- a round trip per click would
    make it feel laggy. The content is already rendered.
  - The badge follows the account's OWN **broadcast channel**
    (`users.{id}` -- see "The live header updates" below): a
    notification that arrives on another page lights the bell up
    without a reload. The poll (`wire:poll.15s.visible`) is only
    the FALLBACK for a deployment without a broadcaster.
  - Notifications are NOT in the "More" popup any more -- they
    have their own bell in the bar.
- **The notification text lives in ONE Blade component**,
  `resources/views/components/notification-text.blade.php`, so
  the dropdown and the notifications page read identically. The
  caller passes the resolved track URL (`:track-url`) -- the
  component does NOT look it up itself, so the page keeps ONE
  cache for the whole list.
- **The track URL lookup is `App\Support\TrackUrl`.** It builds
  the URL from the LIVE track (a renamed owner or a deleted
  track must not produce a broken link) and caches per instance.
  Every component keeps its OWN instance (a private property --
  Livewire only hydrates the public ones, so the cache starts
  empty on the next request, which is exactly the lifetime we
  want). It must NOT be a container singleton: a fresh
  component has to see a renamed username.
- **Livewire v4 does NOT expose a component's public properties
  to Alpine as plain variables.** `:class="$unread > 0 ..."`
  throws "unread is not defined" -- use the server-side class
  instead (or `$wire.unread`).

### Messaging (`cmgmyr/messenger`)

- The messaging feature is built on the **`cmgmyr/messenger`**
  package (composer name `cmgmyr/messenger`, NOT
  `cmgmyr/laravel-messenger` -- that is only the GitHub repo
  name). It ships the models (`Thread`, `Participant`, `Message`),
  the `Messagable` trait and a config; it ships **no routes,
  views or controllers** -- all of that is this app's own code.
- **The package's models are subclassed** in `App\Models`:
  `MessengerThread`, `MessengerMessage`, `MessengerParticipant`.
  The package's models carry no PHPDoc, so PHPStan (and IDEs)
  cannot see `subject`, `updated_at` or `pivot`. The subclasses
  add that, and the package's documented config keys
  (`messenger.thread_model` etc.) point at them.
- `App\Models\User` uses the `Cmgmyr\Messenger\Traits\Messagable`
  trait, which adds the `threads()`, `messages()` and
  `participants()` relations plus `unreadMessagesCount()`.
- **Queries live in `App\Messaging\Conversation`**, not in the
  Livewire components. It knows how to list an inbox, find-or-create
  the direct thread between two people, read the `last_read`
  marker, and count unread messages.
- **The message box sends on Enter.** `Enter` sends the message,
  `Shift+Enter` inserts a newline (the SoundCloud / Twitter
  convention, the same as the track page's comment composer). The
  handler submits the FORM (`$el.closest('form').requestSubmit()`)
  so the same code path runs as when the Send button is clicked --
  the deferred `wire:model` value travels with the request and
  Livewire's `wire:submit` calls `reply()`. Two guards: an empty
  box does not send, and an IME composition (`event.isComposing`)
  is never interrupted (pressing Enter to confirm a candidate
  would otherwise send the half-typed message). The hint under the
  box spells the shortcut out.
- Pages (all inside the `auth` + `verified` group):
  - `GET /messages` → `messages.index` (the inbox)
  - `GET /messages/new` → `messages.create` (the composer)
  - `GET /messages/{thread}` → `messages.show` (a conversation)
  `/messages/new` MUST stay declared before `/messages/{thread}`.
- The composer takes its recipient from the **query string**
  (`?to={username}`), NOT from a route parameter -- Livewire only
  hands route parameters to `mount()`, so `mount()` reads
  `request()->query('to')` directly.
- The **header badge** (`data-test="messages-unread-badge"`) shows
  the number of unread messages. It is rendered by
  `x-app-header`, which means an extra count query on every page
  render -- the `messages.user_id` / `participants.user_id` indexes
  exist for exactly that reason.
- **The header badge is live.** The icon is a Livewire component
  (`App\Livewire\Messages\Icon`) that renders the badge *and*
  follows the account's own **broadcast channel** (`users.{id}` --
  see "The live header updates" below). A higher unread count
  means somebody wrote to the user: the icon gets a ping ring and
  a notification pop-up opens under it. The poll
  (`wire:poll.10s.visible="refreshUnread"`) is only the FALLBACK
  for a deployment without a broadcaster.
  - `visible` is important for that fallback: the poll pauses while
    the browser tab is in the background, so the pop-up only shows
    when the user actually looks at the tab.
  - The pop-up content is **server-rendered** (the component
    passes the newest message down as `$arrival`), so there is no
    client-side templating. The component dispatches a
    `message-received` event and the Alpine scope in the view
    opens the pop-up with it.
  - The pop-up closes itself after ten seconds and tells the
    server (`dismiss()`), so it does not come back on the next
    poll.
  - `$unread` is `#[Locked]`: the client must not be able to
    inflate the badge. It is a *public* property on purpose --
    a private one would be lost between requests and the poll
    could no longer tell "one more message" from "the same
    number as last time".
    could no longer tell "one more message" from "the same
    number as last time".
- **The sender can DELETE their own message**
  (`Messages\Show::deleteMessage(int $id)`). The message is
  **soft deleted** (the package's `Message` model has
  `SoftDeletes` and the table a `deleted_at` column), so the row
  survives but disappears from EVERY read -- the thread history,
  the other participant's view, the inbox's preview line
  (`Conversation::forUser`'s `last_message_body` subquery) and
  the header notification (`Conversation::latestArrival`). All of
  them query through the model, and the model's default scope
  hides the deleted rows; no query needed a manual
  `whereNull('deleted_at')`.
  - **THE WINDOW: a message is deletable while nobody else has
    SEEN it, or up to `Conversation::DELETE_WINDOW_MINUTES` (10)
    after it was posted.** "Seen" = a RECIPIENT's `last_read`
    marker has passed the message's timestamp
    (`Conversation::hasBeenSeen()`); the sender's own marker
    (replying marks the sender read) does not count. Seen AND
    past the window = locked, for good. `Conversation::
    canBeDeleted($message, $thread, $user)` is the single rule
    both the view and the action read.
  - **The delete button renders only on the sender's own
    DELETABLE bubbles** (the view reads the `deletableIds`
    computed property; trash icon with a tooltip next to the
    timestamp, `data-test="message-delete"`) and carries
    `wire:confirm` -- a mis-click must not silently destroy a
    message.
  - **Three server-side guards** -- the button is only a hint: the
    id must belong to THIS thread (an id from another
    conversation is ignored), the message must be the CALLER's
    own, and `canBeDeleted()` is re-checked on the server (a
    stale button whose window closed while the page sat open
    deletes nothing); everything else is a silent no-op, like the
    app's other actions.
  - Budget: 30 deletions a minute (`message-deletes:<id>`).
  - Test gotcha: the vendor `Message` model's `$fillable` list
    excludes `created_at`, so `update(['created_at' => ...])`
    silently drops the backdate -- assign the attribute directly
    (`$message->created_at = ...; $message->save();`).
- **Sending a message creates a database notification**
  (`App\Notifications\MessageReceived`, type
  `message_received`) for the other participants. The header
  notification is the live one; this is the persistent record on
  the notifications page.
- Opening a thread marks it read (`Thread::markAsRead()`), which
  is what clears the badge.
- A non-participant gets a **404** (not a 403) on a thread -- the
  conversation is not theirs to know about.
- Tests: `tests/Feature/Messaging/MessagingTest.php`.

### The app header (one header, overflow popup)

- There is **ONE** header component:
  `resources/views/components/app-header.blade.php`. Both the public
  landing layout (`resources/views/layouts/landing.blade.php`) and
  the in-app layout (`resources/views/layouts/app/header.blade.php`)
  render it. Do **not** hand-roll navigation in a layout — add it to
  the shared component.
- **Everything that belongs to the top of the page lives INSIDE the
  `<header>` element** — the impersonation strip and the "acting
  as" banner. A strip rendered as a SIBLING of the header is
  auto-placed into the sidebar column of the Flux grid on the
  in-app pages (see the Flux grid gotcha below).
- `App\Navigation\MainMenu` is the single source of truth for what
  the header shows. Every item carries a `placement`:
  - `primary` — always visible in the bar. Currently **Stream**,
    **Communities**, **About** and **Add the app** (the last two
    for GUESTS only) and **Upload** (signed-in only). The
    account's own public page is NOT in the bar — the avatar
    popup carries it ("View :name", the popup's FIRST entry,
    pointing at the DEFAULT persona's page).
  - `overflow` — moved into the "More" popup next to the avatar.
    Currently **Dashboard**, **Library** (Tracks / Likes /
    Playlists), **About** (`about.account`) and **Add the app**
    (`install.account`).
  Use `MainMenu::primaryItems()`, `MainMenu::overflowItems()`,
  `MainMenu::isVisibleTo($item, $authenticated)` and
  `MainMenu::isCurrent($item)` rather than re-implementing the
  logic in Blade.
- **An item can be for guests only** (`'guest' => true`), for
  signed-in users only (`'authed' => true`) or for everybody. The
  **About** page is the example of a page that lives in BOTH
  surfaces: it has TWO entries in the spec — `about` (the bar,
  `guest => true`) and `about.account` (the popup, `authed => true`).
  The mission statement is written for the visitor who has not
  signed in yet, so it is one of the few destinations a guest has;
  a signed-in user finds it in the "More" popup, because the bar is
  for the destinations people live in. The two keys have to differ
  (`MainMenuTest` pins the uniqueness), and the markers are
  `header-nav-about` (the bar) and `overflow-about.account` (the
  popup).
- The **order** of `MainMenu::appItems()` is the order of the bar.
  The two browse destinations come first, the primary action
  (Upload) last.
- **Every item renders its LABEL as the visible text** — that is the
  contract `MainMenuRenderTest::test_desktop_navbar_labels_render_inside_data_content_divs`
  pins (the label must appear in the rendered header). An item that
  needs a dynamic href therefore keeps its label and names its
  target in the tooltip; it does not swap the label for the target's
  name.
- **The bar has NO "Profile" entry.** It used to point at the
  ACTIVE persona's own page (`/p/{persona:slug}`, marked
  `'persona' => true` in the spec) but was REMOVED — the avatar
  popup already carries the persona pages
  (`overflow-user-page` first — "View :name", the account's own
  default persona — and `overflow-persona-page` second, only
  while acting as a NON-default persona, so it never duplicates
  the first row), so the bar entry duplicated it
  (`AppHeaderTest` pins the absence and the popup order,
  `MainMenuTest` pins that no
  spec item needs the persona any more). The dynamic-href
  mechanism stays in `MainMenu::needsActivePersona($item)` and in
  the header's render loop, so a future item that needs the
  active persona still gets: the href built with
  `route('persona.show', ['persona' => $persona])`, a skip
  (`@continue`) when the account has no active persona, a tooltip
  naming the persona, and `aria-current="page"` on that page.
- The popup itself is
  `App\Livewire\Header\OverflowMenu` +
  `resources/views/livewire/header/overflow-menu.blade.php`. It
  renders the overflow destinations from the spec plus the
  account entries (Notifications, My profile, Settings, Log out),
  which depend on the signed-in user and so are written out there.
- **The trigger's avatar shows the ACTING persona's picture** —
  the persona owns the public identity, so the top-right avatar
  is `Persona::avatar_path` through `StorageUrl::public()` with
  `avatarVersion()` as the cache-buster, rendered by Flux's
  `<flux:avatar :src="..." circle>`. With no picture (the
  `PersonaFactory` default) it falls back to the account's
  initials, exactly as before. The image is decorative — the
  accessible name stays on the button
  (`aria-label="Account menu"`). Coverage:
  `AppHeaderTest::test_the_trigger_shows_the_acting_personas_profile_picture`
  and `::test_the_trigger_falls_back_to_initials_without_a_picture`.
- There is **no mobile navigation drawer**. It used to mirror the
  whole nav a second time
  (`resources/views/layouts/app/sidebar.blade.php`, deleted) and
  the two surfaces drifted apart. The bar carries the primary
  destinations as icons below the `md` breakpoint and the popup
  carries the rest, so every destination is rendered exactly once.
- `data-test` markers: `header-nav-{key}` for a bar item,
  `overflow-{key}` / `overflow-{key}-heading` for a popup entry,
  `header-overflow-trigger` for the popup button.
- **Flux grid gotcha:** Flux's CSS turns any element with a direct
  `flux:main` child into a CSS grid with named areas
  (`header` / `sidebar` / `main` / `aside`). The in-app layout
  renders a `flux:main`, so the BODY becomes that grid — a header
  that does not declare `[grid-area:header]` is auto-placed into
  the sidebar column and squeezes the page content to the right.
  The header component declares `[grid-area:header]` for exactly
  this reason. Do not remove it.
- The header is **solid** (opaque background, no `backdrop-blur`)
  and **sticky** (`sticky top-0`).

### The hero of the logged-out front page

- The front page (`/`) opens with a HERO for visitors who have not
  signed in (`resources/views/livewire/home/index.blade.php`) --
  the FIRST thing on the page; the trending albums row sits
  beneath it and the featured tracks beneath that. A signed-in
  user goes straight to the curated list -- there is no hero for
  them. (The hero belongs to the FRONT PAGE only: the stream
  `/stream` is the plain feed of the latest tracks.)
- The hero carries the **mission**, not a product slogan: the
  headline is the About page's tagline ("Music with a conscience.
  Culture with a purpose.") next to the brand mark
  (`<x-app-logo-icon>`), a sentence about the platform, and a
  link to the About page ("Read our mission").
- **The colours follow the LOGO**: the dove's own gradient runs
  from orange through red and magenta into violet, so the panel
  goes `from-violet-900 via-violet-800 to-rose-900` -- mostly
  purple, with the site's rose in the far corner. It is dark on
  purpose: the white text needs the contrast.
- **It is DISMISSABLE, and the state lives in the browser's local
  storage** (`paxianism:stream-hero-dismissed`). The banner is
  wrapped in an `x-data` scope with `x-show` + `x-cloak`, so a
  dismissed banner never flashes on the screen before Alpine has
  read the storage. The dismiss button is an icon-only button in
  the corner of the panel, so it carries a tooltip.
- **The state lives in the `streamHero` Alpine STORE**
  (`resources/js/hero-banner.js`, registered in `app.js` during
  `alpine:init`). The store is the single source of truth: the
  banner reads `$store.streamHero.dismissed` and calls
  `$store.streamHero.dismiss()`; the store owns the local storage.
  The banner and the header button are DIFFERENT Alpine scopes
  (the header is rendered on every page, the banner only on the
  front page), so the store is what they share.
- **The header carries a button that brings the banner back**
  (`header-show-hero`, the megaphone icon next to "Log in"). It is
  rendered for **GUESTS only** -- a signed-in user never sees the
  hero, so there would be nothing to restore -- and it only appears
  while the banner is dismissed (`x-show="$store.streamHero.dismissed"`).
  It is a LINK to the front page: on the front page it only restores
  the banner, from any other page it takes the visitor there too.
- **Both the hiding and the reveal are animated** with Alpine's
  `x-transition` (a fade + a small slide, 500 ms in / 300 ms out).
  The header button fades and scales in the same way.
- `data-test` markers: `stream-hero`, `stream-hero-logo`,
  `stream-hero-title`, `stream-hero-message`, `stream-hero-dismiss`,
  `stream-hero-register`, `stream-hero-login`, `stream-hero-about`.
- **The app runs on BUILT assets** -- after a CSS/JS change run
  `npm run build`, or the new classes are missing and the panel
  renders unstyled (a stale bundle was exactly how the first
  version of this hero showed up as white text on a white panel).

### The "sign in to continue" modal

- A visitor who has NOT signed in yet clicks a control that needs an
  account -- the heart on a track card, the repost button, the follow
  button -- and gets the **"sign in to continue" modal** instead of a
  button that silently does nothing.
- The component is `App\Livewire\Auth\AuthModal` (+ its view
  `resources/views/livewire/auth/auth-modal.blade.php`). It is
  mounted on the **public layout only**
  (`<livewire:auth.auth-modal />` in `resources/views/layouts/landing.blade.php`)
  -- the in-app layout is behind `auth`, so a signed-in user never
  needs it.
- **The contract has three parts:**
  1. **The button** carries `data-auth-required="<reason>"` ("like",
     "repost", "follow") and **no `wire:click`** for a guest -- a
     guest's click must not reach the server. The `disabled`
     attribute is gone (a disabled button fires no click event at
     all); `aria-disabled="true"` stays, so the control still reads
     as unavailable to a screen reader.
  2. **ONE delegated listener** (`resources/js/auth-required.js`,
     registered from `resources/js/app.js`) turns the click into the
     `auth-required` window event. It runs in the **CAPTURE phase**
     on purpose: the event has not reached the button yet, so
     `stopPropagation()` keeps the button's own handler (a Livewire
     `wire:click` or an Alpine `@click`) from running.
  3. **The modal** listens for the event with
     `x-on:auth-required.window="$wire.show($event.detail?.reason ?? '')"`
     and opens itself.
- **The window event (and not a Livewire `#[On]` handler) is used on
  purpose:** Livewire v4 only catches events that carry Livewire's
  own marker, so a plain
  `window.dispatchEvent(new CustomEvent('auth-required'))` would
  never reach an `#[On]` handler. The same pattern the lyrics modal
  and the share modal use.
- The **reason** picks the headline of the modal ("Sign in to like
  this track.", "Sign in to repost this track.", "Sign in to follow
  this artist.").
- The guest-gated buttons today: the like and the repost on the
  SoundCloud track card, the like and the repost on a playlist row,
  the like and the follow on the track page, and the like and the
  follow in the global player.
- **Flux gotcha:** the valid `<flux:button>` variants are `primary`,
  `filled`, `outline`, `danger`, `ghost` and `subtle` -- there is NO
  `secondary`; an unknown variant throws an `UnhandledMatchError`.
- Coverage: `tests/Feature/Layout/AuthModalTest.php`.

### The Terms of Service and the Privacy Policy

- Every new account holder has to accept the Terms of Service and
  the Privacy Policy. The **checkbox is on the registration form**
  (`resources/views/pages/auth/register.blade.php`) and it is a
  **plain `<input type="checkbox" name="terms" value="1">`** on
  purpose: the registration form is a plain POST (no Livewire), so
  the BROWSER has to post the value itself. The label carries the
  two links to the legal pages.
- **The rule lives in the Fortify action**
  (`App\Actions\Fortify\CreateNewUser`): `'terms' => ['accepted',
  'required']`. Fortify's `RegisteredUserController` does NOT
  validate -- it hands the input straight to the action -- so the
  action is the only place the agreement is enforced.
- **The moment the terms were accepted is recorded** on the
  account: the nullable `users.terms_accepted_at` column (migration
  `database/migrations/2026_12_14_000001_add_terms_accepted_at_to_users_table.php`),
  filled with `now()` when the user is created. The column is
  NULLABLE because the accounts that existed before the terms
  existed have never accepted them -- and that difference has to
  stay visible.
- The **legal pages are PUBLIC** and live on the landing layout
  (`App\Livewire\Legal\Terms` -> `/terms`, route `terms.show`,
  and `App\Livewire\Legal\Policy` -> `/privacy`, route
  `policy.show`), so a visitor can read them BEFORE ticking the
  checkbox. They are in the sitemap's static part and they link to
  each other.
- **The checkbox is a plain input on purpose**: Flux's
  `<flux:checkbox>` cannot carry a rich label -- the label travels
  through `flux:with-inline-field` and is escaped TWICE on the way
  to `flux:label`, so a link inside it comes out as
  `&lt;a href=...`. A legal agreement needs the links, so the
  checkbox is plain HTML with a `<label for="terms">`.
- Coverage: `tests/Feature/Auth/RegistrationTest.php` and
  `tests/Feature/Legal/LegalPagesTest.php`.

### The search (Laravel Scout + Typesense)

- The platform searches through **Typesense**, driven by **Laravel
  Scout** (`laravel/scout` + `typesense/typesense-php`).
- **The server's settings live in `config/typesense.php`** (the
  `api-address`, the `api-port`, the `data-dir`, the `api-key` and
  the `log-dir`), and the driver's settings in **`config/scout.php`**
  (the client, the collection schemas and the search parameters).
  Everything is read from the environment (`.env` / `.env.example`).
- **`api-address` is the address the server BINDS to** (`0.0.0.0` =
  every interface). The application connects to `TYPESENSE_HOST`
  (the loopback when the server runs on the same machine) -- it must
  not connect to `0.0.0.0`.
- **The values in `config/scout.php` are read with `env()`, NOT with
  `config()`**: the config files are loaded in alphabetical order, so
  `config('typesense.*')` is not resolved yet when `scout.php` is
  read.
- **The collections are namespaced** (`SCOUT_PREFIX=paxianism_`):
  `paxianism_tracks`, `paxianism_personas`, `paxianism_playlists`.
- **The schema of every collection is EXPLICIT** (the
  `model-settings` in `config/scout.php`). Typesense creates a
  collection only once, so the field types have to be right the first
  time. **Changing a schema means deleting the collection and
  importing it again** (`php artisan scout:flush` + `scout:import`).
- **What is indexed** (the `Searchable` trait + a
  `toSearchableArray()` per model):
  - `Track` -- title, description, tags, artists, the persona's name
    and slug, the genre.
  - `Persona` -- name, slug, bio, location, type.
  - `Playlist` -- title, description, the persona's name.
- **Only PUBLIC content is indexed** (`shouldBeSearchable()`): a
  private track, a private playlist, a track that is still being
  processed and a BLOCKED persona are not in the index. The bulk
  import (`makeAllSearchableUsing()`) walks the same rows.
- **The search itself lives in `App\Support\SearchEngine`**, not in
  the Livewire component. It runs the query through Scout and falls
  back to the **database** (the old `LIKE` queries) when the search
  server is unreachable -- a search page that answers with a 500
  because the search server is down is worse than a slower search.
  The blocked personas are filtered out of the results as well (the
  index is an index, not the source of truth).
- **The search page** (`App\Livewire\Search\Index`) shows the
  tracks, the personas, the playlists and the tags. The tags follow
  the tracks that matched. It resolves the service LAZILY: Livewire
  instantiates a full-page component with `new static`, so a
  constructor dependency would never be injected.
- **The index is filled with**:
  ```bash
  php artisan scout:import "App\Models\Track"
  php artisan scout:import "App\Models\Persona"
  php artisan scout:import "App\Models\Playlist"
  ```
  (one model per command). `php artisan scout:flush` empties a
  collection.
- **The test suite never touches Typesense.** `tests/TestCase.php`
  sets `config(['scout.driver' => 'collection'])` -- Scout's
  in-memory engine, which searches the rows the same way. The driver
  is set there and not only in `phpunit.xml`, because a CACHED
  config would otherwise win over the environment file. The one test
  that needs the real engine is in the **`RequiresTypesense` group**
  (skipped when no server answers); it uses its own collection
  prefix and deletes its collections afterwards.

### The About page (`/about`)

- The mission statement of the platform is a PUBLIC page on the
  **landing** layout: `App\Livewire\About` (`#[Layout('layouts.landing')]`,
  `#[Title('About')]`) + `resources/views/livewire/about.blade.php`,
  routed as `Route::get('/about', About::class)->name('about')`.
- A visitor who has never signed in is exactly the reader the page
  is written for, so the page is reachable from the header in BOTH
  states: the "About" entry in `App\Navigation\MainMenu` is a
  **guest-only** entry in the bar (`guest => true`), and a
  **signed-in-only** entry in the "More" popup (`about.account`,
  `authed => true`).
- The page is pure content (no state, no query, no action). Its
  `data-test` markers: `about-page`, `about-hero`, `about-title`,
  `about-tagline`, `about-intro`, `about-born`, `about-mission`,
  `about-beyond`, `about-values`, `about-voice`,
  `about-discovery`, `about-discovery-methods`,
  `about-discovery-closing`, `about-vision`, `about-name`,
  `about-join`, `about-closing`,
  `about-join-register` / `about-join-login` (a guest) and
  `about-join-upload` (a signed-in user).
- The page states the platform's promises, among them **"Discovery
  Without Algorithms"**: no AI-driven recommendation systems and no
  behavioral algorithms -- discovery is human curation, independent
  exploration, chronological releases, artist recommendations,
  community playlists and editorial selections. The wording on the
  page is the contract; keep the two in step.
- `/about` is listed in the **static** part of the sitemap.
- Coverage: `tests/Feature/Layout/AboutPageTest.php`.

### The "Add the app" page (`/install`)

- The PWA-install walkthrough is a PUBLIC page on the **landing**
  layout: `App\Livewire\Install` (`#[Layout('layouts.landing')]`,
  `#[Title('Add the app')]`) +
  `resources/views/livewire/install.blade.php`, routed as
  `Route::get('/install', Install::class)->name('install.show')`.
- It explains how to put Paxianism on a phone's home screen as an
  app icon. The icon files are already served
  (`apple-touch-icon.png`, `android-chrome-192x192.png`,
  `android-chrome-512x512.png`, `site.webmanifest` -- see
  `resources/views/partials/head.blade.php`); the page adds the
  WALKTHROUGH and shows both icons
  (`install-icon-iphone` / `install-icon-android`).
- **THE ONE INSTRUCTION THAT MATTERS: use Google Chrome** -- on
  Android AND on iPhone. The callout section names it, both
  walkthroughs start with it, the troubleshooting list repeats it
  (a `test_..._recommends_google_chrome` test pins at least five
  mentions plus the exact sentences). The Android steps use
  Chrome's three-dot menu (`flux:icon.ellipsis-vertical`), the
  iPhone steps use the share sheet
  (`flux:icon.arrow-up-on-square`).
- The header reaches it on BOTH surfaces, exactly the About
  contract: `install` (the bar, `guest => true`, marker
  `header-nav-install`) and `install.account` (the popup,
  `authed => true`, marker `overflow-install.account`) -- the
  keys differ (`MainMenuTest` pins the whole key list). The page
  is written for someone HOLDING their phone, which is most often
  a visitor who has not signed in yet.
- `/install` is listed in the **static** part of the sitemap.
- The section headings use `<x-section-heading>`; the CTA links
  back to `route('home')` (`install-open`).
- Coverage: `tests/Feature/Layout/InstallPageTest.php`.

### The "Features" page (`/features`)

- The marketing page of the platform -- what Paxianism does,
  shown with real screenshots. It is a PUBLIC page on the
  **landing** layout: `App\Livewire\Features`
  (`#[Layout('layouts.landing')]`, `#[Title('Features')]`) +
  `resources/views/livewire/features.blade.php`, routed as
  `Route::get('/features', Features::class)->name('features.show')`.
- **The screenshots are real product shots**, cropped with
  Playwright (deviceScaleFactor 2) into
  `htdocs/public/images/features/*.png` (31 files). They are
  shared with the repository's written-up tour,
  **`docs/FEATURES.md`** in the repository root -- the doc embeds
  the same files with `../htdocs/public/images/features/...`
  paths. **When a feature changes in a way a screenshot shows,
  re-shoot it** (and keep the copy in step in both places).
- Every shot is rendered by the shared `<x-features-shot>`
  component (`resources/views/components/features-shot.blade.php`):
  a framed `<figure>` with the intrinsic `width`/`height`
  attributes (no layout shift) and `loading="lazy"` -- the page
  carries ~30 images and the visitor must not pay for the ones
  below the fold. The shot IS the content, so the images are
  exempt from icon rules (they are not buttons).
- The highlight cards render their icons with `<flux:icon
  :icon="...">` -- the PROP form. The dynamic component NAME
  (`<flux:icon.{{ ... }}>` recurses into itself through the Blaze
  resolver and aborts the request -- the documented trap).
- The page has **no Alpine at all** (pure content); the light/dark
  track-page pair is two static images, one per appearance.
- The header reaches it on BOTH surfaces, exactly the About
  contract: `features` (the bar, `guest => true`, marker
  `header-nav-features`, right BEFORE `about` -- "what is this"
  comes before "what do we believe") and `features.account` (the
  popup, `authed => true`).
- `/features` is listed in the **static** part of the sitemap (so
  the browser smoke suite opens it automatically).
- Coverage: `tests/Feature/Layout/FeaturesPageTest.php`.

### The "acting as" banner (the persona banner)

- `App\Livewire\Personas\Banner` +
  `resources/views/livewire/personas/banner.blade.php` is the strip
  that names the identity every public action is attributed to. It
  renders only when the signed-in account acts as a persona that is
  NOT its default one (a guest, or an account on its default
  persona, sees nothing -- the banner never advertises the persona
  machinery to the public).
- **It is a Livewire component, so a persona switch updates the
  header WITHOUT a reload.** It used to be a plain Blade component
  (`components/persona-banner.blade.php`, deleted), so switching
  from `/personas` (a Livewire action) left the header naming the
  PREVIOUS persona until the next full page load.
  - `Personas\Index::activate()` / `save()` (with "act as this
    persona right away") call `announcePersonaChange()`, which
    `$this->dispatch('persona-changed', name: ..., slug: ..., url: ...)`.
  - The banner listens with `#[On('persona-changed')]` and its
    handler is EMPTY on purpose -- the re-render is the point: it
    re-reads the session, which is where the active persona lives.
  - The view always renders a root `<div>` (Livewire needs one);
    the banner itself is conditional inside it.
- **The account menu ("More" popup, the right dropdown) is a
  Livewire component too** --
  `App\Livewire\Header\OverflowMenu` +
  `resources/views/livewire/header/overflow-menu.blade.php`
  (it used to be `components/header-overflow-menu.blade.php`,
  deleted). It listens for the SAME `persona-changed` event, so
  the whole popup -- not only the "View :persona" entry --
  re-renders from the server on a switch.
  - Its root element is the `<flux:dropdown>` itself, so the menu
    items stay DIRECT children of `<flux:menu>`: the menu aligns
    the icon-less items with a direct-child selector
    (`[data-flux-menu]:has(>[data-flux-menu-item-has-icon])`), and
    an extra wrapper element would break that alignment.
  - `mount()` aborts with a 403 for a guest (the header only
    renders it inside `@auth`, and a hand-crafted Livewire request
    must not get it either).
- **It is rendered by the shared app header
  (`resources/views/components/app-header.blade.php`), INSIDE the
  `<header>` element -- not by the layouts.** The layouts used to
  render it as a SIBLING of the header, and that put it in the
  wrong place on the in-app pages: the body there is a Flux grid
  (it has a `<flux:main>` child), so a grid item that declares no
  area is auto-placed -- the banner landed in the SIDEBAR column,
  squeezed into a narrow strip beside the content (and inside the
  admin panel's side panel). Inside the `<header>` it inherits the
  header's `[grid-area:header]` area and spans the whole row, so
  it is a full-width strip directly under the navigation bar on
  every page. The banner draws no border of its own -- the
  header's bottom border separates it from the page.
- **It wears the site's palette: zinc neutrals with the ROSE
  accent**, in light AND in dark mode -- a rose tint over the
  light surface (`bg-rose-50` / `text-rose-900`), a deep rose over
  the dark one (`dark:bg-rose-950/60` / `dark:text-rose-100`), the
  links with `decoration-rose-400` (+ `dark:decoration-rose-500`)
  and the button with `border-rose-300` (+ `dark:border-rose-800`).
  It used to be amber, which clashed with everything around it.
  The app's amber is reserved for the WARNINGS (the impersonation
  strip in the header, the pinned badge, the promoted badge).
- A blocked persona adds a "Blocked" chip next to the name
  (`persona-banner-blocked`).
- Coverage: `tests/Feature/Personas/PersonaBannerTest.php`.

### The XML sitemap (split)

- `/sitemap.xml` is a **sitemap INDEX** and `/sitemap-{part}.xml`
  is one **part**. The site is split per content type --
  `static`, `users`, `tracks`, `playlists`, `articles`,
  `communities` -- and a type that outgrows one file is split
  further into chunks (`/sitemap-tracks-1.xml`,
  `/sitemap-tracks-2.xml`, ...) with the index listing every
  chunk. The split is what keeps the sitemap inside the search
  engines' limit of 50,000 URLs (and 50 MB) per file.
- The parts live in `App\Support\Sitemap` (the queries + the
  XML), the routes in `routes/web.php` (`sitemap.index` /
  `sitemap.part`), the controller in
  `App\Http\Controllers\SitemapController`. The chunk size and
  the cache TTL are in `config/sitemap.php`
  (`SITEMAP_CHUNK_SIZE`, `SITEMAP_CACHE_MINUTES`).
- **ONLY PUBLIC CONTENT IS LISTED.** A private track, playlist or
  article is a 404 for everybody but its owner, so listing it
  would leak the existence of a page that does not exist for the
  crawler. The tracks part keeps the `processed` global scope, so
  a track that is still being processed is not listed either.
- The sitemap is **cached** (10 minutes by default, per part) --
  generating it on every request would run six count queries and
  a full scan of the content.
- `robots.txt` is a **route**, not a static file: it has to point
  at the sitemap with an ABSOLUTE url, and a static file in
  `public/` would have to hard-code the host. The static
  `public/robots.txt` was removed for that reason -- a webserver
  that serves `public/` directly will now pass the request to
  Laravel.
- Coverage: `tests/Feature/SitemapTest.php`.

### The SEO metadata (the content types of the sitemap)

- The metadata is **built on the server** and rendered into the
  `<head>`: a crawler does not run JavaScript, so metadata that
  only appears in the browser is metadata nobody reads.
- **The content types are the ones the sitemap lists** (see
  `App\Support\Sitemap`): the static pages, the personas, the
  tracks, the playlists (and the albums), the articles and the
  communities. Nothing else is indexable.
- **The layer is two classes:**
  - `App\Support\Seo` -- the BUILDER. One static method per
    content type (`forTrack()`, `forPersona()`,
    `forPlaylist()`, `forArticle()`, `forCommunity()`,
    `forStaticPage()`, `forHomePage()`). Each one returns a
    payload array: `title`, `description`, `canonical`, `image`,
    `type` (the Open Graph type), `robots` and `jsonld` (the
    structured data).
  - `App\Support\SeoContext` -- the per-request HOLDER. The
    payload lives in the REQUEST's attributes (not in the
    container): the request is the one thing that is fresh for
    every page, so the metadata of one page can never leak into
    the next one -- a track's lyrics must not end up on the
    search page. A long-lived container (a test suite, an Octane
    worker) reuses the container, not the request.
- **The page components fill the context in their `render()`**
  (`app(SeoContext::class)->set(Seo::forTrack($this->track))`).
  Livewire renders the component BEFORE the layout, so the
  payload is in place by the time the head partial reads it.
- **The head partial** (`resources/views/partials/head.blade.php`)
  reads the context and renders `<x-seo-meta />`
  (`resources/views/components/seo-meta.blade.php`): the
  description, the canonical url, the robots directive, the Open
  Graph card, the Twitter card and the JSON-LD block.
- **A page WITHOUT a payload is `noindex, follow`** -- the
  dashboard, the library, the messages, the search results: the
  pages that are not in the sitemap. The rule is the inverse of
  the sitemap: what the sitemap does not list is not for a
  search engine.
- **The LYRICS are part of a track's metadata**: an excerpt goes
  into the description ("Lyrics: ...") and the FULL text goes
  into the structured data (`lyrics` on the `MusicRecording`),
  which is where the search engines expect it. The lyrics are
  public anyway -- the track page shows them to everybody.
- **The structured data per type**: `MusicRecording` (a track),
  `ProfilePage` (a persona, with a `MusicGroup` or a `Person` as
  its `mainEntity`), `MusicPlaylist` / `MusicAlbum` (a playlist
  / an album), `Article`, `DiscussionForumPosting` (a
  community), `WebPage` (a fixed page) and `WebSite` (the front
  page, with the `SearchAction`).
- **The entities are linked with `@id`.** The page entity carries
  its own url as the `@id`, and a persona is ONE entity on every
  page it is on: `Seo::artistId()` returns
  `<profile url>#persona`, and the track's `byArtist`, the
  playlist's `byArtist`, the article's `author` and the profile's
  `mainEntity` all point at it. The search engines then see one
  artist with their tracks, not a dozen of them.
- **The counters are in the structured data** as
  `interactionStatistic` (`LikeAction`, `ListenAction`,
  `CommentAction`, `ShareAction`, `FollowAction`) -- the numbers
  the models already carry. A counter of zero is left out: it
  tells the search engine nothing.
- An article also carries its `wordCount` and
  `isAccessibleForFree`.
- **The JSON-LD is written with `{!! !!}`** (it is a JSON
  document, not HTML) but it goes through `json_encode()` with
  `JSON_HEX_TAG`, so a `<` in a title can never close the script
  tag.
- The titles are the SEO ones -- "Midnight Drive by Ali Hassan |
  Paxianism" instead of the old "Track - Paxianism". The album /
  playlist wording stays visible ("Night Drive (Album) by ...").
- Coverage: `tests/Feature/Seo/SeoMetadataTest.php`.

### Pagination (themed views)

- Laravel's stock pagination is **grey with blue focus rings**, which
  does not match the app. The app ships **overridden views**:
  - `resources/views/vendor/pagination/tailwind.blade.php` — the
    plain (non-Livewire) paginator.
  - `resources/views/vendor/livewire/tailwind.blade.php` — the full
    paginator. **Livewire replaces Laravel's default view with its
    own** (`livewire::tailwind`) for every component that uses
    `WithPagination`, so this is the file that actually renders on
    the stream, profile, library, playlists, notifications, messages,
    articles, communities and tags pages. Overriding only
    `pagination::tailwind` has NO effect on those pages.
  - `resources/views/vendor/livewire/simple-tailwind.blade.php` —
    the `simpleLinks()` variant.
- Palette: **zinc** neutrals, **rose** accents (focus rings and the
  filled pill on the current page, `data-test="pagination-current"`).
  The stock `gray-*` / `blue-*` classes must not come back.
- The overrides keep Livewire's markup contract: the
  `wire:click.prevent="gotoPage(...)"` navigation, the `wire:key` on
  the page links, the `dusk` hooks and the scroll-into-view snippet.
- **EVERY paginated page has its OWN URL.** The page number travels
  in the query string (`?page=N`), so a page can be reloaded,
  bookmarked and shared, and the browser's back button walks the
  pages again. This is Livewire's default (`WithPagination` registers
  `paginators.page` as `?page=N` with `history: true`) -- the app
  must NOT use `WithoutUrlPagination` anywhere (it would drop the
  page from the URL and a reload would land on page 1).
  - The page numbers in the paginator are therefore **real LINKS**
    (`<a href="...?page=2" wire:click.prevent="gotoPage(2, 'page')">`):
    the href carries the page (so it can be copied) and Livewire
    still intercepts the click, so the list paginates IN PLACE.
    The same holds for the previous / next controls.
  - A page that lives behind a PATH segment keeps it: the profile's
    tab (`/p/{slug}/reposts?page=2`) and the tag (`/tags/rock?page=2`)
    do not fight the page number -- the segment stays, the page
    rides along in the query string.
  - A filter that changes the RESULT SET resets the page
    (`$this->resetPage()` in an `updated...()` hook -- see
    `Services\Discover::updatedQuery()`), otherwise a search on
    page 7 would show an empty list.
- Guard: `tests/Feature/Layout/PaginationThemeTest.php` asserts the
  views exist, contain no `gray-`/`blue-` classes, use the rose
  accent, and that the paginator still navigates.
  `tests/Feature/Layout/PaginationUrlTest.php` asserts the URLs:
  the page numbers are links that carry the page, the second page
  has its own URL, and the profile keeps its tab.

### Music (SoundCloud MVP) data layer

- Schema lives in `database/migrations/2026_01_28_*.php`. Models in
  `app/Models/`: `Track`, `Like`, `Follow`, `Comment`, `Playlist`. The
  `User` model was extended (not replaced) with profile fields, a
  `username` `creating` hook, and the music-related relations.
- Counter caches (`tracks_count`, `followers_count`, `following_count`,
  `likes_count`, `comments_count`) are wired via model `created` /
  `deleted` events. Use `$child->parentRelation()->increment('column')`
  to avoid loading the parent. **Counter caches do NOT fire from
  `BelongsToMany::attach()`** — use `Model::create()` in actions to keep
  counters in sync.
- `Track::displayArtist()` never returns null: a track whose
  persona is gone (a deleted account, a fixture without one) gets
  an empty artist instead of a `TypeError` -- the method promises
  a `string`, and a page that renders the artist must not blow
  up over it.
- **The free text is trimmed on save.** `Persona`, `User` and
  `Track` have a `saving` hook that trims the name, the bio, the
  location, the title, the description and the lyrics: a trailing
  space is invisible in a form but visible in a page title
  ("Ali  | Paxianism") and in the meta description. The hook is
  the single guarantee -- every write path (the forms, the
  actions, the console) goes through it.
- Slug generation lives in `app/Concerns/GeneratesUniqueTrackSlugs`
  (mirrors `GeneratesUniqueTeamSlugs`, no soft-deletes). `User.username`
  and `Playlist.slug` use inline equivalents for now.
- Self-follow prevention is at the model layer (`Follow::creating` throws
  `LogicException`); the migration's unique constraint does not cover
  this case and SQLite CHECK constraints aren't portable.
- `Track` and `Playlist` use `slug` as the route key. `getRouteKeyName()`
  is overridden on each.
- Tests for the music data layer live in `tests/Feature/Music/`.

### The upload form (the SoundCloud-style one)

`/upload` (`App\Livewire\Tracks\Upload` +
`resources/views/livewire/tracks/upload.blade.php`) mirrors
SoundCloud's upload form:

| Section | Fields |
| --- | --- |
| the artwork + the main fields | the cover image, the audio file, the title, the **track link** (the permalink), the **main artist(s)**, the **genre**, the tags, the description, the **visibility** (public / private / scheduled) and the release date |
| Options | the eight permission switches (direct downloads, offline listening, RSS feed, embed code, app playback, comments, reveal comments, reveal insights) |
| Advanced details | buy link, record label, release title, release date, publisher, composer, ISRC, P line, "contains music", "contains explicit content" |
| Audio clip | the start / end of the 20 second preview clip |
| Licensing | "All rights reserved" + the seven Creative Commons licences |

**The columns** (migration `2026_12_07_000002_add_metadata_columns_to_tracks_table.php`):

- `artists` — a JSON array (like `tags`), read through
  `Track::artistNames()` / `Track::displayArtist()`.
- `primary_genre_id` — the FK to the `genres` catalogue. The
  pivot `genre_track` mirrors it, so "tracks in this genre" is a
  plain join.
- `purchase_url`, `label_name`, `release_title`, `release_date`,
  `publisher`, `composer`, `isrc`, `p_line`, `contains_music`,
  `is_explicit`, `license`.
- `scheduled_release_at`.
- `offline_listening`, `feedable`, `embeddable`, `api_streamable`,
  `commentable`, `reveal_comments`, `reveal_stats`.
- `clip_start_ms`, `clip_end_ms`.

`is_downloadable` already existed and is reused for "Enable direct
downloads".

**The genres live in their own table** (`genres` + `genre_track`),
seeded by `Database\Seeders\GenreSeeder` (44 genres). The tags
stay a JSON array on the model. A track's genre is a real row (it
can be filtered on and counted); a tag is a free-form keyword.

**The genre select uses `0` for "no genre"**, not an empty string:
the property is typed `int`, and an empty string would be a type
error. The same is true of `editGenreId` in the edit modal.

**The main artist may not be a SELF-REFERENCE.** The "Main
Artist(s)" field is refused when it holds "Me" / "myself" / "self"
(`App\Rules\NoSelfReference`, wired into the upload form's
`artists` and the edit modal's `editArtists`): "Me" is what an
artist types when the track is their own, and it ends up on the
card, on the track page and in the page title as the artist's
name, where it tells the visitor nothing ("Freem by Me"). An
EMPTY field falls back to the persona's name, so the artist only
has to fill it in for a collaboration.

**The switches are enforced server side**, not just hidden:

- `commentable` → `App\Livewire\Actions\PostComment` refuses the
  comment ("Comments are closed on this track") and the track page
  hides the composer.
- `embeddable` → `App\Livewire\Tracks\ShareModal` only hands out
  the embed snippet when the flag is on (the "Embed" tab disappears).

**A scheduled track is stored as PRIVATE** with a
`scheduled_release_at` stamp, so it cannot leak through the
`where('is_public', true)` queries while it waits.
`php artisan tracks:publish-scheduled` (scheduled every minute in
`routes/console.php`) flips the due ones to public.

**The permalink follows the title** until the artist edits it:
`Upload::updatedTitle()` regenerates the slug only while it still
matches the slug of the PREVIOUS title (`#[Locked]
$previousTitle` remembers it). Once the artist types a slug of
their own, the field belongs to them.

**Duplicate slugs are handled at save time, before the audio is
written.** `Upload::save()` classifies the field: a slug that is
empty or still follows the title is silently uniquified with
`Track::generateUniqueTrackSlug()` (the trait method is public
static for exactly that call) -- the suffix scheme counts the EXACT
match as 0, so the first collision gets `-1`. A hand-typed slug
that is already taken throws a `ValidationException` ("This track
link is already in use. Pick another one.") instead of being
silently rewritten -- the artist asked for a specific address. The
check runs BEFORE `store()`, so a refused upload leaves no file on
the disk.

**The track factory sets every new column explicitly.** Eloquent
does NOT read the column defaults back after an INSERT, so a track
created by `Track::factory()` would report `commentable` as `null`
(and so "closed"). The factory therefore mirrors the defaults.

Coverage: `tests/Feature/Music/TrackUploadFormTest.php`.

### The upload form reads the FILE (progress, tags, embedded cover)

Three things happen around the upload, and all three are about the
file the artist picked.

**1. The upload PROGRESS.** The form uploads its files MANUALLY
(`$wire.upload(name, file, finish, error, progress)`) -- the
progress callback is the only way to learn how far a 50 MB file
got; a `wire:model` file input tells the browser nothing. The
state lives in the bundled module
`resources/js/track-upload-form.js` (`Alpine.data('trackUploadForm')`,
registered in `app.js`):
- the COVER tile carries the progress (`upload-cover-progress`),
- the AUDIO field carries a bar (`upload-audio-progress`),
- the SAVE button is disabled while anything is in flight
  (`x-bind:disabled="uploading"`) and shows the percent -- saving
  mid-upload would commit a file that is not there yet.

Because the files no longer travel through `wire:model`, the two
inputs carry `x-on:change="pickAudio($event)"` /
`x-on:change="pickCover($event)"` instead. The scope lives in a
module because the CSP-safe Alpine build has no `URL` global
(`URL.createObjectURL`) and cannot parse an inline object with
methods.

**2. The title is filled IMMEDIATELY.** The browser tells the
server the NAME of the file it picked
(`Upload::prefillTitleFromFileName($fileName)`) and the server
fills the title (and the track link that follows it) from it -- the
rule lives in PHP, so a title the artist typed is never clobbered
and the browser does not have to mirror the slug rules. The call is
race-free: the prefill and the upload are two separate requests,
and the server only fills an EMPTY title.

**3. The TAGS of the file fill the form.**
`App\Support\AudioMetadata` reads the file with getID3
(`james-heinrich/getid3`) and returns the title, the artist, the
album, the year, the genre, the comment and the EMBEDDED COVER.
`Upload::updatedAudio()` uses them for the fields the artist left
empty; the ID3 title beats the file name, and the embedded cover
becomes the track's cover (written into Livewire's temporary
upload directory and handed back as a `TemporaryUploadedFile`, so
the preview, the validation and the storage work unchanged). A
cover the artist picked wins over the embedded one.

The reader is defensive on purpose: only the tag-bearing modules
are analyzed, a file getID3 cannot read is not an error (the form
simply stays empty), and the artwork is dropped when its MIME type
or its size is not acceptable.

**The PHP extensions getID3 wants are declared in
`composer.json`** (`ext-simplexml`, `ext-mbstring`, `ext-iconv`,
`ext-json`, `ext-libxml`, `ext-ctype`, `ext-exif`, `ext-mysqli`,
`ext-sqlite3`, `ext-xml`, `ext-zlib` -- so a missing extension
fails `composer install` loudly) and the Docker image carries them
(`docker/Dockerfile` adds `mysqli` and `dba`; the rest are already
in the base image). The Windows-only `ext-com_dotnet` and the RAR
`ext-rar` are deliberately NOT installed: the app never reads a RAR
archive and COM does not exist on Linux. `ext-dba` (getID3's
optional tag cache) is a `suggest`, not a requirement -- the app
never uses the cache.

Coverage: `tests/Feature/Music/AudioMetadataTest.php`,
`tests/Feature/Music/TrackUploadFormTest.php`,
`tests/Unit/JsModulesTest.php`.

### Music upload + processing pipeline

- **A queue worker keeps the config it STARTED with.** After a
  change to `config/` (a new disk, a new limit, ...) restart it:
  `php artisan queue:restart` (or restart `composer dev`). A worker
  that predates the `tracks` disk fails every `ProcessTrackAudio`
  job with "Disk [tracks] does not have a configured driver" -- the
  job now says so and names the fix. The `/admin/processing` page
  shows the message.

- `config/media.php` is the single source of truth for audio/cover MIME
  allow-lists, max sizes, ffmpeg/ffprobe binary paths (overridable via
  `MEDIA_FFMPEG_PATH` / `MEDIA_FFPROBE_PATH`), and waveform peak
  parameters (512 buckets, 8 kHz decode sample rate).
- `App\Rules\SupportedAudioMime` + `SupportedImageMime` inspect
  `UploadedFile::getMimeType()` (server-detected, not the filename) and
  consult `config('media.allowed_audio_mimes')` etc.
- `App\Jobs\ProcessTrackAudio` (`tries = 1`, no auto-retry): `ffprobe`
  for duration, `ffmpeg` to decode to mono 16-bit LE PCM,
  `App\Support\PeakGenerator::fromPcmBytes()` to bucket into peaks,
  writes `peaks.json` next to the audio. On failure, leaves
  `waveform_path = null` and throws — the Phase 3 track page surfaces
  a "processing failed" + manual retry.
- `App\Livewire\Tracks\Upload` is the class-based full-page Livewire
  component (uses `WithFileUploads`, `#[Layout('layouts.app')]`).
  Validates, persists the Track row, dispatches the job, redirects to
  `routes/tracks.show`. Tags are normalized (trim, drop empties, dedupe)
  to a JSON array. After each `store()` call the component runs
  `verifyFilePersisted($path, $expectedSize, $label)` to confirm the
  file actually landed on disk with the right size — `store()` returns
  a path even in edge cases (disk full, read-only FS, SAPI rejection),
  and without this check the DB row would point to nothing. On a size
  mismatch, the partial file is deleted before the exception is
  thrown so it can't masquerade as a valid upload later.
- `App\Livewire\Tracks\Show` was a stub in Phase 2; the **full
  implementation lands in Phase 3** (see "Music playback" below).

### File-loss prevention (added Oct 9 2026)

After a real incident where every uploaded audio file was manually
emptied from `storage/app/public/` outside the app, the following
defenses were put in place so a recurrence is caught immediately and
the system has no code that can wipe user files on its own:

- **`App\Livewire\Tracks\Upload::verifyFilePersisted()`** — public
  helper called from `save()` after every `store()`. Throws a
  `RuntimeException` if the file is missing on disk or if its size
  doesn't match the upload. The exception fires before `Track::create()`
  runs, so the DB is never left pointing at a missing file.
- **`php artisan tracks:check-audio`** (`App\Console\Commands\CheckAudioIntegrity`)
  walks every track, checks audio + peaks + cover on the public disk,
  and reports orphans in a table. With `--delete` (and optional
  `--force`) it cleans up orphan rows + their peaks JSON. The user's
  counter cache (`users.tracks_count`) is decremented automatically
  via `Track::boot()`'s `static::deleted` listener, and cascade FKs
  take care of likes / comments / reposts / listens.
- **`Tests\Feature\Music\UploadAuditTest`** — three defensive tests
  pinning the invariants:
  - `test_no_code_in_app_can_bulk_delete_files` greps every PHP file
    under `app/` and `database/seeders/` for `Storage::delete`,
    `deleteDirectory`, `unlink`, `File::delete`, `exec`, `system`,
    `proc_open`, and `Symfony\…\Process`. The only allowed callers
    are `app/Livewire/Actions/DeleteTrack.php`,
    `app/Livewire/Actions/UpdateProfile.php`,
    `app/Livewire/Actions/UpdatePlaylist.php` (it deletes ONLY the
    playlist's own previous banner, whose path is deterministic --
    `playlists/{playlist_id}.{ext}` -- and comes from the playlist
    row itself) and
    `app/Livewire/Communities/Actions/DeletePost.php`. Any new PR
    that adds another file-deletion path fails CI until it's been
    reviewed and added to the allow-list.
  - `test_delete_track_is_scoped_to_a_single_track` — creating five
    tracks, deleting one, asserting the other four rows + files
    are untouched.
  - `test_no_command_in_app_can_delete_files_without_explicit_path` —
    walks `app/Console/Commands/` and fails on any wildcard,
    empty-string, or disk-root delete.
- **Upload must never delete other files**: `TrackUploadTest::test_upload_does_not_delete_existing_audio_files`
  plants a file in `audio/` before the upload, then asserts it's
  still there afterwards. Regression coverage for the failure mode
  that caused the original incident.

### Music playback (Phase 3)

- `App\Http\Controllers\AudioStreamController@show` handles
  `GET /audio/{track:slug}` (route name `audio.stream`). Uses
  `response()->file()` so Symfony's `BinaryFileResponse` automatically
  handles `Range:` requests and returns `206 Partial Content` with the
  correct `Content-Range` / `Content-Length` headers. Sets
  `Accept-Ranges: bytes` and `Cache-Control: public, max-age=3600` for
  public tracks. **Private tracks return 404 to non-owners** (not 403)
  so the existence of a private slug doesn't leak.
- The audio stream route is **outside** the `auth+verified` middleware
  group: the controller enforces its own visibility rules and public
  tracks need to be streamable without a cookie (browsers, WaveSurfer.js
  prefetch). Track / upload routes stay inside the auth group.
- `App\Policies\TrackPolicy@delete` is the only policy method so far
  (owner-only). Authorized via `Gate::authorize('delete', $track)` in
  the `DeleteTrack` action.
- Volt-style actions under `App\Livewire\Actions\`:
  - `ToggleTrackLike`, `ToggleFollow` — silent no-ops for guests (return
    `null`); self-follow is silently rejected at the model layer.
  - `PostComment` — validates `body` (required, string, max:2000);
    throws `ValidationException` for guests.
  - `DeleteTrack` — `Auth::id()` + policy check; deletes audio + peaks
    + cover files **after** the row delete (no orphaned files even if
    the disk delete fails partway).
- `App\Livewire\Player\GlobalPlayer` is the sticky-bottom player mounted
  in `resources/views/layouts/app/header.blade.php` (the in-app
  layout) **and** in `resources/views/layouts/landing.blade.php` (the
  public layout) so playback survives layout transitions. It's a thin
  Livewire data layer
  (`audioUrl(int $id)`, `peaksUrl(int $id)`, `trackSummary(int $id)`) —
  the WaveSurfer.js instance is created client-side by Alpine
  `globalPlayer()` defined in
  `resources/views/livewire/player/global-player.blade.php`. Persists
  `currentTrackId` + `currentTime` in `localStorage` so playback
  survives page navigation.
- **The global player is mounted EXACTLY ONCE per page.** It used to
  be mounted twice on in-app pages (once in `layouts/app.blade.php`
  inside the `<flux:main>` slot and once in
  `layouts/app/header.blade.php`), which rendered two player bars and
  two "Up next" panels stacked on each other. The in-app layout now
  mounts it only in the header blade (outside the `<flux:main>` grid
  area — the bar is `position: fixed` and must not be a grid item).
  Regression test: `PlayQueueTest::test_the_in_app_layout_mounts_exactly_one_global_player`.
- **The queue panel ("Up next")** lives in the same Blade file as the
  player bar (`resources/views/livewire/player/global-player.blade.php`).
  - The panel is rendered by the SERVER (it is inside the Livewire
    component), but "which track is playing" is CLIENT-side state (the
    player is an Alpine instance). So the panel asks the Alpine
    player: `isCurrent(trackId)`, `isQueued(trackId)` and
    `formatDuration(ms)` (all in `resources/js/player/global-player.js`).
  - The current row is highlighted with `x-bind:class` +
    `x-bind:aria-current`, labelled "Now playing" and gets the
    three-bar equalizer (`.equalizer-bar`, keyframes in
    `resources/css/app.css`, honours `prefers-reduced-motion`).
  - **The rows can be re-ordered by DRAG AND DROP.** The row is
    the drag source (`draggable="true"`, `onQueueDragStart` /
    `onQueueDragOver` / `onQueueDrop` / `onQueueDragEnd` in
    `resources/js/player/global-player.js`), the pointer's half of
    the row under it decides whether the item lands BEFORE or
    AFTER it (a rose line marks the spot), and the drop sends the
    whole new order to the server
    (`GlobalPlayer::reorderQueue(array $order)` ->
    `PlayQueue::reorder()` -> `ReorderQueue::reorder()`), which
    persists it and re-renders the list. **The list is rendered by
    the server**, so a drop does not move a row on its own -- the
    rows move with the server's answer.
    - The order is sent as the WHOLE list of queue item ids
      (not "move to position N"): a single index would have to
      agree with the client's idea of the positions, and the two
      drift apart as soon as one of them is stale.
    - The ids are untrusted input: they are cast to integers and
      the action layer only ever touches the CALLER's own rows (a
      guest's queue lives in their session, where the queue item id
      IS the track id).
    - `ReorderQueue::reorder()` moves every row out of the way
      first (the `position` column is unique per user) and then
      puts them back, so the sequence stays dense (1..N) and the
      player's `currentIndex` math keeps working.
    - Native HTML5 drag and drop does not work on touch screens --
      the up / down chevrons are the fallback there.
  - **The play button sits ON the cover**, not on the row: pressing
    the row's title does NOT play anything. When the row IS the
    track that is playing, the button turns into a pause button
    and pauses (and resumes) the music instead of starting the
    track over (`onQueueItemPlay(trackId)` in the player,
    `togglePlay()` for the current track, `$wire.call('playFromQueue',
    trackId)` for another one -- a SCALAR id, not an array).
  - **The row's actions are ALWAYS visible**: "move up", "move
    down" and "remove from the queue" sit in the row as three
    CIRCLES (`rounded-full` + a hairline border). They used to
    fade in on hover (`opacity-0 group-hover:opacity-100`), so
    they were invisible until the pointer happened to be on the
    row -- and never visible at all on a touch screen. A control
    the user cannot see is a control they do not know about (the
    same reasoning as the progress bar's handle).
  - **The list items carry a margin** (`mx-2 my-1`). The list is a
    scroll container (`overflow-y-auto` makes the horizontal
    overflow `auto` too), so an item that sits flush against the
    container's edge has its **ring clipped** -- the current item's
    rose border used to lose its left edge. The margin moves the
    items away from the clip edge; the ring is drawn OUTSIDE the
    element's box, so it needs room there.
  - **The panel STAYS OPEN when a track is picked.** Clicking a
    row starts the track but does not close the panel -- the
    user usually wants to keep rearranging the queue or pick
    another track, and they close it themselves (the X, the
    backdrop or Escape). So `playFromQueue()` must NOT set
    `showQueue = false`; the "now playing" marker simply moves
    to the row they clicked (the highlight is bound to the
    player's Alpine state, so it follows along).
  - When the playing track is NOT in the queue (the queue was cleared
    while the track kept playing), a separate strip at the top of the
    panel says what is playing (`x-show="currentTrack && ! isQueued(currentTrack.id)"`).
  - **Alpine expressions on optional state must use optional
    chaining** (`currentTrack?.title`). A bare `currentTrack.title`
    throws when nothing is playing, and the error shows up in the
    console on every page load.
  - **Shuffle and repeat** are playback PREFERENCES, so they live
    in the Alpine player (and in `localStorage`, so they survive
    navigation and a reload) -- the server only owns the queue
    itself:
    - `shuffle` (bool): the next track is picked at random from
      the queue instead of walking it in order.
    - `repeat` (`'off' | 'all' | 'one'`): `off` stops at the end
      of the queue, `all` wraps around, `one` replays the track
      that just finished.
    - The buttons live in ONE shared Blade component,
      `resources/views/components/player-mode-buttons.blade.php`,
      and are rendered in TWO places:
      `<x-player-mode-buttons />` at the END of the player bar
      (right next to the Queue button) and
      `<x-player-mode-buttons context="panel" />` in the header
      of the queue panel (next to "Clear"). Both render inside
      the player's `x-data` scope, so they read and write the
      same state -- toggling one updates the other.
      `data-test` markers: `global-player-shuffle` /
      `global-player-repeat` (bar) and `queue-panel-shuffle` /
      `queue-panel-repeat` (panel).
    - The next track is picked through ONE helper
      (`_nextInQueue()`), so the "next" button and the
      auto-advance on `finish` behave identically.
  - **`refreshQueue()` returns nothing** -- it fills the Livewire
    property. Assigning the return value of the call (null) to
    the local mirror WIPED the queue right before the
    auto-advance looked at it, so the player never advanced on
    its own. The refreshed queue is read back from
    `$wire.queue` instead.
  - Durations are formatted by the server (`durationLabel()`,
    `queueDurationLabel()` on the component); the JS
    `formatDuration()` mirrors it for the client-rendered strip.
- Track page preview strip is also Alpine + WaveSurfer.js, but uses
  `peaks: [payload.peaks]` + `interact: false` (read-only), fetching
  the JSON from `Track::peaksUrl()` (the streamed `audio.peaks`
  route -- the peaks live on the private `tracks` disk, so a
  public-disk URL 404s).
- `resources/js/app.js` imports `wavesurfer.js` and assigns it to
  `window.WaveSurfer` so the inline Blade Alpine data components can
  use it without a separate Vite entry. Keep it lean — WaveSurfer is the
  only client-side audio dependency.
- Visibility rule is enforced in **both** the controller (404 for
  private tracks to non-owners) and `Tracks\Show::mount()` (same).

### Tracks that are still being processed

A track row is created the moment the upload finishes; the
`ProcessTrackAudio` job fills in `duration_ms` and `waveform_path`
once ffmpeg has read the audio. Until then the track has **no
waveform**, so its card renders an empty waveform -- it looks
broken.

**The `processed` global scope hides those tracks from every feed:**

```php
// App\Models\Track::boot()
static::addGlobalScope('processed', function (Builder $query): void {
    $query->whereNotNull('waveform_path');
});
```

The counterpart is `Track::processing()` -- it drops the scope and
keeps the tracks without a waveform:

```php
Track::processing()->latest('created_at')->paginate();
```

**The places that legitimately need a processing track opt out
explicitly** (`withoutGlobalScope('processed')`):

| Where | Why |
| --- | --- |
| `Track::resolveRouteBindingQuery()` | the track page must resolve the track the owner was just redirected to |
| `Tracks\Show::mount()` | only the OWNER may see a processing track (404 for everybody else) |
| `AudioStreamController::canAccess()` | the audio file is on disk before the waveform is -- the owner may play it |
| `EmbedController` | same rule as the track page |
| `ProcessTrackAudio` (the job) | the job is what makes the track ready |
| `CheckAudioIntegrity`, `MigrateAudioToPrivateDisk`, `PublishScheduledTracks` | maintenance commands that walk every track |
| `Admin\Dashboard` | the overview counts the whole catalogue |
| `Support\TrackUrl` | the notifications link to a track page |
| the play queue (`PlayQueue`, `GlobalPlayer`) | a track that was queued while it was visible stays in the queue |

**`resolveRouteBindingQuery()` is the right hook, NOT
`resolveRouteBinding()`.** Laravel resolves a route parameter
either directly (`Track::resolveRouteBinding()`) or as a SCOPED
CHILD of the owner (`$user->resolveChildRouteBinding('track', ...)`
-- which is what `/u/{username}/track/{slug}` uses), and the child
path goes through `resolveRouteBindingQuery()` on the RELATED
model. Overriding only `resolveRouteBinding()` leaves the scoped
path applying the global scope, and the owner's own track page
404s right after the upload.

**The two pages that show the hidden tracks:**

- `/library/processing` (`App\Livewire\Library\Processing`) --
  the signed-in user's own processing tracks. The entry lives in
  the account menu (the top-right dropdown,
  `App\Livewire\Header\OverflowMenu`).
- `/admin/processing` (`App\Livewire\Admin\ProcessingTracks`) --
  EVERY processing track, with the diagnostics an administrator
  needs: how long it has been waiting, whether the audio file is
  still on disk ("on disk" / "missing"), and the status
  ("Failed" + the exception message from the `failed_jobs` table,
  "In the queue" when the job is still in the `jobs` table, or
  "Not queued" when it is stuck).

Both pages are read-only: the retry lives on the track's own page,
where the owner can press "Retry processing".

**The factory's default is a PROCESSED track** (the waveform path
is set). A track that is still processing has to be asked for
explicitly:

```php
Track::factory()->processing();   // no waveform yet
```

Coverage: `tests/Feature/Music/ProcessingTracksTest.php`.

### The article editor's "Insert image" button

- The button uploads an image into the **body** of the article, at
  the cursor position. It used to be wired to `coverImage`, so
  picking a file silently replaced the article's cover and
  inserted NOTHING into the body -- the button did nothing the
  user could see.
- The flow: the file input calls the Alpine `onImagePick()` (which
  remembers the caret) -> `$wire.upload('bodyImage', file, ...)` ->
  the server stores the file on the public disk under
  `article-images/` in `updatedBodyImage()` and puts the URL in
  `uploadedImageUrl` -> the client calls `insertImage($caret)`,
  which splices `![alt](url)` into the markdown and answers with
  the new caret position.
- The alt text is the file name without its extension.
- The image is validated by the server-detected MIME
  (`SupportedImageMime`) and the size cap of
  `config('media.cover.max_bytes')`; a refused file is dropped
  from the property so the hook does not run again.
- `insertImage()` used to append the snippet at the END of the body
  and join it with a LITERAL `\n\n` (a single-quoted string), so
  the body ended up with two backslashes in it.
- Coverage: `tests/Feature/Music/ArticleTest.php`.

### Blocking a persona (moderation)

- **A block is a decision about the PUBLIC IDENTITY, not the
  account.** `personas.blocked_at` (nullable timestamp, indexed,
  migration `2026_12_12_000001_add_blocked_at_to_personas_table`)
  marks it. Nothing is deleted: the persona's rows, content and
  memberships stay, its managers keep full access (the manage page
  shows a `personas-manage-blocked-notice`), and lifting the block
  (`SetPersonaBlocked` with `block = false`) restores everything.
- **There is NO global scope on `Persona`** -- deliberately. A scope
  would null-crash every view that reads `$post->persona->slug` on
  an eagerly loaded relation. The visibility rule lives in
  `Persona::visibleTo(?User $viewer)`: a blocked persona is visible
  to its MANAGERS and to `moderate-content` holders, to nobody
  else.
- **The global scope lives on `Track`** (`persona_not_blocked`,
  registered in `Track::boot()` next to `processed`):
  `whereHas('persona', fn ($q) => $q->whereNull('blocked_at'))`.
  A blocked persona's public tracks therefore vanish from every
  feed, the track page (`Tracks\Show::mount`), the audio stream
  (`AudioStreamController::canAccess`) and the embed
  (`EmbedController`) -- 404 for the public, still reachable for the
  managers ( Profiles\Show::mount and the manager branches drop the
  scope ) and a moderator.
- **The places that legitimately need a blocked persona's track
  opt out explicitly**
  (`withoutGlobalScope('persona_not_blocked')`, usually together
  with `withoutGlobalScope('processed')`) -- same shape as the
  `processed` opt-out table above: the processing job, the
  maintenance commands, `StorageQuota`, `Support\TrackUrl`, the
  play queue, `GlobalPlayer`, the admin dashboard, and the
  NOTIFICATION hooks of `Like` / `Comment` / `Repost`
  (`static::created` fetch the track with BOTH scopes dropped -- a
  `$like->track` dereference through the scoped relation returns
  null for a blocked persona's track and used to crash the
  notification).
- **Counter caches are updated with scope-free updates.**
  `$like->track()->increment('likes_count')` silently updates ZERO
  rows when the track is hidden by a global scope (a relation query
  applies them). `Like` / `Comment` now use
  `Track::withoutGlobalScopes()->whereKey($id)->increment(...)`;
  `Repost` already fetched unscoped.
- **Other enforcement points:**
  - the persona's PLAYLIST and ARTICLE pages 404 like the profile
    (`Playlists\Show::mount` / `Articles\Show::mount` via
    `visibleTo()`),
  - search (personas AND tracks), the mention autocomplete and the
    sitemap forget the persona (`Sitemap::personaQuery()` and
    friends filter `whereNull('blocked_at')`),
  - `ToggleFollow` refuses a blocked TARGET (un-following still
    works -- an old follower can always leave),
  - a guest's play queue drops the persona's tracks (the queue rows
    filter through `Track::isVisibleTo()`),
  - community posts by a blocked persona render the persona NAME as
    PLAIN TEXT (no link -- the profile page 404s, so linking it
    would point at a dead page; same rule as the admin page).
- **Unblocking is fully reversible**; the admin personas page is
  where a block is lifted.
- Coverage: `tests/Feature/Admin/PersonasAdminTest.php`,
  `tests/Feature/Music/PersonaBlockingTest.php`.

### The personas (the public identities of an account)

- An ACCOUNT owns one or more **personas** (public identities).
  Every account has exactly one **default persona**, created with
  the account (`CreateNewUser` -> `CreatePersona`); the persona
  URLs are `/p/{persona:slug}` and the profile pages are scoped
  to a persona, not to the account.
- **The `manage-personas` permission** (`App\Enums\UserPermission`)
  gates the management of the public identities. It is held by the
  `artist`, `admin` and `super_admin` roles.
  - `Personas\Index::canManagePersonas()` -- the permission AND
    the allowance (the limit below). Without it the "New persona"
    button and the create modal are not rendered and
    `openCreateModal()` / `save()` refuse the request
    (`AuthorizationException`, "You are not allowed to manage
    personas.").
  - `Personas\Manage::canEditProfile()` -- the persona role must
    allow it AND the account must hold the permission. The team,
    the ownership transfer and the delete stay open to the
    managers of the persona.
- **The persona limit** -- `users.personas_limit` (unsigned
  integer, default **5**, `0` = unlimited; the same convention as
  `storage_limit_seconds`). The limit counts the personas the
  account **OWNS** (a `persona_members` row with the role `owner`
  and the status `active`), not the ones it merely manages.
  - `User::personaLimit()`, `ownedPersonasCount()`,
    `personasRemaining()` (`PHP_INT_MAX` when unlimited),
    `canCreatePersona()`.
  - The check lives in `App\Actions\Personas\CreatePersona`
    (inside the transaction -- the only place a persona comes into
    existence) and throws a `ValidationException` ("You have
    reached the limit of :count personas.").
  - The personas index shows the allowance: "You can create N more
    personas (of M in total)" (`personas-allowance`).
- **The DEFAULT banner of a new profile** -- a persona created
  through `CreatePersona` (registration AND the manage page) starts
  with `banner_path = Persona::DEFAULT_BANNER_PATH`
  (`banners/default.jpg`), so a fresh profile shows the BANNER hero
  instead of an empty stacked one. The image ships with the repo
  (`resources/images/default-profile-banner.jpg`) and the migration
  `2026_12_16_000001_add_default_persona_banner` places it on the
  public disk (idempotent; `down()` deliberately empty).
  - **The path is RESERVED** -- uploads live at
    `banners/{persona_id}.{ext}`, so nothing can collide with it.
  - **The shared file must never be deleted by a persona's own
    action**: `App\Livewire\Actions\UpdatePersona` guards its
    deletions (`deleteOwnedBannerFile()`) -- replacing or removing
    a banner that IS the default removes nothing, or the first
    persona to upload its own banner would strip the default off
    every other new profile.
  - **`banner_path = NULL` is an explicit "no banner" now** --
    removing the banner nulls the column and the profile falls back
    to the stacked hero, like every legacy profile. The
    `UserFactory` creates default personas through `CreatePersona`
    (faithful to registration), so tests that need the no-banner
    state spell it out
    (`forceFill(['banner_path' => null])->save()` -- see
    `ProfileShowTest`).
  - The `PersonaFactory` creates personas DIRECTLY (not through the
    action) with `banner_path => null` -- fixtures stay "no banner"
    unless asked otherwise.
  - Coverage:
    `tests/Feature/Personas/DefaultPersonaBannerTest.php`.
- **The persona factory gives every persona exactly ONE owner.**
  `Persona::factory()->forUser($user)` makes THAT account the owner
  (a `persona_members` row with the role `owner`, the status
  `active`, a `persona_ownership_history` entry and -- with
  `makeDefault: true` -- the account's default-persona pointer).
  `managedBy($user, $role)` does the same for the owner role and
  creates a plain membership for every other role (a MANAGER is not
  an owner -- the persona keeps the automatic owner).
  - The `configure()` hook creates a FRESH random owner only when
    the persona has no `created_by` yet, so a bare
    `Persona::factory()->create()` still has an owner.
  - **The owner is expressed through the model's state**, never
    through a property on the factory:
    `state(['created_by' => $user->id])`. Laravel's
    `Factory::state()` and `Factory::afterCreating()` both return a
    NEW instance, so a custom property assigned before
    `afterCreating()` never reaches the instance that creates the
    persona -- the state does.
  - Why it matters: `User::activePersona()` validates the session's
    persona id against the personas the account actually OWNS. A
    persona the factory handed to a stranger account is invisible to
    the account that asked for it, so the "acting as" persona
    silently fell back to the default one (the symptom was a header
    link that pointed at the wrong profile).
  - Coverage: `tests/Feature/Personas/PersonaFactoryTest.php`.
- **The profile sections** -- a persona can switch its profile
  tabs (sections) off. `personas.hidden_sections` holds the
  **HIDDEN** slugs (a section added later is visible by default;
  unknown slugs are ignored).
  - `App\Support\ProfileSections` is the single source of truth
    for the list (`popular-tracks`, `tracks`, `albums`, `sets`,
    `articles`, `events`, `reposts`); `Profiles\Show::TABS` owns
    the routing and a test pins that the two agree.
  - `Profiles\Show::visibleTabs()` filters the tabs,
    `activeTab()` falls back to the first visible section when the
    requested one is hidden, and the page shows the
    `profile-no-sections` empty state when nothing is visible.
    The landing tab "All" mirrors the **tracks** section.
  - The sections are edited from two places: the persona manage
    page (`personas-manage-sections`) and a new "Profile sections"
    tab on the account's profile settings page (it edits the
    **default persona**). Both share the
    `<x-profile-sections-editor>` component.
- **The profile's own TRACK search** -- a search box IN the
  profile header (`<x-profile-track-search>`, rendered in BOTH
  heroes -- they are always in the markup and only one is visible;
  the same shape as the "Add event" button), on every tab.
  - It searches ONLY the persona whose profile is open -- never
    the rest of the site -- and it narrows the SAME
    visibility-filtered query the tabs already run
    (`ownTracks()` / `popularTracks()` take the same `$isManager`
    flag), so a guest can never conjure a private track into the
    results by typing its title.
  - It filters the three track tabs (All / Popular tracks /
    Tracks); typed on any other tab, `updatedTrackSearch()`
    REDIRECTS to the Tracks tab with the term (`navigate: true`)
    -- the box is on every tab, so it must never sit there doing
    nothing. CLEARING the box (or a whitespace-only term) leaves
    the visitor where they are.
  - The term travels in the URL (`?q=...`, `#[Url(as: 'q')]`),
    so a filtered list can be reloaded and shared like a
    paginated one; a new term resets the page (`resetPage()`).
  - The clear button renders only while a term is active (server
    side -- no Alpine state, nothing for the CSP-safe build to
    trip over).
  - A search that matches nothing says so
    (`profile-tracks-search-empty`) -- for the owner too; the
    button-only empty state is for a list that is genuinely
    empty.
  - Coverage:
    `tests/Feature/Music/ProfileTrackSearchTest.php`.

### The personas in the admin panel

- `/admin/personas` mirrors `/admin/users`: a search, a type
  filter, a status filter and the block / unblock button.
- **The "Owner" cell is a BUTTON**, not a link: it opens the
  **team modal** (`admin-persona-members-modal`) with EVERY
  account that is associated with the persona and the role it
  holds there (`admin-persona-member-row`, `admin-persona-member-role`).
  Every account in the modal links to the user admin page,
  filtered to it: `route('admin.users', ['q' => $username])`
  (`admin-persona-member-link`).
  - The component side: `openMembers(int $personaId)`,
    `closeMembers()` and the `membersPersona` computed property
    (`App\Livewire\Admin\Personas`). The persona id is
    `#[Locked]`.
- **An account can be put on a persona's team** with a role
  ("Assign" per row, `admin-persona-assign`): the action is
  `App\Livewire\Admin\Actions\AssignPersonaMember` (it needs
  `manage-users`). Granting the `owner` role **moves the
  ownership**: the previous owner steps down to `admin` and the
  trail gets a `persona_ownership_history` row.
  - The account list in the assign modal is only filled once the
    administrator typed a search -- the modal never offers every
    account of the platform.
- **An account can be created from the panel** ("Create user",
  `admin-create-user-button`): the action is
  `App\Livewire\Admin\Actions\CreateUserAccount` (it needs
  `manage-users`; handing out roles needs `assign-roles`; only a
  super admin may create a super admin). It creates the account,
  the personal team, the default persona and the roles in one
  transaction, and the admin chooses whether the address is
  already verified.

### The albums and playlists on the profile

- The rows of the profile's **Albums** and **Playlists** tabs are
  rendered by ONE component,
  `resources/views/components/profile-playlist-row.blade.php`
  (an album IS a playlist row -- only the wording differs).
  - The row shows the **cover** (the playlist's `banner_path`
    through `StorageUrl::public()`; a placeholder when there is
    none), the title and the meta line.
  - The row carries the two actions: **Copy link** (client side,
    through the shared `window.copyToClipboard()` helper) and
    **Edit** (the managers only -- it points at the editor on the
    playlist's own page).
  - The link to the page wraps the cover and the title; the
    actions sit NEXT to it (a button inside a link is not valid
    HTML).
- **A PRIVATE playlist hides from the tabs for a visitor.**
  `Profiles\Show::ownedPlaylists()` / `ownedAlbums()` take the
  same `$isManager` flag as the track tabs and filter
  `is_public = true` for everybody who does not manage the
  persona -- the row renders the title and the cover, so listing
  a private row would leak exactly what it asks to hide, and its
  page 404s for a non-manager anyway. The tab COUNTS
  (`aboutCounts`) always counted public rows only -- without the
  filter the tab said "Playlists 2" and listed three.
- **A private playlist's page is a 404, never a blank page.**
  `Playlists\Show::mount()` asks `PlaylistPolicy::view` and
  aborts 404 for a guest and for another user (a private album
  under `albums.show` too). The flat `/playlists/{slug}` URL
  redirects to the persona-namespaced one, whose mount answers
  the same 404. Only public playlists are indexed and sitemapped.
- The **edit modal** (`<x-playlist-editor-modal>`) shows the
  current cover next to its heading (`{testPrefix}-cover`), so the
  editor shows what the page will look like.

### The events (the artist's calendar)

- An artist announces their dates from their own profile: the
  **"Add event"** button next to "Write article" opens a Flux
  modal, and the list lives in the profile's **"Events" tab**
  (`/u/{user:username}/events`).
- The schema is the `events` table
  (`database/migrations/2026_12_09_000001_create_events_table.php`):
  `title`, `venue`, `city`, `country`, `starts_at`, `ends_at`,
  `description`, `ticket_url`, `is_public`. The model is
  `App\Models\Event` (with the `upcoming` / `past` scopes and
  the `locationLabel()` / `startsAtLabel()` helpers).
- **The event always belongs to the SIGNED-IN user.** The
  `CreateEvent` action takes no `user_id` at all -- there is
  nothing to tamper with. The component's `openEventModal()` /
  `saveEvent()` are owner-only ✓ (a hand-crafted Livewire call
  from another account is a no-op ✓).
- **The dates are plain strings** in the `Y-m-d\TH:i` shape a
  `datetime-local` input posts ✓; the action parses them ✓.
  The "cannot end before it starts" rule is a cross-field check
  in the component's `eventRules()` ✓ (so the error lands on
  the `eventEndsAt` field ✓) and is checked again in the action
  as a defence in depth ✓.
- **A private event is never listed** -- the tab only shows the
  public ones ✓ (`is_public = true` ✓).
- The tab shows the **upcoming** events first, then the **past**
  ones (newest first) ✓ under a "Past events" heading ✓.
- The "Add event" button is rendered in **BOTH** profile heroes
  (the banner one and the stacked one ✓) -- they are always in
  the markup ✓, and only one of them is visible at a time ✓.
- **Flux field gotcha:** a `<flux:field>` is a CSS GRID ✓, so a
  grid cell that STRETCHES (the default ✓) pushes the shorter
  cell's label down ✓. The date row therefore carries
  `items-start` ✓ -- without it the "Starts" and "Ends" labels
  do not line up as soon as one of them shows an error ✓.
- **The event modal does NOT scroll its contents.** The form is
  taller than a laptop screen, and a native `<dialog>` caps itself
  at the height of the viewport -- the fields would scroll INSIDE
  the panel. The modal therefore carries Flux's `scroll="body"`:
  the panel grows with its content (`clientHeight` ==
  `scrollHeight`) and the full-screen overlay behind it scrolls
  instead.
  - The dismiss behaviour survives the switch: Flux's click-outside
    handler measures the click against
    `[data-flux-modal-content]` (the panel), not against the
    overlay, so a click next to the card still closes the modal ✓.
  - Coverage: `ProfileEventsTest::test_the_modal_panel_grows_instead_of_scrolling_its_contents`
    (the panel's `<dialog>` carries `data-flux-modal-overflow`).
- **An event row can be EDITED.** The owner sees an "Edit"
  button on every row (upcoming and past ✓); it opens the SAME
  modal, pre-filled with the event's current values ✓, and the
  heading and the submit button switch to "Edit event" /
  "Save changes" ✓. The modal is in two modes: `editingEventId`
  is NULL for a new event ✓ and holds the id for an edit ✓.
  - The mutation lives in `App\Livewire\Actions\UpdateEvent` ✓,
    which **checks the ownership itself** ✓ (`Auth::id()` must
    be the event's owner ✓) -- a hand-crafted Livewire call
    that names somebody else's event changes nothing ✓.
  - The field handling both actions share (the title trim, the
    date parsing, the "cannot end before it starts" check and
    the empty-string-to-NULL cleanup ✓) lives in the
    `App\Concerns\NormalizesEventAttributes` trait ✓.
- **There are THREE "Add event" buttons** for an owner: one in
  each profile hero (`profile-add-event-button` ✓), one ABOVE
  the event list (`profile-events-add-button` ✓) and one in the
  empty state (`profile-events-empty-add` ✓). All three open
  the same modal. The list button and the empty-state button
  are plain `<button>` elements (NOT text links ✓) -- an owner
  must be able to spot them without reading the page ✓.
- `data-test` markers: `profile-add-event-button`,
  `profile-events-add-button`,
  `profile-event-modal`, `profile-event-title-input`,
  `profile-event-starts-at`, `profile-event-ends-at`,
  `profile-event-venue`, `profile-event-city`,
  `profile-event-country`, `profile-event-ticket-url`,
  `profile-event-description`, `profile-event-is-public`,
  `profile-event-save`, `profile-event-cancel`,
  `profile-event-edit`,
  `profile-events-empty`, `profile-events-upcoming`,
  `profile-events-past`, `profile-event-row`,
  `profile-event-title`, `profile-event-date`,
  `profile-event-location`, `profile-event-tickets`.
- Coverage: `tests/Feature/Music/ProfileEventsTest.php`.

### The extra links of an event

- An event carries the **tickets** in their own column
  (`ticket_url`) and any number of **extra links** in the
  `links` JSON column (migration
  `database/migrations/2026_12_21_000001_add_links_to_events_table.php`):
  a list of `{"label": "The venue", "url": "https://..."}` pairs.
  The column is NULLABLE and an empty list is stored as NULL ✓.
- The artist adds them with the **"+" button** of the event
  modal (`profile-event-link-add` ✓): `addEventLink()` appends an
  empty row to the component's public `eventLinks` array ✓,
  `removeEventLink($index)` removes one ✓ (the index is checked
  against the current list ✓ -- it comes from the browser ✓).
  The rows are bound with `wire:model="eventLinks.{index}.label"`
  ✓ and `...url` ✓.
- **The rows are cleaned again in the action.** The component's
  rules (`eventLinks.*.url` => `url:http,https` ✓) are the first
  line ✓; `NormalizesEventAttributes::normaliseEventLinks()` is
  the second ✓: it drops the rows without a url (an empty row the
  artist started is not an error ✓), trims and caps the label (60
  characters ✓) and **refuses a url that is not http(s)** ✓ (the
  links end up in an `href`, so a `javascript:` url has no place
  there ✓ -- the action throws a `ValidationException` ✓).
  At most `Event::MAX_LINKS` (10 ✓) links are kept.
- The rows are shown on the event row of the profile's Events tab
  as small pills (`<x-event-link />` ✓, `profile-event-link` ✓) --
  the tickets keep their own pill (`profile-event-tickets` ✓).
  `Event::linkRows()` returns the tickets first, then the extra
  ones ✓; `Event::extraLinkRows()` returns the extra ones alone ✓.
- Coverage: `tests/Feature/Music/EventLinksTest.php`.

### The followers hear about an announced event

- **The notification is `App\Notifications\EventAnnounced`** (the
  type is `event_announced` ✓) and it is sent from the **Event
  model's `created` hook** ✓ (the same place the likes, the
  comments and the reposts notify from ✓) -- so it fires for every
  announcement, whatever wrote the row ✓.
- **A follower is a PERSONA**, so the notification lands in the
  bell of the accounts that manage the personas following the
  announcer ✓. `Persona::notifyFollowers()` walks the followers,
  then their active members, and notifies them ✓.
- **Two groups never hear about it:**
  - the accounts that manage the **announcing persona** (the
    artist knows about their own event ✓),
  - the accounts that manage the **actor's persona** (they are the
    ones who posted it ✓).
- **A private event notifies nobody** ✓ -- a private event is a
  reminder for its owner, not an announcement ✓.
- The text lives in the shared
  `resources/views/components/notification-text.blade.php` ✓ (the
  new `event_announced` case ✓): the persona's name (a link to
  `/p/{slug}` ✓), the event's title, the date ✓ and a link to the
  persona's Events tab ✓ (`/p/{slug}/events` ✓).
- Coverage: `tests/Feature/Music/EventAnnouncementNotificationsTest.php`.

### The articles are a PROFILE TAB

- The articles list lives INSIDE the profile: the "Articles" tab
  (`/u/{user:username}/articles`) renders the `Articles\Index`
  component under the profile header. There is **no separate
  route** for the list any more -- the profile route's `{tab?}`
  segment takes `articles` (`where('tab', '...|articles|...')`)
  and the old URL keeps working (it now renders the profile with
  the tab open).
- The component is mounted with `:show-header="false"` -- the
  profile header already says whose page this is, so the list's
  own "X's articles" title would be a duplicate. The "Write
  article" button lives in the PROFILE header ✓.
- The list still merges the user's authored articles with the
  ones they reposted, with its own filter pills
  (all / originals / reposts) and its own pagination.
- `route('articles.index')` is **gone** -- the filter pills link
  to `route('profile.show', ['user' => ..., 'tab' => 'articles',
  'filter' => ...])` ✓.
- **AN ARTICLE MAY BE ABOUT ANY TRACK.** The pinned track is a
  REFERENCE, not a possession: an article is a piece of writing
  ABOUT a song, so anybody may write about any track on the site.
  - The editor's picker (`App\Livewire\Articles\Editor::
    trackResults()`) offers the PUBLIC tracks of the WHOLE site,
    filtered by a search term (`trackSearch`) -- it used to offer
    the acting persona's own tracks in a `<select>`, which cannot
    carry a catalogue.
  - The `?track={id}` deep link (`/articles/new?track=42`, the
    track page's sidebar button) pre-pins the track when the
    writer may **SEE** it (`Gate::allows('view')`), not when they
    may UPDATE it.
  - A PRIVATE track of somebody else is refused everywhere: the
    article's page renders the pinned track's title, so it would
    leak (`pinTrack()` and `save()` both check it).
- The track page's sidebar "Articles" block carries a **"Write an
  article about this track"** button for a signed-in account
  (`data-test="track-sidebar-write-article"`).
- Coverage: `tests/Feature/Music/ArticleTest.php`,
  `tests/Feature/Music/ArticleTrackReferenceTest.php`.

### The services (what a persona offers)

- A persona can list SERVICES -- "mixing & mastering", "session
  guitar", "custom beat production" -- with a rich-text body and
  a location. The listing lives in the profile's **Services tab**
  (`/p/{persona:slug}/services`, rendered by the nested
  `Services\PersonaIndex` with `:show-header="false"`), and
  there is a **directory** at `/services`
  (`Services\Discover`) with its own services-only search
  (Typesense + the database fallback through
  `SearchEngine::services()`).
- **THE READ VIEW IS IN THE PROFILE.** The service page
  (`services.show`, `/p/{persona:slug}/services/{service:slug}`)
  renders **`Profiles\Show`** with the service bound -- the same
  component as every profile page -- so the page carries the
  profile header and the tab bar with the SERVICES tab
  highlighted, and the tab content swaps the listing for the
  service's read view (`@include('livewire.services.show')`).
  The route is declared BEFORE the profile `{tab?}` route so the
  literal `services` segment wins. `Profiles\Show::mount()` owns
  BOTH guards: the service must belong to the persona in the URL
  (a smuggled slug is a 404) and `ServicePolicy::view` decides
  draft/blocked visibility. `Services\Show` is GONE -- there is
  no standalone service component.
- **The body is Tiptap** (`@tiptap/core` + `starter-kit` +
  `image-plus`, all v3). The toolbar is a **bubble menu** that
  floats over the SELECTED text -- no permanent bar
  (`resources/js/service-editor.js`, `@tiptap/extension-bubble-menu`
  bound to `x-ref="toolbar"`). Three properties of that wiring
  matter:
  - **The editor lives in a CLOSURE, not on the Alpine data
    object.** ProseMirror breaks under Alpine's reactive proxy
    ("Applying a mismatched transaction") -- the
    `Alpine.data('serviceEditor', ...)` factory holds
    `let editor = null` in its scope and the methods reach it
    from there. Only plain booleans are reactive state.
  - **The toolbar's active states are MIRRORED into reactive
    booleans** (`activeBold`, `activeH2`, ...) that an
    `editor.on('transaction')` handler keeps true -- Alpine's
    `:class` bindings cannot see the closure editor, so they read
    the mirrors (`:class="{ 'bg-rose-50 ...': activeBold }"`).
  - **The editor host AND the toolbar sit inside ONE
    `<div wire:ignore>` wrapper.** The bubble plugin MOVES the
    toolbar into `view.dom.parentElement` on every show, and
    Livewire's morph would duplicate it; the wrapper keeps the
    whole subtree off the morph. `init()` guards with
    `host.dataset.tiptapReady` because the wrapper never re-inits.
  The toolbar is detached from the DOM when the selection
  collapses and re-appended on the next one (the plugin's
  `hide()` calls `element.remove()`) -- that is by design.
  The body syncs into Livewire's `bodyHtml` DEBOUNCED (300 ms,
  deferred -- it travels with the next request, not one per
  keystroke). The **media manager inserts through Tiptap**:
  `insertContentAt(selection.to, { type: 'imagePlus', attrs: { src } })`
  -- AFTER the selection, so the selected text stays.
  The **`tiptap-image-plus`** extension adds resize dots + an
  alignment popover and serializes `width`/`alignment` onto the
  `<img>`; its popover icons load from `fonts.gstatic.com`
  (already inside the CSP's `img-src`). The content styles
  (headings, lists, quote, code, rose links, the
  `p.is-editor-empty` placeholder) live under
  `.service-editor-host .tiptap` in `resources/css/app.css`, in
  both appearances.
- **The document is sanitized at SAVE time**, not at render:
  `Service::boot()`'s `saving` hook runs `App\Support\HtmlSanitizer`
  (an allowlist DOM sanitizer -- Tiptap's full output vocabulary
  is allowed, including `strong`, `em`, `u`, `s`, `blockquote`,
  `pre`/`code` and the image's `width`/`alignment` attributes)
  and derives `body_text` for the search index and the excerpts.
  The editor is a UI, never a security boundary -- the read view
  may `{!! !!}` echo.
- **The columns** (`services` table):
  `title`, `slug` (global unique, first collision gets `-1`),
  `summary`, **`location`** (nullable string -- "Remote",
  "Berlin"; blank is stored as NULL by the `saving` hook),
  `body_html`, `body_text`, `is_public`.
- **The location travels everywhere**: the editor's "Location"
  input (map-pin icon, `service-editor-location-input`), the
  card's meta row (`service-card-location`), the read view's
  byline (`service-show-location`), the searchable array and the
  Scout schema (`query_by` includes `location`), and the
  database-fallback LIKE.
- **Authorship is the ACTING persona**
  (`ActingPersona::require('service', ...)`), like the articles.
  Only public services of unblocked personas are indexed, listed
  and sitemapped; a draft 404s for non-managers.
- Coverage: `tests/Feature/Services/{ServiceTest,ServicePagesTest}.php`
  (the read view asserts the profile chrome and the
  `aria-current` Services tab via whitespace-normalized markup).

### Music discovery (Phase 4)

- **Two layouts, two contexts.** `layouts.app` is the existing in-app
  layout (Flux sidebar with `<livewire:team-switcher>`). It assumes an
  authed user with a `current_team_id` because the team-switcher
  dereferences `Auth::user()->currentTeam` directly. **Use `layouts.app`
  only on auth-required pages** (Upload, Track\Show, Library\*).
  `layouts.landing` is a new public-friendly layout (top nav + global
  player) used by `Stream\Index` and `Profiles\Show`. Adding the Stream
  component to `layouts.app` broke anonymous access to `/` because the
  team-switcher crashes on `Auth::user()` being null.
- **Livewire `#[Computed]` properties don't show up in `viewData()`.**
  `Livewire::test($component)->viewData('tracks')` only returns the
  array passed to `view()` in `render()`. Computed properties
  (`#[Computed] tracks()`) are accessed in the view via `$this->tracks`
  but aren't in the view-data bag. To assert against a paginator in
  tests, pass it explicitly: `render() => view(..., ['tracks' => $this->tracks])`.
  PHPStan can't see `#[Computed]` properties either — add a
  `@property-read` PHPDoc on the class so `$this->tracks` type-checks.
- **Pagination on Livewire components** uses `WithPagination` (the
  page number travels in the URL -- see "Pagination (themed
  views)"). The paginator is built inside a `#[Computed]`
  method so it's cached per request. `paginate(12)` returns a
  `LengthAwarePaginator<int, Track>`. For the `Likes` page the items
  carry a `pivot` attribute (BelongsToMany), so the type narrows to
  `LengthAwarePaginator<int, Track&object{pivot: Pivot}>`.
- **`/u/{user:username}` route key.** The User model doesn't override
  `getRouteKeyName()`, but the route parameter `{user:username}` forces
  the username column for binding. Both forms work; the explicit
  `:username` makes intent obvious in the route file.
- **Track card partial** (`resources/views/components/track-card.blade.php`)
  is shared by the stream, profile, and library grids. The play button
  dispatches the `track-selected` window event picked up by the global
  player — no need to call the Livewire player from here.

### The albums (a playlist with the `is_album` flag)

- **An album IS a playlist row.** SoundCloud's album is a
  *release*: a fixed tracklist with a cover and a release date,
  while a playlist is a *curation* the owner can keep editing.
  The two share every mechanic (tracks, order, banner, privacy,
  sharing, the edit modal), so an album is a `playlists` row with
  the `is_album` flag set -- there is no second table and no
  second set of pages.
- **The columns** (migration
  `database/migrations/2026_12_10_000001_add_album_fields_to_playlists_table.php`):
  - `is_album` -- boolean, default `false`.
  - `release_date` -- nullable date.
  - an index on `(user_id, is_album)`.
- **The two tabs never overlap.** The profile's **Albums** tab
  lists `is_album = true` rows, the **Playlists** tab lists
  `is_album = false` ones (`Profiles\Show::ownedAlbums()` /
  `ownedPlaylists()`), and the library's playlist page
  (`Playlists\Index`) excludes the albums too -- otherwise an
  album would show up in two places.
- **The URLs are separate.**
  - `/u/{user:username}/album/{playlist:slug}` -- the album page
    (route `albums.show`).
  - `/u/{user:username}/album/{playlist:slug}/edit` -- the album
    editor (route `albums.edit`).
  - `/albums/new` -- the album creator (route `albums.create`).
  The route parameters are still named `playlist` (the components
  bind the `Playlist` model). **The URL and the row have to
  agree**: the playlist page 404s for an album and the album page
  404s for a playlist (`Playlists\Show::mount()` and
  `Playlists\Edit::mount()` compare the route's flavour with
  `$playlist->isAlbum()`).
- **The two pages are the SAME components.** `Playlists\Show` and
  `Playlists\Edit` render both flavours; the wording ("Share
  album" / "Share playlist"), the release-date field and the
  redirect target depend on the flavour. The route tells the
  component which one it is (`request()->routeIs('albums.show')`
  plus the `album` route default, so a Livewire test can pass
  `['album' => true]`).
- **The page title is dynamic.** Livewire v4 reads the title from
  the `#[Title]` attribute, which cannot be dynamic -- so
  `Playlists\Show::render()` sets it on the view
  (`->title($this->title())`).
- **The album page is in the sitemap** with its own URL: the
  sitemap's playlist part routes each row through
  `albums.show` / `playlists.show` depending on the flag (the
  old flat `/playlists/{slug}` redirect does the same).
- **The profile creates playlists and albums through a MODAL.**
  The "Playlists" and "Albums" tabs carry a **"New playlist"** /
  **"New album"** button (right above the list, and as the empty
  state's call to action) that opens ONE Flux modal
  (`showPlaylistModal`) on `Profiles\Show`. There is no
  round-trip to `/playlists/new` or `/albums/new` -- the row is
  written by the `CreatePlaylist` action and the list under the
  tab re-reads itself.
  - **The flavour is a flag**: `creatingAlbum` (public, so the
    modal can switch between "New playlist" and "New album").
    `openPlaylistModal(true)` opens the album flavour -- with the
    release-date field -- and `openPlaylistModal()` the playlist
    one.
  - **The modal is owner-only**: `openPlaylistModal()` and
    `savePlaylist()` return early when the viewer is not the
    owner, so a hand-crafted Livewire call cannot create a row
    for somebody else.
  - **An empty list shows ONLY the create button** (manager
    view): no "You haven't created/released anything yet" text --
    the right-aligned "New playlist" / "New album" button IS the
    empty state (`profile-playlists-empty-add` /
    `profile-albums-empty-add`). A VISITOR still gets the quiet
    "No public playlists/albums yet." line -- they have no button,
    so a blank tab would look broken.
  - The action's errors (an over-long title, the rate limit) come
    back with a key that is not a field of the form, so
    `savePlaylist()` re-throws them under `playlistTitle` --
    otherwise the user would see nothing at all.
- **The create modal IS the edit modal.**
  `resources/views/components/playlist-editor-modal.blade.php`
  is ONE Blade component used twice: by the playlist page (to
  edit) and by the profile (to create). It is the same SoundCloud
  modal -- three tabs (**Basic info** / **Tracks** /
  **Metadata**), the same cover cropper, the same privacy radios,
  the same release-date field (an album only) and the same
  permalink field.
  - **The two Livewire components use the SAME property names**
    (`playlistTitle`, `playlistDescription`, `playlistIsPublic`,
    `playlistBanner`, `playlistReleaseDate`, `removeBanner`) --
    that is what lets the shared component bind to both of them.
    The playlist page's old `editTitle` / `editDescription` /
    `editIsPublic` / `editBanner` / `editReleaseDate` were renamed
    to the neutral ones (the tests were updated with them).
  - **The Tracks tab differs, and it is a slot**: the edit modal
    fills it with the drag & drop list of the tracks the playlist
    holds, the create modal with the PICKER.
  - **The picker** (the create flavour): a search over the PUBLIC
    tracks (`playlistTrackResults`), an **"Add"** button per
    result (`addPlaylistTrack`), a remove button
    (`removePlaylistTrack`) and a drag & drop list
    (`setPlaylistTrackOrder`) -- the whole new order is sent back
    at once, exactly like the edit modal's list. The picked ids
    live in `playlistTrackIds` (a public array, so they ARE
    untrusted input: the server checks that every id is a public
    track before it is attached).
  - **The picked tracks go in with the playlist**, in the picked
    order (`ManagePlaylistTracks::addMany()`), right after
    `CreatePlaylist` created the row.
  - **The cover is uploaded through the same cropper** as the
    edit modal (`<x-image-cropper property="playlistBanner">`).
    `CreatePlaylist` hands the file to `UpdatePlaylist`, so the
    banner is stored at the deterministic path
    (`playlists/{id}.{ext}`) -- the same code path as an edit, and
    the file-deleting allow-list of `UploadAuditTest` does not
    grow.
  - **The permalink is a PREVIEW for a new playlist**: the slug
    is derived from the title in the browser
    (`x-bind:value="previewPermalink()"`), so it follows the
    typing without a round trip. The copy button stays hidden
    until the playlist is saved (the model may add a suffix to
    the slug).
- Coverage: `tests/Feature/Music/AlbumsTest.php`,
  `tests/Feature/Music/ProfilePlaylistModalTest.php` and
  `tests/Feature/Music/PlaylistEditorModalTest.php`.

### The playlist page (SoundCloud layout)

- **The hero does NOT clip its own overflow.** The clipping (the
  `overflow-hidden` and the rounded corners) lives on the banner
  LAYER, not on the hero. The hero used to clip itself, and the
  share drop-down -- which hangs below the toolbar -- was cut off
  at the hero's bottom edge (it looked like the menu was hiding
  behind the page). The banner layer is the only thing that needs
  the clipping: the image is `object-cover`, so it has to be
  clipped to the rounded corners.
- **Every playlist has its own banner** (`playlists.banner_path`,
  added by `database/migrations/2026_12_04_000001_add_banner_path_to_playlists_table.php`).
  The hero shows the PLAYLIST's banner (not the owner's) with the
  same treatment as the profile hero: the image, a
  `from-black/75` gradient, the artwork block, the title + owner
  and the toolbar on top. The toolbar's icon buttons get a
  translucent white surface on the banner
  (`resources/css/app.css`, `.playlist-banner-hero`).
- **The banner is edited from the "edit playlist" modal** with the
  SAME upload + crop flow as the profile's banner field: the shared
  `<x-image-cropper>` component (`property="playlistBanner"`, the
  `media.banner.*` crop settings, Cropt, "Use this crop"), the
  component's `WithFileUploads` `playlistBanner` property and
  `UpdatePlaylist::replaceBanner()` (the file is re-encoded by
  `ImageProcessor` and stored at `playlists/{playlist_id}.{ext}`,
  so the old banner is replaced, never piled up).
  The modal itself is the shared
  `<x-playlist-editor-modal>` component (see "The albums"
  above) -- the profile's create modal is the same component.
- The playlist page's own banner replaces the owner's banner as
  the hero background -- they are separate images.

- **The URL is namespaced by the owner:**
  `/u/{user:username}/playlist/{playlist:slug}` (and
  `.../edit` for the editor) -- the same shape as the track page
  (`/u/{username}/track/{slug}`) and the article page ✓.
  `Playlists\Show::mount(User $user, Playlist $playlist)` rejects
  a playlist that does not belong to the user in the URL (404, so
  the existence doesn't leak) ✓.
  The OLD flat URL `/playlists/{slug}` still works: it 301-redirects
  to the new one (`routes/web.php`, route `playlists.redirect`) ✓.
  The **create** page (`/playlists/new`) keeps the flat shape -- it
  names no playlist ✓.
- Every `route('playlists.show'|'playlists.edit', ...)` call needs
  BOTH `user` (the username) and `playlist` (the slug) ✓. The
  playlists index and the profile's playlists tab eager-load the
  `user` relation for that ✓ (otherwise it lazy-loads once per
  row ✓).

- The playlist page mirrors SoundCloud's playlist layout:
  - **Header**: the title + "By <owner> · N tracks" on the left,
    and a toolbar of ICON buttons on the right --
    **Copy link**, **Edit** (owner), **Add to play queue** (rose),
    **Delete playlist** (owner) and LAST **Share** (a dropdown
    with the per-network targets for the playlist itself). There
    is NO "Add track" button and NO standalone add-track modal:
    the tracklist is managed in ONE place -- the edit modal's
    Tracks tab, which carries the picker (search + results +
    "Add") above the drag & drop list.
  - **The share drop-down picks its DIRECTION automatically**
    (down while there is room below the button, up when the
    toolbar sits too close to the bottom of the viewport). The
    measurement lives in `resources/js/share-dropdown.js` (the
    CSP-safe build of Alpine cannot read a browser global in an
    inline expression), and the view binds the placement with
    `:class="up ? 'bottom-full mb-1' : 'top-full mt-1'"`.
  - **Body**: a narrow LEFT column with the owner's avatar
    (120px), name and follower count (hidden below `md`), and a
    wide RIGHT column with the description and the track list.
  - **Track list**: thin numbered ROWS
    (`resources/views/components/playlist-track-row.blade.php`),
    not the big feed cards. A row is: artwork with a play
    overlay, the position, "uploader · title", the play count
    and the actions (like, repost, share, copy link, and
    "remove from playlist" for the owner).
- The row's play button dispatches the same `track-selected`
  window event the track cards use, so the global player picks it
  up -- no Alpine scope is needed for a row.
- **The track picker is ONE component**
  (`resources/views/components/playlist-track-picker.blade.php`),
  used by the profile's create modal AND by the playlist/album
  page's edit modal. It takes everything it needs as props (the
  search term, the matching tracks, the Livewire property and the
  method that adds one), so it never reaches into the host
  component. The RESULTS are the caller's: an album only
  suggests its owner persona's tracks, a playlist any public
  track.
- **Adding a track through the edit modal keeps the modal open**
  and tells the modal's Alpine list about the new track with the
  `playlist-track-added` Livewire event (the list is an Alpine
  array, so a server-side add would not show up in it). The
  listener is idempotent -- a re-render may have re-seeded the
  list from the server already.
- The playlist's own share targets are built server side in
  `Playlists\Show::playlistShareTargets()`; the "Copy link" and
  the per-row copy are client side (`navigator.clipboard`).
- **The hero must not clip its own overflow.** The clipping (the
  `overflow-hidden` and the rounded corners) lives on the banner
  LAYER -- an absolutely positioned wrapper around the image --
  and not on the hero. The hero used to clip itself, and the
  share drop-down -- which hangs BELOW the toolbar, at the bottom
  of the hero -- was cut off at the hero's edge (it looked like
  the menu was hiding behind the page). The drop-down's own
  `z-20` then keeps it above the track list.
- The owner can delete the playlist from the toolbar
  (`Playlists\Show::deletePlaylist()`); the row is enough to
  delete it (a playlist has no files of its own) and the pivot
  cascades.
- `data-test` markers: `playlist-toolbar`, `playlist-toolbar-{share,
  copy-link, edit, delete}`, `playlist-toolbar-share-{target}`,
  `playlist-owner`, `playlist-owner-name`, `playlist-track-row`
  (and `-play`, `-position`, `-title`, `-uploader`, `-like`,
  `-repost`, `-share`, `-copy-link`).

### The "post to community" modal (the card's other menu item)

- The three-dot menu of a track card carries a **"Post to
  community"** item that opens the layout-level
  `App\Livewire\Communities\PostTrackToCommunityModal`.
- **THE MODAL NEVER OPENED.** The card dispatches a PLAIN window
  event (`window.dispatchEvent(new CustomEvent('post-track-to-
  community', ...))`) and the component listened with a Livewire
  `#[On]` handler -- and Livewire v4's `#[On]` IGNORES every event
  that does not carry its own marker
  (`vendor/livewire/livewire/dist/livewire.js`: `if (! e.__livewire) return;`).
  The modal now listens with ALPINE on the `<flux:modal>` element
  (`x-on:post-track-to-community.window="$wire.openForTrack(...)"`);
  the `#[On]` stays for the events dispatched THROUGH Livewire.
- **A METHOD MAY NOT SHARE ITS NAME WITH A PUBLIC PROPERTY.**
  The method was called `open()` and the component has a public
  `$open` (the modal's state) -- so `$wire.open` is the BOOL and
  `$wire.open(...)` throws "Value is not a function" in the
  console. The method is now `openForTrack()`.
- The same rules apply to every modal of this shape: the opener
  dispatches a window event, the modal listens with Alpine, and
  the method that Alpine calls is NOT named like a public
  property of the component.

### The "add to playlist" modal (from a track card)

- The kebab ("more") menu of the SoundCloud track card carries an
  **"Add to playlist"** item
  (`data-test="track-card-soundcloud-add-to-playlist"`). It opens
  a **layout-level** modal, so the item works on every card
  (the stream, a profile, the library, a playlist, the search
  results, a tag) -- the card itself knows nothing about it.
- **The component is `App\Livewire\Playlists\AddTrackModal`**
  (`resources/views/livewire/playlists/add-track-modal.blade.php`),
  mounted in `layouts/app/header.blade.php` AND
  `layouts/landing.blade.php`.
- **The wire protocol is the lyrics/share one:** the card's item
  dispatches a `show-track-playlist` window event with the track
  id and the modal's view listens with Alpine
  (`x-on:show-track-playlist.window="$wire.openForTrack($event.detail.id)"`).
  It is NOT a Livewire `#[On]` listener: Livewire v4 only catches
  events carrying its own marker, so a plain
  `window.dispatchEvent(new CustomEvent(...))` would never reach
  `#[On]`.
  - The method the Alpine listener calls is `openForTrack()` --
    NOT `open()`: the component has a public `$open` (the modal's
    state), and `$wire.open` would be that bool ("Value is not a
    function" in the console).
  - The dispatch lives in `resources/js/track-card.js` (the
    `trackCardMenu` scope) -- the CSP-safe Alpine build cannot
    parse an inline function body.
  - The menu is closed BEFORE the dispatch ✓ (the dropdown
    disappears first, then the modal animates).
- **The item is only rendered for a signed-in account**
  (`@auth`): a guest has no playlist to add to, and the
  delegated auth listener runs in the CAPTURE phase -- it stops
  the click before the item's own handler runs, so the dropdown
  would stay open behind the "sign in to continue" modal.
- **The modal lists the ACTIVE persona's playlists AND its
  albums** (`ActingPersona::id()`). An album is a playlist row
  with the `is_album` flag, so it is listed too -- but an album
  only holds its OWN persona's tracks (a release, not a
  curation), and `ManagePlaylistTracks::add()` refuses the
  others.
- **The mutations go through the actions:**
  `ManagePlaylistTracks::add()` (the track is appended, and
  `tracks_count` is bumped) and `CreatePlaylist::create()` (the
  new playlist goes to the active persona). The track is only
  added when it is PUBLIC and the viewer may SEE it
  (`Gate::allows('view', $track)`) -- a private track never
  goes into a playlist.
- The modal stays OPEN after an add (the row turns into an
  "Added" mark), so the same track can go into several playlists
  at once. A new playlist can be created FROM the modal: the
  track lands in it straight away.
- **A DYNAMIC COMPONENT NAME IS AN INFINITE LOOP.** The icon of
  a playlist row was first written as
  `<flux:icon.{{ $isAlbum ? 'rectangle-stack' : 'musical-note' }} />`
  -- and the Blaze resolver resolves a dynamic Flux component
  name to ITSELF, so the view recursed until Xdebug aborted the
  script ("a possible infinite loop ... stack depth of 512
  frames"). Pick the icon with an `@if` and two STATIC component
  names.
- **A FLUX BUTTON WITH A `wire:click` NEEDS THE `icon` PROP.**
  Flux renders a loading indicator for a button that has a
  `wire:click`, and it then wraps the WHOLE SLOT in a `<span>`
  (`flux/button/index.blade.php`). An `<svg>` inside a span is
  `display: block` (Tailwind's preflight), so an icon in the slot
  stacks ABOVE the label: the "+" sat on top of the word "Add".
  The `icon` prop renders the icon OUTSIDE that span, so the two
  sit on one line:
  ```blade
  <flux:button icon="plus" wire:click="...">{{ __('Add') }}</flux:button>
  ```
  (A button with NO `wire:click` keeps its slot unwrapped, which
  is why the share modal's copy button is fine.)
- **THE LIST IS SEARCHABLE.** The account's playlists grow with
  every playlist it makes, so the modal has a search field
  (`wire:model.live.debounce.300ms="search"` ✓) that filters the
  list by the title (server side ✓ -- the `playlists` computed
  property reads the term ✓). The list is capped at `max-h-64`
  and scrolls ✓.
- `data-test` markers: `add-track-to-playlist-modal`,
  `add-track-to-playlist-track-title`, `add-track-to-playlist-list`,
  `add-track-to-playlist-row`, `add-track-to-playlist-title`,
  `add-track-to-playlist-cover(-placeholder)`,
  `add-track-to-playlist-add`, `add-track-to-playlist-added`,
  `add-track-to-playlist-empty`,
  `add-track-to-playlist-search`,
  `add-track-to-playlist-new-title`,
  `add-track-to-playlist-create`, `add-track-to-playlist-close`.
- Coverage: `tests/Feature/Music/AddTrackToPlaylistModalTest.php`.

### The related tracks (the data layer)

- A track can carry a list of **RELATED TRACKS** -- the tracks
  that go well with it ("more from this artist"). The pair lives
  in the self-referencing pivot `related_tracks`
  (`database/migrations/2026_12_25_000001_create_related_tracks_table.php`):
  `track_id` (the HOST -- the track that carries the block),
  `related_track_id` (the track listed in it), `position` (the
  order of the block) and a unique index on the pair.
- **THE RELATION IS ORIENTED, NOT SYMMETRIC.** A can be related
  to B while B says nothing about A, so the two columns are not
  interchangeable. `Track::relatedTracks()` reads the block (the
  host's side) and `Track::relatedTo()` reads the other side.
- The rows CASCADE on delete (both foreign keys): a related track
  of a deleted track must not outlive it.
- **The relation belongs to the ARTIST.** The two actions are
  `App\Livewire\Actions\AddRelatedTrack` and
  `App\Livewire\Actions\RemoveRelatedTrack`:
  - the actor must be able to **MANAGE the host track** -- the
    rule lives in the policy (`TrackPolicy::update`: a manager of
    the publishing persona, or the contributor who uploaded it);
  - the **related track must be VISIBLE** to the actor (`Track::
    isVisibleTo()`): the block renders the related track's title
    and its cover, so a private track of a stranger must never
    leak through it;
  - a track is never related to itself, and the same pair twice
    is a no-op;
  - the rate limit is 60 relations a minute per account
    (`App\Support\Throttle::hit('related-tracks:<id>', 60, 60)`);
  - both actions take a **nullable** actor and refuse a guest with
    an `AuthorizationException` -- they are safe to call with one.
- **INSIDE ONE ARTIST'S CATALOGUE THE RELATION GOES BOTH WAYS.**
  When the host and the related track belong to the SAME persona,
  `AddRelatedTrack` writes the mirror row as well (each of the two
  tracks lists the other) -- an artist who calls two of their own
  tracks related does not have to do it twice. `RemoveRelatedTrack`
  removes the mirror with it, so the pair never points at each other
  one way only. Between two DIFFERENT personas the relation stays
  oriented: the other artist decides what their own sidebar shows.
- **THE OTHER ARTIST IS TOLD.** The artist of the related track
  learns that their track now sits in somebody else's "Related
  tracks" block -- `App\Notifications\TrackRelated` (type
  `track_related`), delivered to the accounts behind the related
  track's persona (`Persona::notifyManagers()`). The account that
  made the relation is never told about its own action, and a
  relation inside one catalogue notifies nobody.
  - The text lives in the shared
    `resources/views/components/notification-text.blade.php` (the
    `track_related` case): the actor's persona, the host track and
    the recipient's own track.
- The relation still carries the model's global scopes
  (`processed`, `persona_not_blocked`), so a track that is still
  being processed or that belongs to a blocked persona never shows
  up in the block.
- **The "Add as related track" item** lives in the kebab menu of
  the SoundCloud track card (next to "Add to playlist",
  `data-test="track-card-soundcloud-add-as-related"`). It opens
  the LAYOUT-LEVEL modal
  (`App\Livewire\Tracks\RelatedTrackModal`, mounted in both
  layouts) -- the card dispatches the `show-track-related` window
  event and the modal listens with Alpine
  (`x-on:show-track-related.window="$wire.openForTrack($event.detail.id)"`),
  NOT with a Livewire `#[On]` handler.
  - The modal lists the ACTIVE PERSONA's own tracks with a search
    over them (`wire:model.live.debounce.300ms="search"`); the
    picked one becomes the HOST -- the card's track is attached to
    it as a related track.
- **The "Related tracks" block** sits in the track page's sidebar
  (`resources/views/components/track-sidebar.blade.php`): each row
  is the related track's COVER and its TITLE, plus a button that
  opens the "add to playlist" modal for it. The list is filtered
  through the policy on the server (`Tracks\Show::relatedTracks()`),
  so a private track of a stranger never leaks its title or its
  cover.
  - The dispatch for that button lives in
    `resources/js/related-tracks.js` (the CSP-safe build of Alpine
    can neither parse a function body in an inline expression nor
    resolve `window`).
- Coverage: `tests/Feature/Music/RelatedTracksTest.php`,
  `tests/Feature/Music/RelatedTrackModalTest.php`,
  `tests/Feature/Music/RelatedTracksSidebarTest.php`,
  `tests/Feature/Music/RelatedTracksNotificationTest.php`.

### Music polish (Phase 5)

- **Profile updates via action.** `App\Livewire\Actions\UpdateProfile`
  is the single mutation point for the user's name / bio / email /
  avatar. The settings page (`pages::settings.profile`) is a
  Volt-style component that validates input and delegates to the
  action. The action detects no-diff and skips the DB write so
  `updated_at` doesn't move on no-op updates; this is what
  `test_no_changes_does_not_write` covers. Avatar upload is
  `UploadedFile::fake()->image()` in tests, validates via
  `App\Rules\SupportedImageMime`, and is stored on the public disk
  under `avatars/{user_id}.{ext}`.
- **Player accessibility.** The container is `role="region"` +
  `tabindex="0"` + key listeners for Space/`k` (toggle), Left/Right
  (seek ±5s clamped to duration). The play button uses `aria-label`
  that toggles + `aria-pressed`. The waveform canvas is `role="img"`
  with a per-track `aria-label`. All interactive controls get
  `focus-visible:ring-2 focus-visible:ring-rose-500`.
- **Loading skeletons.** `<x-skeleton>` is a reusable
  `animate-pulse` Tailwind block. The stream grid uses
  `wire:loading.class="opacity-60" wire:target="gotoPage,..."` to
  dim during pagination. The comment-submit button has a
  `wire:loading.remove` / `wire:loading` pair that swaps the label
  for a spinner and disables the button while the action runs.
- **No-op `UpdateProfile::update()` is intentional.** When the
  caller passes a `name` / `email` / `bio` that matches the current
  value, and no `avatar`, the action returns the user without
  touching `updated_at`. This keeps Flux's success toast from
  firing on pure re-renders. Tests assert this via
  `assertSame($updatedAt->toDateTimeString(), $user->fresh()->updated_at->toDateTimeString())`.

### Saving the queue as a playlist

- The **queue panel** (the modal of the global player) has a
  **"Save as playlist"** button in its header, next to the
  shuffle / repeat buttons and "Clear". Clicking it unfolds a
  form *inside the panel* (title input + "Public" checkbox +
  Cancel / Save playlist).
- The action lives on the global player itself
  (`GlobalPlayer::saveQueueAsPlaylist()`): it creates the playlist
  through `App\Livewire\Actions\CreatePlaylist` and adds the
  tracks with `ManagePlaylistTracks::addMany()` -- one INSERT for
  the whole queue instead of a query per track, preserving the
  queue's order.
- **Saving does not empty the queue** -- the queue is left exactly
  as it was (`test_saving_the_queue_does_not_empty_the_queue`).
- **The playlist is private by default.** A queue can hold the
  owner's PRIVATE tracks, and the playlist page renders the track
  cards of every track it holds -- so a public playlist with a
  private track in it would leak its title and cover. The
  "Public" checkbox is therefore **disabled** (with an
  explanation) when the queue holds a private track, and
  `saveQueueAsPlaylist()` forces the playlist private in that
  case no matter what the checkbox says.
- The queue payload carries `is_public` per item so the form can
  decide without an extra query.
- Feedback is a Flux toast: `Flux::toast(variant: 'success',
  text: __('Saved :count tracks to ":title".', ...))`.
- **Gotcha:** `Flux::toast()` renders into the `<flux:toast />`
  group of the layout. The **public layout** (`layouts/landing`)
  had no toast group, so toasts fired on the stream / a profile
  went nowhere; both layouts now have one.
- Coverage: `tests/Feature/Music/PlayQueueTest.php`.

### The play counter

- A play is counted after the listener has been **LISTENING** for
  30 s, or when the track **ends** -- whichever comes first. It is
  listening TIME, not the position: a track resumed at 2:00 must not
  count the instant it starts, and a 3 s jingle must still count
  when it ends. The clock lives in the Alpine player
  (`_startListenClock()`, `_stopListenClock()`,
  `_maybeCountPlay()` in `resources/js/player/global-player.js`);
  it runs while the wavesurfer plays and stops on pause.
- The counter is **deduped per WINDOW, not ever**
  (`RecordListen::DEDUPE_WINDOW_SECONDS`, 30 minutes). A reload, a
  seek back and forth or a stuck tab inside the window does not
  count again; a genuine replay tomorrow does. The old "once ever"
  rule made the counter look broken -- a listener who played a
  track once could never move its number again.
- The server answers with the count it now holds
  (`GlobalPlayer::recordPlay(int $trackId): int`), and the player
  publishes it with the `track-play-counted` window event
  (`detail: { id, count }`). The SoundCloud card listens for it and
  updates its number (`card-waveform.js`), so the counter moves
  without a reload.
- The card's count is rendered server-side and bound with
  `x-text="playCount"` -- the Alpine factory gets the initial value
  through `playCount:` in its config.
- The id is passed as a **SCALAR** to `$wire.call('recordPlay', id)`
  -- `[id]` would hand the method an array.
- Coverage: `tests/Feature/Music/RecordListenTest.php`,
  `tests/Unit/JsModulesTest.php`.

### The audience of a track (who listened to my music)

- The **stats page** (`/p/{persona:slug}/track/{track:slug}/stats`,
  route `tracks.stats`) is the artist's own: it answers WHO listened
  to a track -- the plays, the listeners, the countries, the pages
  the plays came from and the sites they were referred from.
  The component is `App\Livewire\Tracks\Stats` (+ its view
  `resources/views/livewire/tracks/stats.blade.php`), the link is on
  the track page (`track-stats-link`, the owner's actions only).
- **The audience is AGGREGATED -- there is no list of listeners
  anywhere in the app.** A track's stats say "12 plays from Egypt",
  never who played them. The rows the reports read carry a country, a
  source and a referrer host -- nothing else. The **address is never
  stored**: it is looked up in the geocoding database and thrown away
  (the dedupe token is a hash of it, and that hash is the only trace
  of it).
- **Only the COUNTRY is resolved.** The city would be more
  identifying than a country is worth, and the GeoLite2 **country**
  database does not know cities anyway.
- The **schema** lives in
  `database/migrations/2026_12_20_000001_add_audience_to_listens_table.php`:
  `country_code`, `source` and `referrer_host` on `listens`, plus an
  index on `(track_id, played_at)` for the reports. The columns are
  NULLABLE on purpose -- a play without a country is still a play.
- **The geocoding** is `App\Support\GeoIp` (the MaxMind reader) and
  `App\Support\PlayOrigin` (the resolver). The database is the
  **GeoLite2 country database**, committed in the repo at
  `resources/geoip/GeoLite2-Country.mmdb.gz`; the app unpacks it
  once into `storage/app/geoip/` and reads it from there (the
  `maxmind-db/reader` package cannot read a compressed file).
  `resources/geoip/README.md` has the source, the refresh command and
  the attribution MaxMind asks for (the stats page carries it too).
- **The address has to reach PHP.** The chain is
  `visitor -> nginx-proxy -> the app's nginx -> php-fpm`; the
  docker README has the section "The client IP (the audience
  analytics need it)" -- the proxy's `X-Forwarded-For`, the
  realip module in the app's nginx and Laravel's `TRUSTED_PROXIES`.
  Without it every play is attributed to the proxy.
- **The source** says which page the play came from: the profile, a
  playlist, the search, the stream, another track, an embed, another
  site or a direct link. It comes from the **referrer** (the page the
  player was on), and the referrer host is kept next to it for the
  external ones.
- **The reports** live in `App\Support\Audience`: the lifetime
  totals, the totals of the window, the plays per day, the countries,
  the sources and the referrers. The window is **clamped** on the
  server (`Stats::WINDOWS` = 7 / 28 / 90 days) -- `days` is a public
  property and therefore untrusted input.
- **The map** is a static world map (`resources/images/world-map.svg`,
  the Natural Earth 110m outlines -- public domain), inlined by
  `App\Support\AudienceMap` and tinted in three levels (the share of
  the busiest country decides the level). The CSS lives in
  `resources/css/app.css` (`.audience-map__country--level-1..3`).
- The page is **owner only**: the component's `mount()` aborts with
  a 404 unless the viewer **manages** the persona, and it rejects a
  track that does not belong to the persona in the url.
- `app/Support/GeoIp.php` is in the file-deleting allow-list of
  `UploadAuditTest` -- it deletes only its OWN temporary file when
  the unpack fails half-way.
- Coverage: `tests/Feature/Music/AudienceTest.php`.

### Following the artist of the playing track

- The player bar carries a **"Follow"** button RIGHT of the like
  heart -- the actions of the track that is playing belong
  together (it follows the UPLOADER). It is a DESKTOP control: on
  a phone the bar is transport controls only, so the button is
  `hidden lg:inline-flex`.
- The state comes from the **SERVER**, like the heart's:
  `GlobalPlayer::artistState(int $trackId)` returns
  `['artist_id', 'following', 'followers_count', 'is_self']` and is
  called once per track change (`_syncArtistState()` in
  `resources/js/player/global-player.js`). The `track-selected`
  payload has many producers and none of them carries the artist
  id -- asking the server is the only way to be right.
- `GlobalPlayer::toggleArtistFollow(int $trackId)` toggles the
  follow and answers with the new state, so the button needs one
  round trip. The toggle goes through the existing
  `App\Livewire\Actions\ToggleFollow` action (rate limited, and a
  no-op for a guest and for oneself).
- The button is **hidden for one's own track** (`is_self`) and
  **disabled for a guest** (`@disabled(auth()->guest())`).
- `data-test="global-player-follow"`.
- Coverage: `tests/Feature/Music/GlobalPlayerArtistFollowTest.php`.

### The title of the playing track links to its page

- The **title** in the player bar is a link to the track's page
  (`/p/{persona}/track/{slug}`), so a listener can open the track
  they are hearing.
- The URL comes from the **SERVER**
  (`GlobalPlayer::trackUrl(int $trackId)` -> `App\Support\TrackUrl`),
  for the same reason as the heart's state: the `track-selected`
  event has MANY producers and not every one of them carries a
  URL -- and a URL that is built by hand goes stale the moment the
  artist renames their track or their persona.
  - The player asks for it whenever the current track changes
    (`_syncTrackUrl()` in `resources/js/player/global-player.js`),
    like the heart's and the follow button's state.
  - A track the viewer may **not** see (a private track of
    somebody else) has no URL -- the title then renders as plain
    text instead of a broken link.
- The title is rendered TWICE (a link and a plain span) because the
  URL is only known on the client; the two copies carry the same
  size classes.

### The track page's cover (full width on a phone)

- The hero's cover is `aspect-square w-full`: it fills its
  4-column cell on desktop AND the single column on a phone.
  There is **no width cap** -- the artwork is the page's anchor,
  and a 192px square in the corner of a phone screen looked lost.
  The placeholder (a track without a cover) uses the same
  treatment, so the hero does not jump when a cover appears.

### The navigate-away warning (site-wide)

- **ONE module guards the whole site** (`resources/js/navigate-away.js`,
  installed from `resources/js/app.js` next to the auth-required
  listener -- EARLY, so the `livewire:navigate` listener exists
  before any wire:navigate link can be clicked; the install is
  idempotent via `window.__paxianismNavigateAwayInstalled`).
  Features register in-progress work with token pairs, and the
  module warns before the visitor loses it:
  - `markUnsavedOnUnload(token)` / `clearUnsavedOnUnload(token)` --
    lost by a REAL unload only (tab close, refresh, a plain
    external link).
  - `markUnsavedOnNavigate(token)` / `clearUnsavedOnNavigate(token)` --
    lost by a real unload AND by an in-app `wire:navigate` (an
    upload dies with the page: the swap tears the Livewire
    component -- and its in-flight file upload -- down mid-flight).
  - Tokens are deduped in a Set, so two concurrent uploads use two
    distinct tokens and finishing one never lifts the other's
    guard.
- **The two surfaces need two listeners:**
  - `beforeunload` (window) -- the browser shows its own GENERIC
    dialog; the text cannot be customised (an anti-scam measure).
    Both signals are needed: `event.preventDefault()` AND the
    legacy `event.returnValue = ''` (Chrome/Edge ignore
    preventDefault alone).
  - `livewire:navigate` (document) -- the IN-APP navigation does
    NOT unload the document, so `beforeunload` never fires for it.
    This event is CANCELABLE (Livewire forwards Alpine's
    pre-navigation event and propagates `defaultPrevented` back);
    the guard runs `confirm()` FIRST and only a DECLINED confirm
    cancels the navigation -- the dialog is the feedback a
    silently swallowed click would lack. The message is translated
    by the server and carried in the
    `<meta name="unsaved-navigation">` tag the head partial
    renders (a module cannot call Blade's `__()`).
- **PLAYBACK warns on real unloads ONLY.** In-app navigation must
  NOT be warned about while music plays: the global player is
  `@persist`-ed and the music keeps playing across pages -- a
  dialog on every link click would be maddening. The player
  registers `'playback'` through a `$watch('isPlaying', ...)` hook
  in its `init()`.
- **`wire:model` file uploads are covered with NO per-feature
  wiring**: the core listens for Livewire's element events
  (`livewire-upload-start` / `-finish` / `-error` / `-cancel`,
  which bubble to the window from every `wire:model` file input --
  the replace-audio modal, the avatar field, ...) and tracks each
  upload under its own `componentId:property` token.
- **The two MANUAL `$wire.upload()` flows bypass those events**, so
  they mark and clear their own tokens: the upload form
  (`track-upload-form.js`, `'track-upload-' + channel`) and the
  image cropper (`player/image-cropper.js`,
  `'cropper:' + property` -- one token per cropper, so the avatar,
  the track cover and the playlist banner never clear each
  other's guard).
- Coverage: `tests/Unit/JsModulesTest.php` (the install, the two
  listeners, the returnValue pair, the confirm-then-cancel shape,
  the upload-event wiring, the playback-only-unload rule and the
  head partial's meta tag).

### The like button on the global player

- The **heart button** sits on the RIGHT of the player bar
  (`resources/views/livewire/player/global-player.blade.php`),
  between the shuffle / repeat buttons and the Queue button. It
  likes the track that is PLAYING: the icon swaps between the
  filled and the outline heart (`<template x-if>`), the count
  sits next to it (`data-test="global-player-likes-count"`), and
  the button is `aria-pressed` while the track is liked.
- **The state comes from the SERVER, not from the
  `track-selected` payload.** The Alpine player asks for it with
  `$wire.call('likeState', id)` whenever the current track
  changes (the `$watch('currentTrack')` hook), and the server
  answers `['liked' => bool, 'count' => int]`
  (`GlobalPlayer::likeState()`).
  - Why not the payload? The `track-selected` event has MANY
    producers (the SoundCloud card, the small track card, the
    playlist row, the community card + its JS factory, the queue
    panel, the restored session). A producer that forgets to carry
    the flag would silently show a WRONG heart. One indexed query
    per track change is always right.
  - The id is passed as a **SCALAR** (`$wire.call('likeState',
    id)`); `[id]` would hand the method an array, which the
    `likeState(int $trackId)` signature rejects with a TypeError.
- The toggle is **optimistic in the UI** (`toggleLike()` flips the
  icon and the count right away) and the server's answer corrects
  it -- which also UNDOES the optimistic flip for a guest, who
  cannot like anything.
- The server side is the existing action
  (`App\Livewire\Actions\ToggleTrackLike`, rate limited to 60
  toggles a minute) wrapped by `GlobalPlayer::toggleLike()`, which
  returns the new state so the player needs no second round trip.
- The button is **disabled for guests** (`@disabled(auth()->guest())`).
- **Blade trap:** never put an Alpine `?.` / `??` inside a
  `@js(...)` expression -- Blade compiles it as PHP and the view
  fails to compile ("syntax error, unexpected token \".\""). Use a
  JS template literal with `@js()` for the translated prefix and
  keep the Alpine expression outside of PHP:
  ``:aria-label="liked ? `${@js(__('Unlike'))} ${currentTrack?.title ?? ''}` : ..."``.
- Coverage: `tests/Feature/Music/GlobalPlayerLikeTest.php` and
  `tests/Unit/JsModulesTest.php`.

### Replacing the audio of a track

- The **"Replace audio"** button on the track page
  (`resources/views/livewire/tracks/show.blade.php`) lets an
  artist upload the recording again. The track keeps EVERYTHING
  else -- title, artwork, tags, lyrics, comments, likes, its
  place in the playlists -- only the audio file is swapped.
- It exists for the case where the track row survived but the
  recording did not (the upload was rejected before it was
  written): the artist fixes the track instead of deleting it
  and starting over. It works for a recording that IS there
  too (a wrong take, a truncated file).
- **The permission is `reupload-tracks`** (`UserPermission::
  ReuploadTracks`); the **artist** role holds it (so do `admin`
  and `super_admin`, which imply the artist role). The check
  lives in `TrackPolicy@replaceAudio` -- the caller has to be
  the OWNER *and* hold the permission. The button in the view
  and the action behind it read the SAME policy method, so they
  can never disagree.
- The action is `App\Livewire\Actions\ReplaceTrackAudio` and the
  ORDER of the operations matters:
  1. the new file is written to the private `tracks` disk and
     VERIFIED (`Upload::verifyFilePersisted()`), so a failed
     write never leaves the track pointing at nothing;
  2. the row is updated (`audio_path`, `mime_type`,
     `size_bytes`) and the waveform is DROPPED -- the peaks
     belong to the old file, so the track goes back into the
     "processing" state (the `processed` global scope hides it
     from the feeds until the new peaks are ready);
  3. ONLY THEN the old audio file and the old peaks are
     deleted. A crash between 2 and 3 leaves an orphan file
     (which `tracks:check-audio` reports), never a track
     without audio.
  4. `ProcessTrackAudio` is dispatched to rebuild the duration
     and the waveform.
- The action is a **file-deleting** one, so it is in the
  allow-list of `UploadAuditTest::test_no_code_in_app_can_bulk_
  delete_files` -- it can only ever remove ONE file of ONE
  track, and the paths come from the track's own row.
- Rate limit: 10 replacements an hour per user (`reuploads:<id>`).
- **The "audio missing" check looks at BOTH disks.** The audio
  lives on the private `tracks` disk; the public disk is only
  the fallback for the tracks that were uploaded before the move
  (`tracks:migrate-audio-to-private`). `Show::audioIsMissing()`
  mirrors `AudioStreamController::absoluteAudioPath()`: if the
  controller can serve the file, the track is NOT missing.
  (The check used to look at the public disk only, so every
  track on the private disk showed the "audio unavailable"
  banner.)
- **The message is written for the USER**, not for the server
  operator: no `upload_max_filesize`, no `php.ini`, no "the
  track row exists". The technical details live in the log and
  in `tracks:check-audio`.
- **The modal carries a "Use the file's metadata" checkbox**
  (`data-test="replace-audio-use-metadata"`, the component's
  `public bool $useFileMetadata = true`). Ticked (the default),
  the NEW FILE's own metadata fills the track's fields --
  `App\Support\AudioMetadata` reads the ID3 tags (the title, the
  artist, the genre, the comment) and the EMBEDDED ALBUM ART:
  - the TITLE (the ID3 title wins; the track's own title is kept
    when the file has none);
  - the MAIN ARTISTS (the ID3 artist);
  - the GENRE (the ID3 genre, matched against the `genres`
    catalogue -- an unknown genre is ignored, the track keeps
    its own);
  - the DESCRIPTION -- **only when the track has none**: a
    hand-written description is prose, not a tag, and is never
    overwritten by a file's comment;
  - the COVER IMAGE -- the embedded artwork is stored on the
    public disk, its thumbnail is generated
    (`CoverThumbs::generate()`) and the cover colors are
    re-extracted (`extractAndSaveCoverColors()`). The OLD cover
    and its thumbnail are deleted only AFTER the row points at
    the new one (the same order as the audio itself).
  Untick it and NOTHING of the metadata is applied -- only the
  recording is swapped.
  The metadata is read from the picked file BEFORE it is stored
  (the reader needs a readable path), so a file without tags
  simply changes nothing.
- **The page refreshes itself when the new waveform is ready.**
  The `data-broadcast-track` marker is rendered for the persona's
  managers on EVERY track page -- not only on a processing one --
  so the `TrackProcessed` broadcast of the replacement's job
  reaches the page and swaps in the new waveform and duration
  without a reload. (Before that, a fully processed track never
  subscribed to its channel, so the replacement left the page
  showing the OLD duration and the OLD waveform until a manual
  reload.)
- Coverage: `tests/Feature/Music/ReplaceTrackAudioTest.php`.

### The audio storage limit (three hours per account)

- Every account has a **storage allowance**, measured in SECONDS OF
  AUDIO (the sum of the durations of its tracks) -- that is the
  unit the promise is made in ("3 hours of audio"). The column is
  `users.storage_limit_seconds`
  (migration `2026_12_08_000001_add_storage_limit_seconds_to_users_table.php`),
  the default is **10800 seconds = three hours**
  (`StorageQuota::DEFAULT_LIMIT_SECONDS`).
- **A limit of `0` means UNLIMITED**, not "no audio at all": an
  administrator who types 0 in the field means "no limit".
- The service is **`App\Support\StorageQuota`**:
  - `limitSeconds()` -- the allowance (`0` = unlimited). A NULL
    column (Eloquent does NOT read the column default back after
    an INSERT) falls back to the default allowance.
  - `usedSeconds()` -- one SUM over the account's tracks (the
    `user_id` index covers it).
  - `pendingSeconds()` -- the tracks that are still being
    processed have no duration yet, but their FILE is on the disk,
    so it is measured with `ffprobe`. Without this an account
    could slip past its limit by uploading several long
    recordings before the first background job has run.
  - `trackSeconds(Track)` -- what ONE track occupies (its
    duration, or the measured duration when it has none).
  - `uploadBlockReason()` -- the reason an upload does not fit,
    or null. It measures the incoming file with `ffprobe`; when
    the duration cannot be read the upload is NOT blocked (we do
    not refuse a file over a number we do not have).
- **The duration is measured by `App\Support\AudioProbe`**
  (`ffprobe`), which the processing job uses too -- the job
  (`ProcessTrackAudio`) and the upload guard need the same number,
  so the probe lives outside the job.
- **The guard runs BEFORE the file is written**: the upload form
  (`Tracks\Upload::guardStorageQuota()`) and the re-upload action
  (`ReplaceTrackAudio::replace()`) both check the quota first, so
  a refused upload leaves NOTHING on the disk. The re-upload frees
  the room of the track it replaces.
- **The limit is edited in the admin panel**: `/admin/users` ->
  "Edit" -> the **"Audio storage limit (hours)"** field
  (`data-test="admin-account-storage-input"`). The field is in
  HOURS (the default is `3`), the column is in seconds, and the
  value is rounded to the nearest minute on save. The field also
  shows how much the account is using right now.
  - The rules live in `UpdateUserAccount::rules()` (the
    `storage_limit_seconds` field), so the component and the
    action can never disagree about what is valid.
- **The header shows the usage.** The account menu (the avatar
  drop-down, `App\Livewire\Header\OverflowMenu`)
  carries a status row: "Audio storage -- 5 min / 3 h" plus a
  meter (`data-test="overflow-storage"`,
  `data-test="overflow-storage-usage"`). It is a plain block, not
  a menu item: it is a status, not a destination.
- The usage is computed on the fly (no counter cache), so it can
  never drift. The price is ONE SUM per page render (the header is
  rendered on every page) -- the same order as the messages badge.
- The **factory sets the column explicitly**
  (`UserFactory`) -- Eloquent does not read the column default
  back after an INSERT.
- Coverage: `tests/Feature/Music/StorageQuotaTest.php` (the tests
  that need a real duration are in the `RequiresFfmpeg` group).

### The live header updates (the bell and the messages icon)

- The header's two badges -- the **notification bell** and the
  **messages icon** -- used to POLL: the bell every fifteen
  seconds, the icon every ten. A poll spends a request per user
  per interval whether anything happened or not, and the badge
  could be up to fifteen seconds late.
- They now follow the account's OWN **private broadcast channel**
  (`users.{id}`):
  - `App\Events\UserNotificationReceived` (`ShouldBroadcast` --
    QUEUED, because it is dispatched from a model hook: a slow
    broadcaster must not slow the person who clicked the button
    down) is broadcast on `new PrivateChannel('users.'.$userId)`.
  - The event is dispatched from a **model hook** on
    `DatabaseNotification` (`AppServiceProvider::configureNotificationBroadcasts()`),
    so it covers EVERY notification the app sends -- the likes, the
    comments, the reposts, the event announcements, the community
    moderation, the messages. The sender never has to remember to
    announce anything. A failure is caught and logged: the
    notification itself is already stored, so a broken broadcaster
    must not break the like that caused it.
  - The channel is gated in `routes/channels.php`: an account may
    only listen to its OWN channel (the closure compares the ids).
  - The payload is a MARKER: the browser asks the server for the
    fresh count, so the badge can never disagree with the
    database.
- The **browser side** is `resources/js/broadcast/user-events.js`
  (registered in `resources/js/app.js`): it subscribes to
  `users.{id}` and turns the announcement into the window event
  `user-notification`. The bell and the messages icon listen with
  Alpine (`x-on:user-notification.window="$wire.refreshUnread()"`)
  -- the same pattern as the track-processing listener (never
  `#[On('echo-...')]`, which would warn on the console whenever
  `window.Echo` is missing).
- The **subscription marker** (`data-broadcast-user="<id>"`) lives
  on the shared app header, so there is exactly ONE subscription
  per page. A guest gets no marker, so a guest never opens a
  socket.
- The **poll is the FALLBACK**: the views render
  `wire:poll.15s.visible="refreshUnread"` (the bell) and
  `wire:poll.10s.visible="refreshUnread"` (the icon) ONLY when
  `App\Support\Reverb::configured()` is false -- a deployment
  without a broadcaster still moves the badges, just later and at
  the price of a request per interval.
- Coverage:
  `tests/Feature/Broadcasting/UserNotificationBroadcastTest.php`.

### The live "track finished processing" updates (Laravel Reverb)

- **The pipeline:** `ProcessTrackAudio` dispatches
  `App\Events\TrackProcessed` (`ShouldBroadcastNow`) at the END of
  `handle()`; the event broadcasts on the track's PRIVATE channel
  (`PrivateChannel('track.'.$id)` -- the constructor auto-prefixes
  `private-`, so the wire name is `private-track.{id}`); the artist's
  open track page re-renders with the waveform, without a reload.
- **The browser socket is GATED.** `resources/views/partials/head.blade.php`
  injects `window.BroadcastConfig` ({key, host, port, secure}) only for
  `@auth` **AND** `BROADCAST_CONNECTION=reverb` -- guests and the test
  suite never open a socket, which keeps the browser console clean
  (the smoke tests fail on any console output). The Echo bootstrap
  (`resources/js/broadcast/echo.js`) is a no-op without the config;
  the connect-src directive must allow the SAME origin only when the
  same condition holds -- that is why the origin builder
  (`App\Support\Csp::broadcastConnectSrc()`) reads the SAME config the
  head partial does, and why it returns `''` when broadcasting is off
  (the directive stays tight `'self'`).
- **NO `#[On('echo-private:...')]` on Livewire components.** Livewire
  v4 parses echo listeners at render time and `console.warn("Laravel
  Echo cannot be found")` on every GUEST track page when `window.Echo`
  is undefined -- one line in the console, one failed smoke test. The
  subscription is a plain JS module instead
  (`resources/js/broadcast/track-processing.js`): it looks for the
  `data-broadcast-track` marker (rendered for the persona's
  managers on EVERY track page -- a stranger 404s on a processing
  track anyway, and a guest never opens a socket), subscribes, and
  re-dispatches a `track-processed` window event; the
  view listens with `x-on:track-processed.window="$wire.$refresh()"`
  (CSP-parseable). The module re-subscribes on `livewire:navigated`
  and `Echo.leave()`s the old channel.
- **The channel is gated by the POLICY** (`TrackPolicy::broadcast` =
  `mayManageTrack`); the closure in `routes/channels.php` looks the
  track up with `Track::withoutGlobalScopes()` on purpose -- the
  channel exists for the processing window, which is exactly when the
  `processed` scope hides the track.
- **THE GOTCHA THAT COST AN HOUR: the channel closures register on the
  BOOT-TIME default broadcaster.** `Broadcast::channel()` resolves the
  default connection when `routes/channels.php` is loaded
  (`bootstrap/app.php` `channels:` line). In production
  `BROADCAST_CONNECTION=reverb` is already set at boot, so the
  closures land on the reverb broadcaster that serves the auth
  endpoint. With the test default (`null`) they land on the NULL
  broadcaster -- and swapping the config later does NOT move them;
  the auth endpoint answers 403 because its broadcaster has no
  closures. A test that exercises `/broadcasting/auth` must set
  `broadcasting.*` FIRST and then `require routes/channels.php`.
- **Two config-key traps:** the config file is `config/broadcasting.php`
  -- the keys are `broadcasting.default` / `broadcasting.connections.*`
  (NOT `broadcast.*`; a `broadcast.default` override silently does
  nothing and broadcasts vanish into the NullBroadcaster). And the
  framework ships NO `Broadcast::fake()` -- a broadcast is asserted
  with a small recording broadcaster registered via
  `Broadcast::extend('recording', ...)` plus a
  `broadcasting.connections.recording` entry (an extended driver still
  needs its connections config).
- **The docker deployment speaks `wss://ws.paxianism.com`.** The
  `reverb` service binds `REVERB_SERVER_HOST:REVERB_SERVER_PORT`
  (0.0.0.0:6001) INSIDE the stack and announces itself to the shared
  nginx-proxy front door with `VIRTUAL_HOST` + `VIRTUAL_PORT` --
  never publish 6001 raw. `REVERB_HOST`/`REVERB_PORT`/`REVERB_SCHEME`
  (`ws.paxianism.com` / 443 / https) are the BROWSER-facing values:
  Echo connects to `wss://ws.paxianism.com`, the proxy terminates TLS
  and relays to the container. `docker/resources/nginx-proxy/zz-websocket.conf`
  raises the proxy timeouts (a WebSocket idles past nginx's 60s
  default). The auth leg still hits the APP (`/broadcasting/auth`,
  session + policy); Reverb only relays frames.
- **THE CONFIG PATH IS DOUBLE-NESTED: `reverb.apps.apps.0.*`.** The
  published `config/reverb.php` wraps the app rows in a provider
  registry (`'provider' => 'config'` -- that outer `apps` array is
  what the Reverb SERVER resolves its apps through), so the intuitive
  `reverb.apps.0.key` silently reads NULL. That bug once killed the
  whole feature: the BroadcastConfig gate never passed, Echo never
  booted, and nothing worked in dev OR in docker -- while the test
  suite stayed green (the auth tests set `broadcasting.connections.*`,
  a different key). `App\Support\Reverb` (`configured()` +
  `browserConfig()`) is now the SINGLE reader of that path -- the
  head partial's gate and `Csp::broadcastConnectSrc()` both ask it.
- **In dev, `composer dev` starts Reverb.** The Reverb package
  registers `reverb:start` as an `artisan dev` process on its own --
  do NOT re-register it. What DOES bite: a queue worker started
  BEFORE the broadcasting config existed keeps `broadcasting.default
  = null` and every broadcast silently vanishes into the
  NullBroadcaster -- the page sits on the processing notice forever,
  with no error anywhere. After adding or changing the broadcasting
  config, `php artisan queue:restart` (same rule as any config
  change; see the queue-worker note under the upload pipeline).
- Coverage: `tests/Feature/Broadcasting/TrackProcessedTest.php` (the
  event's channel, the job's broadcast -- `RequiresFfmpeg` group --,
  the channel auth for manager/stranger/guest, and the CSP origin
  builder).

### The promoted tracks (the curated front page)

- A track carries an **`is_promoted`** flag (migration
  `2026_12_06_000001_add_is_promoted_to_tracks_table.php`, indexed)
  and a **`promoted_position`** (migration
  `2026_12_26_000001_add_promoted_position_to_tracks_table.php`,
  nullable). A PROMOTED track is the one an administrator puts on
  the front page the visitors see BEFORE they sign in; the position
  is its place in that curated list.
- **The FRONT PAGE and the STREAM are two pages of their own:**
  - `/` is the FRONT PAGE (`App\Livewire\Home\Index`): the
    curated list -- the PROMOTED tracks, in the administrator's
    order (`Track::promoted()` orders by `promoted_position`, the
    tracks without a place last). The heading is "Featured tracks"
    and the empty state says "No featured tracks yet. Check back
    soon." The mission HERO lives here (it is written for the
    visitor who has not signed in yet).
  - `/stream` is the STREAM (`App\Livewire\Stream\Index`): the
    feed of the latest public tracks -- the signed-in user's
    discovery feed (the header's "Stream" item points at it).
  - The two share the `<x-track-feed>` component (the cards + the
    paginator), so the two pages always look the same.
- **The front page's query is deliberately narrow:** `is_public =
  true` AND `is_promoted = true` AND the `processed` global scope
  hides the tracks whose waveform is not ready AND the
  `persona_not_blocked` global scope hides the tracks of a blocked
  persona. A track that is promoted but private (or still
  processing) never shows up there.
- **THE ADMIN PAGE `/admin/promoted`** ("Front page tracks",
  `App\Livewire\Admin\PromotedTracks`, the menu entry in
  `resources/views/layouts/admin.blade.php`) is where the list is
  curated: promote a track, take one off, and REORDER it.
  - The order is edited with drag & drop (the whole new order
    travels to the server, which persists it -- the rows are
    rendered by the server, so a drop does not move a row on its
    own). The drag & drop lives in
    `resources/js/promoted-tracks.js` (the CSP-safe build of Alpine
    can neither parse a function body in an inline expression nor
    resolve `window`).
  - Native HTML5 drag and drop does not work on a touch screen,
    so the up / down chevrons are the fallback there.
  - The action is `App\Livewire\Admin\Actions\ReorderPromotedTracks`
    and the permission is the `promote-tracks` one (the policy
    ability is `TrackPolicy::reorderPromoted`).
- **The promote button lives on the track card**
  (`resources/views/components/track-card-soundcloud.blade.php`), in
  the footer action row next to the owner-only "Edit" button. It is
  only rendered for the viewers who hold the **`promote-tracks`**
  permission (the `admin` and `super_admin` roles hold it) and it
  says "Promote" / "Promoted" depending on the state.
- The card's `wire:click="togglePromote(...)"` needs the host
  component to expose that method, exactly like the like / repost
  buttons need `toggleLike()` / `toggleRepost()`. That is what
  **`App\Concerns\InteractsWithTrackPromotion`** is for; it is used
  by every component that renders the card (stream, library tracks
  + likes, search, tags, playlists, communities and the profiles
  page -- which keeps its own like / repost implementation).
- The action is `App\Livewire\Actions\ToggleTrackPromotion`:
  - it needs the `promote-tracks` permission, and
  - it REFUSES to promote a PRIVATE track -- the front page renders
    the card (title, cover, uploader), so a private track there
    would leak exactly what its owner asked to keep private.
- The permission check in the card view is
  `auth()->user()?->hasUserPermission(UserPermission::PromoteTracks)`.
  Laratrust memoizes the lookup per request, so it costs ONE query
  per page -- not one per card.
- Coverage: `tests/Feature/Music/TrackPromotionTest.php`.

### The trending albums ("Hear what's trending")

- The front page carries the row of curated ALBUMS BENEATH the
  mission hero (a signed-in account, which sees no hero, opens
  straight on it) -- SoundCloud's "Hear what's trending". An album
  IS a playlist row (`is_album = true`, see "The albums" above),
  so the trending state lives on `playlists` too:
  `is_trending` (indexed) and `trending_position` (nullable)
  (migration
  `2026_12_29_000001_add_trending_to_playlists_table.php`).
  `is_trending` controls MEMBERSHIP of the curated list,
  `trending_position` its ORDER (`Playlist::scopeTrending()` --
  ordered by position, albums without a place last), exactly the
  shape of the promoted tracks.
- **The front page shows at most TWENTY of them**
  (`Home\Index::TRENDING_LIMIT`), in the administrator's order;
  the whole curated list lives on the explore page.
- **THE EXPLORE PAGE `/albums`** (`App\Livewire\Albums\Index`,
  route `albums.index`, on the landing layout) has TWO tabs:
  **Trending** (the default -- the whole curated list) and **All**
  (every public album, newest first), 24 albums a page. The tab
  rides in the query string (`?tab=all`) together with the page
  number, and a tab switch resets the page. The page is in the
  static part of the sitemap.
- **ONLY PUBLIC ALBUMS OF UNBLOCKED PERSONAS ARE LISTED** -- the
  home query, the explore query and the admin's "Add" picker all
  filter `is_public = true` + `persona.blocked_at IS NULL`, and
  the eager-loaded tracks are filtered through `Track`'s global
  scopes (`processed`, `persona_not_blocked`). The tile renders
  the album's artwork, title and artist, so a private album or a
  blocked persona would leak exactly what it asks to hide.
- **THE ADMIN PAGE `/admin/trending`** ("Trending albums",
  `App\Livewire\Admin\TrendingAlbums`, the menu entry in
  `resources/views/layouts/admin.blade.php`) curates the list:
  search an album, add it, take one off, and REORDER.
  - The drag & drop lives in `resources/js/trending-albums.js`
    (the `trendingAlbums` Alpine factory; the CSP-safe build of
    Alpine cannot parse a function body in an inline expression).
    The current order is read from the MARKUP (`data-album-id`)
    because the component's list is a computed property, which is
    not on the client. The up / down chevrons are the touch
    fallback.
  - The actions are `App\Livewire\Actions\ToggleAlbumTrending`
    (a new album joins at the END of the curated order; removing
    clears its position) and
    `App\Livewire\Admin\Actions\ReorderTrendingAlbums` (the ids
    are untrusted input: cast, deduped, and an id left out of the
    payload is APPENDED, never dropped; the positions are
    persisted inside a transaction).
  - **The permission is the `promote-tracks` one** (the same
    permission as the front-page tracks -- no second curation
    permission). The policy abilities are
    `PlaylistPolicy::promote` / `promoteRefusal` /
    `reorderTrending`, and the toggle REFUSES a PRIVATE album for
    the same reason the track toggle refuses a private track.
- **THE TILE** (`<x-trending-album-tile>`, shared by the front
  page row (`<x-trending-albums>`) and the explore grid via its
  `fluid` mode) is PLAY-ONLY: the cover and the title link to the
  album page, the artist to the persona, and the play button
  REPLACES the play queue with the album's public tracks and
  starts the first one.
  - The play button dispatches the `playlist-queue-replace`
    window event; the global player answers with
    `GlobalPlayer::playTracksAsQueue()` -- the server re-checks
    the visibility of every id, and the album's order is kept.
  - The payload travels as a **JSON STRING** (`idsJson: @js(json_encode($ids))`):
    the CSP-safe build of Alpine has no `JSON` global, so an array
    would need `JSON.parse` in an expression and kill the scope.
  - An album without a PUBLIC track renders NO play button (there
    is nothing to play).
- **THE FRONT-PAGE ROW IS THE APP'S OWN CAROUSEL.** The Flux Pro
  package is not installed and the free Flux ships no carousel,
  so `<flux:carousel>` + `<flux:carousel.item>` are OUR views
  (`resources/views/flux/carousel.blade.php` +
  `carousel/item.blade.php`): Flux registers
  `resources/views/flux/` under the `flux` namespace BEFORE its
  vendor stubs, so a component dropped there is resolved first.
  - The row is ONE row of slides (the old two-row grid is gone):
    a `<ul>` viewport with native scrolling (touch / trackpad
    drag for free, scroll snap, the scrollbar hidden), plus PREV
    / NEXT arrows that scroll ONE slide per press
    (`resources/js/carousel.js`, the `fluxCarousel` Alpine
    factory) and fade out at either end. On a phone the arrows
    hide -- the swipe is the only affordance it needs.
  - The arrows start **SERVER-DISABLED** (a literal `disabled`
    attribute) so nothing is clickable in the window before
    Alpine boots; the `:disabled="! canPrev"` bindings take over
    when the scope initialises. All inline expressions are plain
    property reads and method calls -- the CSP-safe grammar.
  - The scroller is focusable; LEFT / RIGHT walk the slides
    (the key handlers sit on the wrapper, where the keydown
    bubbles to). Both arrows carry an icon, a `title` tooltip
    and an `aria-label`.
  - The slide (`<flux:carousel.item>` -- a `<li>` of the
    viewport) owns the WIDTH (`w-40 sm:w-44`); the tile inside
    it renders `fluid`. The TILE'S ROOT IS A DIV (not a `<li>`):
    it must stay valid inside both the carousel item and the
    explore grid, whose container is a plain `<div>` for the
    same reason.
  - The `/albums` explore grid is UNCHANGED by the carousel.
- Coverage: `tests/Feature/Music/TrendingAlbumsTest.php` (the
  carousel structure is pinned by
  `test_the_trending_row_is_a_carousel_with_arrows`; the
  registration and the server-disabled arrows by
  `tests/Unit/JsModulesTest.php::
test_app_js_registers_the_flux_carousel_module` and
  `::test_the_flux_carousel_view_starts_with_server_disabled_arrows`).

### The research journal (Iqra Open Research)

- The scholarly publishing engine. The full design lives in
  **`docs/IQRA.md`** in the repository root -- read it before
  changing anything here.
- It is **USER-scoped**, NOT persona-scoped: a manuscript belongs
  to the ACCOUNT of the corresponding author, and the
  co-authors are named in the `authors` JSON column (they need
  no account at all). A persona is the public identity of the
  music platform; an article is the work of a person.
- **The journal is CONFIGURABLE, not coded**: the masthead, the
  ISSN, the DOI prefix, the tracks, their rubrics, the AI
  provider and the scholarly API endpoints live in
  `config/research.php` (read from the environment). The
  database holds the CONTENT, never the configuration.
- **The tables** are prefixed `research_`: `research_manuscripts`,
  `research_versions` (the revision history), `research_reviews`
  (the AI reports). The migrations are
  `database/migrations/2026_12_30_00000{1..4}_*.php`.
- **The states** are `App\Enums\Research\ManuscriptStatus`
  (draft, submitted, under_review, revision_requested, accepted,
  published, rejected). The state machine is deliberately SMALL:
  the order of the pipeline lives in the JOBS, not in the states.
- **THE ORDER OF THE PIPELINE IS THE QUEUE'S JOB.**
  `App\Jobs\Research\VerifyCitations` finishes and THEN dispatches
  `App\Jobs\Research\RunPeerReview`, so the reviewers never read
  an unverified citation. The two jobs are plain `ShouldQueue`
  jobs -- no Horizon, no Redis requirement (set
  `QUEUE_CONNECTION=redis` and they run on Redis unchanged).
- **The citation verification** distinguishes four outcomes:
  `verified`, `mismatch` (the record resolves but it is a
  DIFFERENT work -- the hallucinated citation), `not_found` and
  `pending`. An unreachable API is NOT an error: the reference is
  reported as `not_found` and the pipeline moves on.
- **The peer review** is THREE personas (methodology, literature,
  clarity), each with its own rubric from `config/research.php`.
  The report carries the MODEL and the RUBRIC it was scored
  against -- a score without its criteria means nothing. An
  answer that does not carry a score for every criterion (or a
  score outside 1-5) is DISCARDED.
- **THE AI CLIENT IS RESOLVED THROUGH THE CONTAINER.**
  `App\Providers\AppServiceProvider` binds `AiClientInterface` to
  `AiClientFactory::make()` (the configured driver, and the null
  client when there is no key). `RunPeerReview` asks the CONTAINER
  for the client, so a deployment (or a test) that binds its own
  client wins.
  - The factory must NOT look the contract up in the container
    itself: the provider binds the contract TO the factory, so a
    self-lookup recurses forever (and PHPStan exhausts its
    memory on the cycle).
  - The driver is `openai-compatible` (the default),
    `null`, or the class name of a client of your own. The client
    is the `Http` facade against `{base}/chat/completions` -- no
    `openai-php`, no `prism-php`.
- **THE PERMISSION IS `review-research`**
  (`App\Enums\UserPermission::ReviewResearch`, granted by the
  `admin` role). ONLY `app/Policies/ResearchManuscriptPolicy.php`
  reads it.
- **An unpublished manuscript is a 404**, not a 403 -- the
  existence of a manuscript must not leak.
- **The indexing is SERVER-rendered**: `Seo::forResearchArticle()`
  adds the `citation_*` and `dc.*` tags to the `citations` key of
  the SEO payload, and `resources/views/components/seo-meta.blade.php`
  renders them (a crawler does not run JavaScript). The
  structured data is a schema.org `ScholarlyArticle`.
- **The OAI-PMH endpoint is PUBLIC** (`/research/oai`) -- a
  harvester has no session, so the route lives OUTSIDE the `auth`
  group. An unknown verb is answered with the protocol's
  `badVerb` code, not an HTTP error.
- The published articles are in the sitemap's `research` part and
  in the Scout index (`config/scout.php`), with the database
  fallback through `SearchEngine::researchArticles()`.
- Coverage: `tests/Feature/Research/` (six files) and
  `tests/Feature/Policies/ResearchManuscriptPolicyTest.php`.

### Impersonation ("sign in as")

- The **`lab404/laravel-impersonate`** package (the GitHub repo
  is `404labfr/laravel-impersonate`, the Packagist package is
  `lab404/laravel-impersonate`) does the session juggling. The
  app's own layer is the authorization in front of it:
  `App\Http\Controllers\Admin\ImpersonateController` + the two
  hooks on the `User` model (`canImpersonate()`,
  `canBeImpersonated()` and `isImpersonated()`).
- **ONLY a super admin may impersonate.** The check is on the
  server (`$actor->canImpersonate()`), not just on the button in
  the admin panel. An account that is ALREADY impersonating
  somebody may not impersonate again -- otherwise an impersonated
  account that holds the role could hop from account to account.
- The routes are **POST** routes (`admin.users.impersonate`,
  `impersonate.leave`): impersonation changes the session, so it
  must not be a GET (a link an attacker could make an
  administrator click). The "leave" route lives OUTSIDE the admin
  group -- the impersonated account does not necessarily hold the
  `view-admin` permission and still has to be able to go back.
- The **admin panel** (`/admin/users`) renders the "Impersonate"
  button per row (only for a super admin, never for their own
  account, never for a suspended one).
- The **app header** shows an amber banner while the impersonation
  is running ("You are signed in as X" + "Stop impersonating").
  Without it an administrator could act -- and upload, like,
  comment -- as somebody else without noticing.
- Coverage: `tests/Feature/Admin/ImpersonationTest.php`.

### Roles and permissions (Laratrust) + the admin panel

- The package is **`santigarcor/laratrust` v9** (NOT `laratrust/laratrust`
  -- that name does not exist on Packagist). It needs Laravel 13 and
  PHP 8.3, which the project already has.
- **The enums are the source of truth.**
  `App\Enums\UserRole` (super_admin / admin / artist / listener) and
  `App\Enums\UserPermission` (view-admin, manage-users,
  disable-users, assign-roles, manage-roles, moderate-content,
  promote-tracks, reupload-tracks).
  `Database\Seeders\LaratrustSeeder` creates one `roles` row and one
  `permissions` row per case and links them -- so the database and
  the code can never drift apart. The seeder is IDEMPOTENT (it
  updates, it never truncates), so re-running it does not throw away
  the roles that were handed out.
- **The roles and the permissions are seeded by a MIGRATION, not
  only by the seeder**
  (`database/migrations/2026_12_15_000001_seed_laratrust_roles_and_permissions.php`
  calls the seeder). A database that was migrated but never seeded
  has NO `permissions` row, and Laratrust then answers "no" to
  every permission question -- the persona pages hide their
  "create" button from everybody, administrators included. That
  happened: the `manage-personas` permission was missing from a
  migrated database. `php artisan migrate` now leaves the database
  with the roles and the permissions it needs; the seeder stays for
  the times when an enum grows a new case.
  - The migration only ever ADDS rows -- its `down()` is empty on
    purpose, because dropping the roles would throw away the ones
    that were handed out to the accounts.
  - Coverage: `tests/Feature/Admin/LaratrustSeedingTest.php` (it
    seeds NOTHING and checks that the migrated database already
    has the rows).
- **The roles are stored in the database**, not on the user row: a
  user may hold several at once. `User::roleNames()`,
  `User::hasUserRole()`, `User::hasUserPermission()` and
  `User::holdsRole()` are the typed entry points.
  `holdsRole()` uses the ALREADY LOADED `roles` relation (no query);
  `hasUserRole()` goes through Laratrust's lookup.
- **`laratrust.permissions_as_gates` is OFF on purpose.** With it ON,
  Laratrust installs a `Gate::before` hook that returns `true` for
  anybody holding the permission, which silently BYPASSES the
  application's policies (e.g. `TrackPolicy::delete`). The
  permissions are checked explicitly with `hasUserPermission()`.
- **The `App\Models\Team` collision.** The app already has a
  multi-tenant `Team` model. `config/laratrust.php` points
  `models.team` at `App\Models\LaratrustTeam` (a dedicated
  subclass) because the service provider registers a `users`
  relation on EVERY configured model -- pointing it at the app's own
  `Team` would graft Laratrust's pivot relation onto it.
- **The admin panel lives at `/admin`** (four Livewire pages):
  - `/admin` -- the overview (counters + the newest accounts),
  - `/admin/users` -- the user list: search, filter by role, filter
    by status, edit the details of an account, edit the roles,
    suspend / restore an account,
  - `/admin/personas` -- the PERSONA list (`App\Livewire\Admin\Personas`):
    search by persona name / slug or by the OWNING account's name
    and email, filter by persona type and by blocked state, and the
    Block / Unblock action per row. **The owner column shows the
    OWNING ACCOUNT as plain text** (name + email, never linked) --
    this is an account surface, and account names on moderation
    surfaces are unlinked. Blocking goes through
    `App\Livewire\Admin\Actions\SetPersonaBlocked`, which re-checks
    the `moderate-content` permission on the server (a custom role
    with only `view-admin` sees the page but gets no block button
    and the action refuses). Blocked personas REMAIN listed here --
    this page is where a block is reviewed and lifted.
  - `/admin/roles` -- the roles, their permissions, create and delete
    a custom role.
  The layout is `resources/views/layouts/admin.blade.php`.
- **The panel has a proper LEFT side panel**, built with Flux's own
  sidebar components -- `<flux:sidebar>`, `<flux:sidebar.header>`,
  `<flux:sidebar.nav>`, `<flux:sidebar.group>`,
  `<flux:sidebar.item>` -- NOT with hand-rolled markup.
  - **The Flux grid gotcha applies here too** (see "The app header"
    above): the `<flux:sidebar>` and the `<flux:main>` are DIRECT
    children of the `<body>` (the slot of `<x-layouts::app.header>`
    is where the body lives), so Flux turns the body into the grid
    with the "header / sidebar / main / aside" areas. The sidebar
    declares `[grid-area:sidebar]` itself; the app header declares
    `[grid-area:header]` explicitly. Do NOT wrap the sidebar in an
    extra `<div>` -- it would lose the grid area and get
    auto-placed.
  - `sticky` makes the panel follow the scroll. Flux measures its
    own offset and pins it below the header; the `!max-h-` class
    wins over the inline `max-height` Flux sets, so the panel stops
    above the fixed player bar.
  - `collapsible="mobile"` turns the panel into an off-canvas
    drawer below `lg`. The toggle lives in a mobile-only bar above
    the content (`<flux:sidebar.toggle>`), NOT in the shared app
    header -- the header is rendered on every page and has no
    sidebar to toggle.
  - The "Laratrust panel" entry is only rendered for the accounts
    that hold `manage-roles` (the super admins).
- **The gate is the `view-admin` PERMISSION**, not a role, so a
  custom role with the same capabilities gets access too. The route
  group carries `auth`, `verified` and
  `App\Http\Middleware\EnsureUserCanAccessAdmin`.
- **The Laratrust package's own panel is mounted at
  `/admin/laratrust`** (`panel.path`), gated by the `viewLaratrust`
  gate -- which the app redefines as the `manage-roles` permission
  (the package default is "the local environment only"). The link
  lives in the panel navigation.
- **Every mutation goes through an action** in
  `app/Livewire/Admin/Actions/` that re-checks the permission on
  the server -- a hidden button is not an authorization check:
  - `SetUserRoles` -- requires `assign-roles`, refuses to change the
    actor's OWN roles, and only a `super_admin` may hand out (or
    take away) the `super_admin` role.
  - `SetUserDisabled` -- requires `disable-users`, refuses to
    disable the actor themselves, and only a `super_admin` may
    disable a `super_admin`.
  - `UpdateUserAccount` -- requires `manage-users`, edits the name,
    the username, the email, the bio and the location. The rules
    live in `UpdateUserAccount::rules()` so the component and the
    action can never disagree about what is valid; the component
    validates against its OWN property names (`editName`, ...) so
    the error bag keys match the form fields
    (`UpdateUserAccount::flattenMessages()` renames them). Only a
    `super_admin` may change the EMAIL ADDRESS of a `super_admin`
    -- changing the address of somebody else is a takeover (the
    actor would receive the password-reset mail). A new email
    resets `email_verified_at`.
  - `SetRolePermissions` -- requires `manage-roles`, refuses to
    touch the `super_admin` role, and flushes the Laratrust cache
    of every account that holds the role (otherwise a revoked
    permission would keep working until the cache expires).
  - `CreateRole` / `DeleteRole` -- custom roles only; the four
    built-in ones cannot be deleted.
- **Suspending an account** sets `users.disabled_at` (a nullable
  timestamp, migration
  `2026_12_05_000002_add_disabled_at_to_users_table.php`). A
  suspended account keeps all of its data but:
  - cannot sign in with its password -- `Fortify::authenticateUsing()`
    validates the credentials and refuses a SUCCESSFUL sign-in of a
    suspended account. The callback must NOT log anybody in:
    Fortify calls it twice (once in the two-factor middleware, once
    when it authenticates) and a side effect would sign the user in
    before the two-factor challenge.
  - cannot sign in with a passkey --
    `Passkeys::authorizeLoginUsing()`.
  - loses an open session on the next request --
    `App\Http\Middleware\EnsureUserIsEnabled` is APPENDED to the
    `web` group (see `bootstrap/app.php`). It logs the account out,
    invalidates the session and sends the visitor back to the login
    screen. The check reads an attribute that is already on the user
    model, so it costs no query.
- **New registrations get the `artist` AND the `listener` role**
  (`App\Actions\Fortify\CreateNewUser`): everybody who signs up may
  publish (the artist role carries `manage-personas` and
  `reupload-tracks`) and is a listener. The administrative roles
  (`admin`, `super_admin`) are handed out from the admin panel.
- **Bootstrapping:** on a fresh installation NOBODY holds the
  `super_admin` role, so the first one is granted from the command
  line -- `php artisan role:assign <email> super_admin`. The command
  is idempotent and refuses an unknown role or an unknown account.
  `php artisan role:list` prints the roles and who holds them.
- **The artist role is visible to the public:** the profile header
  shows an "Artist" badge (both the banner and the stacked hero).
- The "Admin" entry of the header's overflow popup only shows up for
  the accounts that hold `view-admin`.
- **The account edit modal has TWO quota fields**: the audio
  storage limit (in hours, `data-test="admin-account-storage-input"`)
  and the **persona limit** (a count,
  `data-test="admin-account-personas-limit-input"`). The persona
  limit is the `users.personas_limit` column -- how many personas
  the account may own; **0 means unlimited** (the same convention as
  the storage limit), and the default is 5. The rules live in
  `UpdateUserAccount::rules()` and the field shows how many
  personas the account owns right now.
  - A computed property is NOT automatically available in the view:
    `editingAccountPersonasUsed` has to be passed explicitly in
    `Users::render()` (Livewire v4 does not expose computed
    properties as plain view variables).
- Coverage: `tests/Feature/Admin/AdminPanelTest.php`.

## The policies (the authorization layer)

Every "may this account do this to this record?" question is
answered by a **Laravel policy** in `app/Policies/`. The Livewire
components, the Blade views, the action classes and the controllers
ask the policy -- they never read a role, a permission or an owner
column themselves.

- **The base class** is `App\Policies\Policy` (abstract, with
  `HandlesAuthorization`). It carries the two shared domain rules:
  `managesPersonaContent()` (may publish on this persona) and
  `managesPersonaProfile()` (may edit this persona's public
  profile), plus `permits()` (does the account hold this platform
  permission).
- **The three layers**, in the order they are consulted:
  1. RBAC storage -- Laratrust (`App\Enums\UserPermission`) and the
     per-persona / per-community / per-team role ladders. The policy
     READS them; nothing else does.
  2. Domain rules -- the policy: what the role means for THIS
     record (ownership, visibility, state).
  3. Enforcement -- the routes (`can:` middleware), the Livewire
     components (`Gate::forUser($actor)->allows(...)` /
     `->authorize(...)`) and the Blade views (`@can`).
- **There is NO blanket super-admin bypass.** No `Gate::before()`
  hook returns `true` for a super admin. The admin plane has
  counter-rules that such a bypass would cancel (only a super admin
  may change another super admin's email address, nobody may change
  their own roles, `TrackPolicy::delete` stays owner-only). The
  permissions that DO reach beyond one account are granted
  explicitly, in `UserPolicy` and `RolePolicy`.
- `laratrust.permissions_as_gates` is OFF on purpose: with it ON,
  Laratrust installs a `Gate::before` hook that would silently
  bypass the application's own policies.

### The rules of the layer

- **Only a policy reads a permission or a role.** A component, an
  action or a Blade view that needs the answer asks the policy. The
  audit's guard: `grep -rn "hasUserPermission\|hasUserRole" app/
  resources/views/` must only hit `app/Policies/`, `app/Enums/` and
  `App\Models\User` (the model's own helpers).
- **The policy decides, the component reacts.** The policy answers
  yes or no; the component picks the reaction:
  - a page that must not confirm the existence of a record answers
    with a **404** (a private track, a blocked persona, somebody
    else's conversation);
  - a mutation answers with a **403** (`AuthorizationException`) or
    with the historical **silent no-op** (a guest's like button).
  The visibility-only components therefore ask the policy and then
  `abort(404)` -- they do not re-implement the rule.
- **The refusal reason lives in the policy too.** An action that
  wants a specific message asks the policy for it
  (`app(UserPolicy::class)->assignRolesRefusal($actor, $target)`),
  so the message can never drift away from the rule. The ability is
  built on the refusal method
  (`assignRoles()` === `assignRolesRefusal() === null`).
- **An optional target answers two questions.** `UserPolicy::update`,
  `disable`, `assignRoles` and `impersonate`, and
  `PersonaPolicy::block` and `assignMember` take an optional target:
  without one the ability answers the CAPABILITY ("may this actor
  manage accounts at all?" -- the flag behind a button), with one it
  answers the per-record question.
- **A guest-capable ability takes a `?User`.** Laravel's gate only
  calls a policy for a null user when the first parameter is
  nullable, so `TrackPolicy::like`, `repost`, `queue`, `listen` and
  `comment` (and `ArticlePolicy::repost`) declare `?User $user`.
  An ability with a non-nullable `User` simply answers "no" for a
  guest.

### The inventory

| Policy | Owns |
| --- | --- |
| `TrackPolicy` | view, delete, update, replaceAudio, promote, viewStats, comment, retryProcessing, like, repost, queue, listen, viewAny |
| `PlaylistPolicy` | view, update, delete, addTrack, removeTrack, reorderTracks |
| `PersonaPolicy` | view, create, update, editProfile, publish, activate, delete, manageTeam, transferOwnership, follow, block, assignMember, moderate |
| `ArticlePolicy` | view, update, delete, repost |
| `EventPolicy` | view, update, delete |
| `CommunityPolicy` | view, create, update, post, comment, vote, subscribe, moderate, pinPost, lockComments, removeContent, banUsers, viewModLog, viewBanned, manageMods |
| `CommunityPostPolicy` | view, delete, comment, vote |
| `CommunityCommentPolicy` | view, vote, delete |
| `UserPolicy` | viewAny, view, update, changeEmail, create, disable, assignRoles, grantSuperAdmin, impersonate, message, viewAdmin |
| `RolePolicy` | create, update, assignPermissions, delete |
| `MessengerThreadPolicy` | viewAny, view, reply, markAsRead |
| `MessengerMessagePolicy` | delete |
| `NotificationPolicy` | viewAny, update, delete |
| `LikePolicy`, `RepostPolicy`, `FollowPolicy`, `CommentPolicy`, `PlayQueueItemPolicy`, `ListenPolicy` | the social verbs and their records |
| `TeamPolicy` | the starter kit's teams (view, update, leave, addMember, updateMember, removeMember, inviteMember, cancelInvitation, delete) |

### The public surfaces

Two kinds of page, and the difference is deliberate:

- **Public by design** -- they show public content only, so they
  need no policy: `About`, `Install`, `Legal\Terms`,
  `Legal\Policy`, `Auth\AuthModal` (the "sign in to continue"
  modal), `Search\Index`, `Stream\Index` and `Tags\Show`. They
  filter on `is_public` themselves and the search engine leaves the
  blocked personas out.
- **Visibility-only** -- they show a record that may be private, so
  they ask the policy and answer with a 404:
  `Profiles\Show` (`PersonaPolicy::view`), `Tracks\Show`
  (`TrackPolicy::view`), `Articles\Show` (`ArticlePolicy::view`),
  `Playlists\Show` (`PlaylistPolicy::view`),
  `Communities\Show` (`CommunityPolicy::view`) and
  `Messages\Show` (`MessengerThreadPolicy::view`).
  A **private track stays private**: the page, the audio stream and
  the embed all 404 for a non-owner.
- The **library, notifications, messaging and account-menu**
  surfaces ask the policy whether the account may open them at all
  (`TrackPolicy::viewAny`, `NotificationPolicy::viewAny`,
  `MessengerThreadPolicy::viewAny`, `UserPolicy::viewAny`) instead
  of aborting on `Auth::id() === null` -- the route's `auth`
  middleware and the policy now answer the same question the same
  way.

### The locked properties

The ids that arrive from the browser are `#[Locked]` where the
server sets them, and every action that takes one re-queries the
record and asks the policy:

| Component | Locked |
| --- | --- |
| `Admin\Users` | `$editingUserId`, `$editingAccountId` |
| `Admin\Personas` | `$membersPersonaId`, `$assignPersonaId` |
| `Admin\Roles` | `$editingRoleId` |
| `Tracks\Show`, `Communities\Posts\Show` | `$replyToCommentId` |
| `Profiles\Show` | `$editingEventId` |
| `Tracks\LyricsModal`, `Tracks\ShareModal`, `Communities\PostTrackToCommunityModal` | `$trackId` |
| `Communities\Submit`, `Communities\Settings`, `Communities\Banned`, `Communities\ModLog`, `Communities\Show`, `Tracks\Stats` | the community / track ids |

`#[Locked]` cannot be used on a property that is bound with
`wire:model` (Livewire refuses it) -- `Admin\Personas::$assignUserId`,
`Articles\Editor::$trackId` and
`Communities\PostTrackToCommunityModal::$selectedCommunityId` are
form input, so the SERVER validates them instead (the pinned track
of a community post has to be a track the poster may see).

### The teams

The starter kit's teams are policy-driven too: the pages in
`resources/views/pages/teams/` authorize every mutation with
`Gate::authorize('update', $team)` and friends, and
`App\Http\Middleware\EnsureTeamMembership` is the coarse gate in
front of the team-scoped routes. `TeamPolicy` extends the same
`App\Policies\Policy` base as the rest.

### The tests of the layer

The layer has its own suite in `tests/Feature/Policies/`:

- **`PolicyTestCase`** (the abstract base) -- `userWith()`,
  `userWithoutPermissions()`, `superAdmin()`, `allows()`,
  `assertAllows()`, `assertDenies()`.
- **One file per domain** -- `TrackPolicyTest`,
  `PersonaPolicyTest`, `UserPolicyTest`, `RolePolicyTest`,
  `CommunityPolicyTest`, `PublishedContentPolicyTest` (the playlist,
  the article and the event), `PrivateSurfacePolicyTest` (the
  messenger and the notifications), `TeamPolicyTest`. Each file
  covers the FOUR scenarios: the authorized owner, the authorized
  non-owner, the account without the permission, and the super
  admin (where a blanket bypass WOULD apply -- and does not).
- **`UnauthorizedActionTest`** -- the "wrong user changes nothing"
  tests. They call a Livewire action the way a hostile browser
  would (a record of somebody else, a hand-crafted argument) and
  assert that nothing changed. Note the harness caveat: an
  exception thrown inside `Livewire::test()->call()` is NOT seen by
  `$this->expectException()` -- use `assertForbidden()` or call the
  action directly.
- **`PolicyLayerTest`** -- the guards of the layer itself. It fails
  the build when a component, an action, a controller or a Blade
  view reads a role or a permission (only `app/Policies/`,
  `app/Enums/` and `App\Models\User` may), when a view uses
  `@permission` instead of `@can`, when a policy does not extend
  `App\Policies\Policy`, when a policy carries a `before()` bypass,
  and when the gate is asked for an ability that NO policy
  implements (a typo in an ability name is otherwise invisible: the
  gate answers "no" and the control silently disappears).

## Testing

- Two suites: `tests/Unit` and `tests/Feature`. PHPUnit runs both by default.
- Tests run against the dedicated test database at
  `database/database.testing.sqlite` (NOT `:memory:` and NOT the dev
  database at `database/database.sqlite`). The wiring is in
  `phpunit.xml`; the regression guard pinning this contract is
  `Tests\Unit\TestingDatabaseConfigTest`. See the **Test database
  policy** block below for the full rationale and the rules every
  agent must follow.
- Drivers in `phpunit.xml`: `array` cache/session, `MAIL_MAILER=array`,
  `QUEUE_CONNECTION=sync` (so jobs run inline by default — use
  `Bus::fake()` / `Queue::fake()` to assert dispatch without running).
- **Always run** `composer test` (or at minimum `composer lint:check &&
  composer types:check && php artisan test`) before considering a change done.
- When adding a test for a change, place it in the suite that matches its
  scope: pure logic → Unit, HTTP/Livewire/DB flows → Feature.

### The browser smoke tests (the console guard)

- `tests/Browser/PublicPagesSmokeTest.php` opens the **public** pages
  of the application in a real (headless) browser and fails when a
  page writes to the console or throws an uncaught JavaScript
  exception:
  - the core pages (`/` , `/stream`, `/communities`, `/about`,
    `/install`, `/search`, `/login`, `/register`, `/terms`,
    `/privacy`, `/sitemap.xml`);
  - **every page the sitemap lists** (the static pages, the personas,
    the tracks, the playlists, the articles, the communities) — the
    sitemap is the application's own list of public pages.
- The suite runs with **Pest** (`pestphp/pest` + 
  `pestphp/pest-plugin-browser`), which drives **Playwright**:
  ```bash
  composer test:browser          # the browser suite
  ./vendor/bin/pest tests/Browser/PublicPagesSmokeTest.php --trace
  ```
  The Playwright binaries are needed once:
  ```bash
  npx playwright install chromium
  ```
- The plugin serves the application **in-process** (no `php artisan
  serve`) and starts the Playwright server itself.
- The plugin collects `console.log` and the uncaught exceptions — the
  Alpine expression errors of the CSP-safe build are among them
  (Alpine re-throws them). It does **not** collect `console.warn` and
  `console.error`, so `Tests\Support\BrowserSmoke::visitWithConsolePatch()`
  patches the console (an init script + a reload) and the third test
  checks them. The browser's own complaint about the font preloads is
  in the allow list (`BrowserSmoke::isAllowedMessage()`).
- **This is the guard for the CSP-safe Alpine build**: an expression
  the CSP parser cannot evaluate fails the whole Alpine scope, and
  the ONLY sign of it is a line in the console.
- The plugin saves a screenshot of the page when an assertion fails
  (`Tests/Browser/Screenshots/` — gitignored).

### Test database policy

**The ONLY database the test runner is allowed to touch is
`database/database.testing.sqlite`. Never point the test env at the
dev database, a production database, or `:memory:`. Never run a
migration / seeder / factory during a test against any database other
than the test file.**

Why this matters
- The dev DB at `database/database.sqlite` holds whatever the
  developer was last working on — seeded users, partial migrations,
  manually-edited rows. If a test run `migrate:fresh`'d that file,
  every developer's local state would be wiped on every `composer
  test`.
- A production DB pointed at the test env would be the worst kind of
  silent data loss: tests that look correct but operate on live
  data.
- `:memory:` hides a real class of cross-connection / transaction-
  visibility bugs that the file-based test DB surfaces.

Rules every agent must follow
- **Never override `DB_DATABASE` to the dev path in a test.** If you
  need data the test setUp didn't create, build it with factories
  in the test itself — that's what `RefreshDatabase` is for.
- **Never run a `migrate`, `migrate:fresh`, `db:seed`, or any
  artisan command that writes to a database without first
  confirming the connection is the test one** (`config('database.
  connections.sqlite.database')` must end with
  `database.testing.sqlite`). The test file is gitignored; the dev
  file is gitignored but **yours**.
- **Tinker / REPL queries during a debugging session that touches
  the DB must use the test file**, not the dev file. A
  `DB::table('users')->get()` from the wrong connection can read
  the developer's seeded data, which is the first step toward
  corrupting it. If you must inspect the dev DB, do it explicitly
  via `DB::connection('dev')` after wiring up a second connection
  in `config/database.php` — do not silently flip the default.
- **The `RefreshDatabase` trait is sufficient to reset state between
  test runs.** It runs `migrate:fresh` on the test file on the
  first test of each process; do not invent your own reset
  mechanism that might point at the wrong file.
- **If a new test genuinely needs a second database** (e.g. to
  exercise cross-connection logic), declare it in
  `config/database.php` as a new connection name and register the
  test schema in `RefreshDatabase::connectionsToTransact()`. Do not
  repurpose the dev file.
- **The `.env.testing` file is the safety net.** The moment
  `APP_ENV=testing`, Laravel loads `.env.testing` instead of `.env`,
  and that file points at `database/database.testing.sqlite`. A
  stray `APP_ENV=testing php artisan migrate` (or a tinker, or a
  seeder run by hand) can therefore never touch
  `database/database.sqlite` -- the developer's own work. PHPUnit's
  `<env>` entries still win over it.
- **The contract is pinned by `Tests\Unit\TestingDatabaseConfigTest`.**
  If a PR moves the test DB back to `:memory:`, points it at the
  dev path, or narrows the gitignore, that test fails in CI
  before the user notices.

- **Livewire + `expectException` gotcha:** `$this->expectException(...)` does
  NOT see exceptions thrown inside `Livewire::test(...)->call(...)` — the
  testing harness catches them. To observe a thrown exception from a
  component method, bypass the harness via `$component->instance()->method(...)`
  (see `TeamInvitationTest::test_accepted_team_invitations_cannot_be_accepted_again`
  for the canonical pattern). The same applies to Livewire actions — the
  exception is caught by the harness and only surfaces in
  `Session::get('errors')`; call `$action->method()` directly in the
  test if you need the exception to throw.
- **Livewire action return types:** `Livewire::test()->assertRedirect()`
  takes a **string** URL (not a `Closure`). Use
  `->assertRedirect(route('home'))` not `->assertRedirect(fn () => ...)`.
- **Livewire action → Volt-style helper:** Volt-style "Actions" under
  `App\Livewire\Actions\` are just invokable classes — they do not
  extend Livewire's `Component`. Test them directly: `new ToggleTrackLike`
  in `setUp`, call `(new ToggleTrackLike)->toggle($track)` under
  `$this->actingAs($user)`. They should never be the only place auth is
  checked — the Livewire component also calls them, so the action
  should be safe to invoke with a guest (silent no-op or thrown
  `ValidationException`).
- **Storage in feature tests:** use `Storage::fake('public')` for upload
  tests that don't actually need real files on disk (the fake disk
  accepts `assertExists`/`assertMissing` checks). For tests that need
  real files (e.g. anything shelling out to ffmpeg/ffprobe, or tests
  that hit `AudioStreamController` which reads from the real disk), write
  to the real `public` disk and clean up in `tearDown()`. Make sure
  parent directories exist first via `Storage::disk('public')->makeDirectory(dirname($path))`
  before writing — the public disk does not auto-create directories
  unlike `Storage::fake('public')`.
- **Route resolution in tests:** `route('audio.stream', ['track' => $track->slug])`
  works even for private tracks because the controller returns 404 itself
  — the test exercises the controller's logic, not the route's middleware.
- **`RequiresFfmpeg` group:** tests that integrate with the real
  ffmpeg/ffprobe binaries are tagged `#[Group('RequiresFfmpeg')]`.
  `phpunit.xml` excludes this group by default; tests additionally
  self-skip in `setUp()` if ffmpeg isn't on `$PATH`. To run them locally:
  `php artisan test --group=RequiresFfmpeg`.
- Use factories in `database/factories/`. Refresh / migrate fresh is handled by
  the base TestCase using `RefreshDatabase` traits — check existing tests for
  the project's preferred pattern before adding a new one.
- **EVERY Feature test that touches the database must `use
  RefreshDatabase`.** The base `Tests\TestCase` does *not* apply the
  trait, so a Feature test that omits it writes its rows **committed**
  and they persist in `database/database.testing.sqlite` for the rest
  of the PHPUnit process. `User`'s `creating` hook derives `username`
  from the factory's randomly generated `name`, so a leaked "Alice …"
  or "Bob …" user silently breaks the prefix-search assertions in
  `TracksShowTest::test_search_users_returns_matching_users` — a
  flake that is random per run and looks like an unrelated failure.
  This actually happened: `tests/Feature/Layout/AppearanceToggleTest.php`
  created users without the trait. Both the leaker (the missing trait)
  and the victim (the search test) have been hardened.

## Static Analysis (Larastan)

- Level **7** — strict. New code must not introduce new errors.
- Analyse paths: `app/`, `bootstrap/app.php`, `config/`, `database/`,
  `routes/`.
- Include Larastan stubs from `vendor/larastan/larastan/extension.neon` and
  Carbon stubs.
- Use **generics on Eloquent relationships** to keep phpstan happy — see the
  patterns under "Conventions specific to this codebase" above. If phpstan
  complains about a relationship, add the generic `@return` rather than
  ignoring it.

## Working With the Codebase

When making changes, follow this order:

1. **Read before writing.** Open the relevant model, action, Livewire
   component, and its test before editing. Match the existing style.
2. **Make the smallest viable edit that solves it, without over-engineering.**
3. **Run gates locally** — at minimum `composer lint` then `composer
   types:check` then `php artisan test` (or just `composer test`).
   **Never run the FINAL full test suite (`php artisan test` /
   `composer test`) until the user tells you to commit.** Targeted
   runs (`php artisan test tests/Feature/Music/SomeTest.php`, a
   single class or group) are always fine while you work -- it is
   the whole-suite run (2,000+ tests, several minutes) that waits
   for the explicit go-ahead. The user decides when the change is
   ready to commit; the full suite runs then, just before the
   commit.
4. **Add or update tests** for any behavioural change. Bug fixes should
   include a regression test.
5. **Never commit secrets.** `.env` is gitignored; the repo ships
   `.env.example` with safe defaults.

### Things to avoid

- Don't add new top-level dependencies without checking whether the
  functionality already exists in Laravel, Fortify, Livewire, Flux, or the
  starter kit.
- Don't introduce a SPA router or separate JS framework — Livewire + Flux is
  the UI layer.
- Don't bypass the team-scoped URL pattern; new team-aware routes belong
  inside the `{current_team}` group in `routes/web.php`.
- Don't switch the default DB away from SQLite for local dev unless the task
  explicitly asks for it.
- **Don't point the test environment at any database other than
  `database/database.testing.sqlite`.** Specifically: never
  `:memory:`, never the dev `database/database.sqlite`, never a
  production / staging URL, never a remote server. The test env
  writes and reads the test file; the dev env is a separate file
  that the test runner must never touch. See **Test database
  policy** in the Testing section for the full rule set.
- Don't disable or lower Larastan/Pint to make errors go away — fix the code
  or add the missing generics/PHPDoc.
- Don't edit files inside `vendor/` or `node_modules/`.

## Environment

- `.env.example` is the source of truth for local config. It defaults to
  SQLite, the `database` session/cache/queue drivers, and `log` mailer.
- Local URL is `http://localhost:8000`.
- Default Vite app name is read from `APP_NAME`.
- `npm run build` (Vite Plus) bundles `app.css` + `app.js` + `passkeys.js`
  into `public/build/`. `app.js` is the entry for Livewire + Alpine
  initialisation; it also imports `wavesurfer.js` and assigns it to
  `window.WaveSurfer` so inline Alpine data components can use it.
- **Favicons** live in `public/` and are wired up in
  `resources/views/partials/head.blade.php`: `favicon.ico` (16x16 +
  32x32), `favicon-16x16.png`, `favicon-32x32.png`,
  `apple-touch-icon.png` (180x180), the Android / PWA pair
  (`android-chrome-192x192.png`, `android-chrome-512x512.png`) and
  `site.webmanifest`. The set was generated with favicon.io.
  `public/site.webmanifest` is a **static** file, so its `name` /
  `short_name` are a snapshot of `APP_NAME` — update them by hand if
  the app is renamed. There is intentionally no SVG favicon: the
  starter kit's `public/favicon.svg` (Laravel mark) was removed, and
  modern browsers would otherwise have preferred it over the PNGs.

### Stale `public/hot` file (blank-page incident)

**Symptom:** every page (landing, login, everything) renders as
unstyled raw markup — no CSS, no JS, no header styling. The HTTP
status is still `200`, so `curl` and the test suite look healthy.

**Cause:** Laravel decides between "dev server" and "built" asset URLs
purely by checking whether `public/hot` exists. The dev server writes
that file on start-up and removes it on a *graceful* shutdown. If the
server is killed abruptly (SIGKILL, closed terminal, reboot, a crash
inside Vite Plus) the file survives and every page points its
`<link>` / `<script>` tags at a port nobody is listening on. The
browser then loads no stylesheet and no script at all.

Note that `vp dev` spawns the real Vite server as a **child
process** — killing the `vp dev` wrapper does not stop the child, and
killing the child with `SIGKILL` leaves the hot file behind.

**Fix in this codebase:** `App\Support\Vite` (bound in
`AppServiceProvider::register()` in place of
`Illuminate\Foundation\Vite`) probes the dev server before trusting
the hot file. If nothing is listening on the URL in the hot file it
falls back to the built manifest, so the app keeps working with the
last build's assets instead of going blank. It deliberately does
**not** delete the hot file — the server may still be booting, and a
transient hiccup must not drop the developer out of hot-reload mode.
A throttled warning is written to the log instead.

`tests/Feature/Layout/StaleViteHotFileTest.php` pins the behaviour:
a hot file pointing at a dead port must not blank the page, and a hot
file pointing at a live port must still be used.

**Manual recovery when you hit it:**

```bash
rm -f public/hot      # drop the orphaned hot file
npm run build         # refresh public/build with the latest CSS/JS
```

### Dark / light mode (four sources of truth)

**Symptom:** the user picks light mode, presses a button in the
header (any navigation), and the app flips to dark mode.

**Cause:** the Flux library keeps its own reactive appearance state
and registers this handler inside its `alpine:init` block:

```js
Alpine.effect(() => { t(e.appearance) }),
document.addEventListener("livewire:navigated", () => { t(e.appearance) }),
```

`e.appearance` is initialised to
`localStorage.getItem("flux.appearance") || "system"`. While it is
`"system"`, `t("system")` calls `applyAppearance("system")`, which
**clears `localStorage.flux.appearance`** and repaints the page
from `prefers-color-scheme`. So on a dark-OS machine every
`wire:navigate` transition flips the whole app to dark.

**The three places the mode is stored — they MUST agree:**

| Where | Key / property | Written by |
| --- | --- | --- |
| our own | `localStorage['flux-appearance']` | the toggle + the anti-flicker script |
| Flux's | `localStorage['flux.appearance']` | the toggle + `applyAppearance()` |
| Flux's | `window.Flux.appearance` (the reactive) | **the toggle + the anti-flicker script** |
| the SERVER's | the `paxianism-appearance` cookie | the toggle + the anti-flicker script |

**The white flash on `wire:navigate` (the fourth source):**

Livewire's navigate swap syncs the `<html>` element's attributes
with the page it fetches:

```js
// Livewire's replaceHtmlAttributes()
Array.from(current.attributes).forEach(attribute => {
    if (! fetched.hasAttribute(attribute.name)) current.removeAttribute(attribute.name)
})
```

The `dark` class is added by JavaScript at runtime, so the fetched
page's `<html>` tag carried NO `class` attribute — and Livewire
therefore **REMOVED** the live `dark` class for the duration of the
swap. The new content is inserted (and style-computed) inside that
window, so it paints in light mode: a white flash behind the tabs
and on the track cards, whose borders then animate back to dark
(the cards carry Tailwind's `transition` class).

**The fix: the server renders the `class` attribute.** Every layout
renders `<html ... class="{{ \App\Support\Appearance::htmlClass() }}">`
and `App\Support\Appearance` reads the `paxianism-appearance`
cookie — the client MIRRORS the mode into that cookie (the
anti-flicker script on every paint, the toggle on click, and a
`prefers-color-scheme` listener so an OS theme change keeps it in
sync). The fetched page then carries `class="dark"`, Livewire keeps
the class, and the new content is never painted light.

Two consequences to remember:

- The cookie is written by JavaScript, so it is **not encrypted**.
  It is listed in `EncryptCookies::except()` in `bootstrap/app.php`
  — otherwise the middleware drops the value.
- In tests the cookie must be sent with
  `$this->withUnencryptedCookie(...)`, NOT `withCookie(...)`:
  `withCookie()` encrypts the value, and since the cookie is on the
  exception list the middleware never decrypts it again.

`tests/Feature/Layout/AppearanceServerRenderTest.php` pins all of
it.

**The contract:**

1. `resources/views/components/appearance-toggle.blade.php` writes
   all four, **in this order**: flip the class → write
   localStorage (and the cookie) → sync `window.Flux.appearance`. The order matters:
   commit `6cd3c19` did the reactive assignment first and it broke
   the toggle (the assignment aborted the rest of the handler, so
   localStorage was never written); `4310ed4` reverted it. Doing
   the sync LAST, inside a `try/catch`, cannot break the toggle.
2. `resources/views/partials/head.blade.php`'s MutationObserver is
   the safety net for a mode picked elsewhere (e.g. the Appearance
   settings page, which binds `x-model="$flux.appearance"`). It
   syncs `window.Flux.appearance` **before** its
   `shouldBeDark === currentlyDark` early return — after it, the sync
   would be skipped in exactly the state that matters (the class is
   already right but Flux still thinks `"system"`).

**Do NOT reintroduce the old anti-patterns** (both have been tried
and reverted):

- Calling `Flux.applyAppearance(...)` from a click handler — that
  method is replaced by a reactive object on `alpine:init`, so it
  throws `TypeError: Flux.applyAppearance is not a function`.
- Relying on a `livewire:navigated` listener registered from the
  inline head script — the Flux library registers its own listener
  on `alpine:init`, which runs LATER, so ours loses the race. The
  MutationObserver is the right tool (its callback runs in a
  microtask, after every synchronous listener on the task).

**Blade trap:** the anti-flicker script and the toggle's `x-data`
are LITERAL output, not Blade comments. Any `@`-prefixed word in
them is parsed as a Blade directive — `@persist` inside a JS
comment once terminated the script early and silently disabled the
MutationObserver (see commit `42fb971`). Write "persist" instead.

**Where the toggle lives (per breakpoint and auth state):**

- A **guest** gets the bar toggle at EVERY width — they have no
  account popup, so the bar is their only surface. The bar toggle
  is wrapped in a CLASSLESS `<div>` for them (`AppearanceToggleTest`
  pins the classless wrapper with a regex, not an exact string —
  the rendered markup carries whitespace between the divs).
- A **signed-in user** gets the bar toggle only from `md` UP
  (`<div class="hidden md:block">` around the `x-persist` block).
  Below `md` the toggle moves into the account popup
  (`overflow-menu.blade.php`, `data-test="appearance-toggle-menu"`,
  `md:hidden`): a menu item with `x-data="appearanceToggle"` +
  `x-on:click="toggle()` — the SAME Alpine factory as the bar
  button, so the click writes all four persistence sources exactly
  like the bar does. The sun/moon icons and the "Dark mode" /
  "Light mode" label swap on `dark:` classes (the row's own
  visibility is `md:` — the two must not be confused).
- **Flux attribute gotcha:** `flux:menu.item` MERGES the caller's
  classes into its own and puts `class` FIRST, before
  `data-test="appearance-toggle-menu"` — so a test regex must match
  `class="[^"]*md:hidden"[^>]*data-test="appearance-toggle-menu"`,
  not the reverse order.
- The element in the bar stays in the DOM even when hidden (CSS
  only), so the anti-flicker MutationObserver keeps working at
  every width.

`tests/Feature/Layout/AppearanceToggleTest.php` pins all of this.

## Useful Entry Points

- `bootstrap/app.php` — middleware, routing, exception JSON rendering
  (`api/*` or JSON-expecting requests).
- `routes/web.php` — public + team-scoped routes.
- `routes/settings.php` — Fortify-driven settings pages.
- `app/Models/User.php` — auth model, teams relation, Fortify wiring.
- `app/Models/Team.php` — canonical example of the project's model
  conventions (attributes, generics, soft deletes, route key).
- `app/Models/Track.php` — canonical music-model example (fillable
  attributes, route key by slug, counter-cache events, `isProcessed()`
  helper).
- `app/Enums/UserRole.php` + `app/Enums/UserPermission.php` — the
  roles and permissions of the platform; the enums the seeder and the
  admin panel read.
- `app/Livewire/Admin/Users.php` + matching Blade — canonical
  admin-panel page (search + filters + a modal, every mutation
  delegated to an action that re-checks the permission).
- `app/Livewire/Tracks/Show.php` — canonical Phase 3 Livewire page
  (art + metadata + like/follow/delete + comments + waveform preview
  + dispatch `track-selected` to the global player).
- `app/Livewire/Player/GlobalPlayer.php` + matching Blade — canonical
  example of the Livewire-data-layer + Alpine + WaveSurfer.js
  integration pattern.
- `app/Http/Controllers/AudioStreamController.php` — canonical
  `response()->file()` + visibility check + Symfony `BinaryFileResponse`
  auto-Range support.
- `app/Jobs/ProcessTrackAudio.php` — canonical ffmpeg/ffprobe Process
  integration (Symfony Process directly, not a wrapper).
- `app/Models/PlayQueueItem.php` + `app/Livewire/Actions/AddToQueue.php`
  et al. — canonical "now playing" / "up next" queue pattern: one
  DB row per (user, track) with `position`, Alpine-mirrored into
  the global player for auto-advance on `finish`, Livewire
  `wire:click` actions for add/remove/reorder. The Alpine mirror
  is via `$watch('$wire.queue', ...)` in
  `resources/js/player/global-player.js`.
- `app/Support/SearchEngine.php` — the search SERVICE: it runs the
  query through Scout (Typesense) and falls back to the database when
  the search server is unreachable.
- `app/Player/PlayQueue.php` — the queue SERVICE. It has two
  backends and picks the right one:
  - a **signed-in user** -> the `play_queue_items` table (one row
    per user-track, ordered by `position`); it survives hard
    refreshes and follows the user across devices.
  - a **guest** -> the SESSION, under `play_queue.track_ids`, as an
    ordered list of track ids. A guest has no account, so there is
    nothing to key a database row on -- but a visitor who builds a
    queue expects it to survive the navigation (and a refresh)
    while they browse.
  - The panel's remove / move buttons send the "queue item id"
    back: the `play_queue_items.id` for a signed-in user, the TRACK
    id for a guest. The two id spaces never mix.
  - The guest copy is forgotten as soon as a signed-in user reads
    the queue (`forgetSessionQueue()`), so it cannot come back when
    they sign out again.
  - **Only VISIBLE tracks may be queued.** `GlobalPlayer` filters
    the ids through `visibleTrack()` / `visibleTracks()` (one query
    for the whole batch): a private track belongs to its owner
    only, and the queue panel renders the track's title and cover.
    A guest therefore cannot queue somebody else's private track
    and read its title.
  - "Save as playlist" needs an account, so the button is only
    rendered for signed-in visitors (`openSavePlaylistForm()` and
    `saveQueueAsPlaylist()` refuse a guest).
- **The now-playing track is always the FIRST entry of the
  queue.** The queue is ordered "now playing, then up next", so
  the next / previous buttons walk it from the current track.
  The invariant can break in two ways: the user pressed "Clear"
  (the queue is emptied on purpose), or they removed the
  now-playing entry. When the queue is NOT empty but the
  now-playing track is missing from it, `currentIndex` is -1 and
  both buttons silently become no-ops. So the player restores the
  invariant itself: `_restoreQueueInvariant()` (in
  `resources/js/player/global-player.js`) calls
  `$wire.call('playTrackInQueue', currentTrack.id)` and the server
  puts the track back at the front. **An EMPTY queue is left
  alone** -- that is what "Clear" means.
- **"Clear" empties the panel completely.** The queue list is
  empty AND the "now playing" strip at the top of the panel is
  hidden (`x-show="... && queue.length > 0"`), so the panel shows
  nothing but its empty state. The strip only appears when the
  queue still holds OTHER tracks and the playing one is missing
  from it.
- **The "previous" button is a TWO-STEP button.** The first
  press sends the playhead back to the **beginning of the track
  that is playing**; the second press goes to the **previous track
  in the queue**. The `_previousRestarted` flag remembers that the
  first press already happened -- without it every press would
  restart the track and the user could never go back. The flag is
  reset in `load()`, so every new track starts the two-step cycle
  over. The restart only moves the playhead (`_seekToStart()`): a
  paused track stays paused. When the current track is the first
  in the queue there is no previous track, so the press restarts
  it again.
- **A queue advance starts the track from 0.** The next button,
  the previous button and the auto-advance on 'finish' call
  `load(track, { fromQueue: true })`, which sets
  `_startFromZero`. (`load()`'s signature has NO default value
  for `options` on purpose: the unit tests walk the braces of the
  method body, and a `= {}` default in the signature would end
  that walk early.) The wavesurfer's 'ready' handler then skips
  the per-track resume position AND clears it
  (`_clearPosition(trackId)`), so the track does not jump back to
  the old point later either.
  A DELIBERATE play (a track card's play button, the "now
  playing" strip) keeps the resume behaviour -- that is the
  whole point of the saved positions.
- **A resume position belongs to the track the wavesurfer
  PLAYS, never to `this.currentTrack`.** The position helpers
  take the track id as an argument
  (`_loadPosition(trackId)`, `_savePosition(seconds, trackId)`,
  `_clearPosition(trackId)`); the id is CAPTURED when the
  wavesurfer is created (`const trackId = this.currentTrack.id;`)
  and the handlers ignore the events of a wavesurfer that is no
  longer playing the current track (`isCurrent()`).
  - Why: the old wavesurfer keeps emitting 'timeupdate' for a
    moment after a track switch (it is torn down in the next
    tick), and `this.currentTrack` has already moved on by then.
    Reading it inside the handler wrote the OLD track's position
    under the NEW track's key, and the new track's 'ready'
    handler read it back and seeked there -- the bug was "pressing
    the play button on a card starts the track at the PREVIOUSLY
    PLAYED track's position".
  - The guard checks BOTH the wavesurfer instance AND the track
    id: between the switch and the teardown the old wavesurfer is
    still `this.wavesurfer`, so the instance check alone is not
    enough.
  - The seek uses the captured wavesurfer
    (`wavesurfer.setTime(stored)`), not `this.wavesurfer`, so a
    late 'ready' cannot seek the new track.
  - Regression test:
    `test_a_new_track_never_resumes_from_the_previous_track_s_position`
    in `tests/Unit/JsModulesTest.php`.
- **Playing a track never empties the queue.** The Alpine
  `playTrack()` updates the server-side queue through
  `GlobalPlayer::playTrackInQueue()`, which makes the played
  track the FIRST entry ("now playing") and keeps everything
  that was queued behind it, in order. Nothing is ever dropped.
  - From the **queue panel** (`GlobalPlayer::playFromQueue()`)
    the payload carries `keepQueue: true`: the track came out of
    the queue, so it is already in it and the queue is left
    EXACTLY as it was (the tracks around it, including the one
    that was playing before, stay where they are).
  - From a **track card** there is no `keepQueue` flag, so the
    played track becomes the first entry and the rest stay.
  - The flag travels on the `track-selected` window event; the
    panel also sends the FULL track payload (id, slug, title,
    artist, duration_ms, cover_url) so the player bar shows the
    track that was picked instead of an empty title.
  - **Watch the argument shape of `$wire.call()`**: it passes
    its arguments straight through, so
    `$wire.call('playTrackInQueue', track.id)` calls
    `playTrackInQueue($id)` while
    `$wire.call('playTrackInQueue', [track.id])` calls
    `playTrackInQueue([$id])` -- which a scalar `int` signature
    rejects with a TypeError (a 500 in the console, and the
    queue silently does not change).
  - **The playlist page has an "Add to play queue" button**
    (`data-test="playlist-add-to-player"`). It dispatches a
    `playlist-queued` window event with the playlist's track
    ids; the global player appends them to the END of the queue
    with `GlobalPlayer::addTracksToQueue()` (in the playlist's
    order, no duplicates -- the queue is idempotent). Like
    the track cards' "Add to queue" button it is client-side
    only. Guests can use it too: their queue lives in the
    session.
  - **THE QUEUE WORKS FOR GUESTS.** The track card's "Queue"
    button has always been rendered for visitors (it is not behind
    an `@auth` block) -- but the queue methods used to bail out
    with `if (! auth()->check()) return;`, so clicking it did
    nothing. The queue now lives in the session for a guest (see
    `App\Player\PlayQueue` above).
  - Coverage: `tests/Feature/Music/GuestPlayQueueTest.php`.

## Livewire 4 Security Checklist

**Never trust the browser.** Every Livewire public property, action
parameter and user-submitted value is untrusted input. A hidden
button is not an authorization check — the server-side action is.

This checklist is the reference for every Livewire component in this
app. It was audited against the code on the date in
[`docs/SECURITY_AUDIT.md`](./docs/SECURITY_AUDIT.md) (read that file before
touching anything security-sensitive).

### 1. Authentication and access control (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 1  | Require authentication for private pages | ☐ |
| 2  | Protect dashboard routes with `auth` middleware | ☐ |
| 3  | Prevent guests from accessing private Livewire components | ☐ |
| 4  | Implement Laravel Policies for important models | ☐ |
| 5  | Check permissions before creating records | ☐ |
| 6  | Check permissions before updating records | ☐ |
| 7  | Check permissions before deleting records | ☐ |
| 8  | Check permissions before viewing sensitive records | ☐ |
| 9  | Protect admin-only actions on the server | ☐ |
| 10 | Recheck permissions when user roles change | ☐ |

`@if(auth()->user()->is_admin)` in Blade only controls visibility.
Every mutating action must re-check on the server.

### 2. Public properties and data protection (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 11 | Treat all public properties as untrusted input | ☐ |
| 12 | Use `#[Locked]` for sensitive identifiers | ☐ |
| 13 | Avoid exposing passwords in public properties | ☐ |
| 14 | Never expose API keys or secret tokens | ☐ |
| 15 | Never trust public `user_id` properties | ☐ |
| 16 | Never trust public `role` properties | ☐ |
| 17 | Never trust public `is_admin` properties | ☐ |
| 18 | Validate public properties before database operations | ☐ |
| 19 | Avoid storing unnecessary sensitive information in component state | ☐ |
| 20 | Use protected/private methods for internal helper logic | ☐ |

`#[Locked]` prevents client-side modification; it does **not**
replace authorization.

### 3. Input validation and database security (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 21 | Validate every form submission on the server | ☐ |
| 22 | Validate required fields | ☐ |
| 23 | Validate email formats | ☐ |
| 24 | Validate string lengths | ☐ |
| 25 | Validate numeric values and ranges | ☐ |
| 26 | Validate IDs using `exists` rules where appropriate | ☐ |
| 27 | Use `unique` rules for unique fields | ☐ |
| 28 | Validate nested arrays and their individual elements | ☐ |
| 29 | Never accept unrestricted mass assignment | ☐ |
| 30 | Never allow users to assign their own roles or permissions | ☐ |
| 31 | Use database transactions for related critical operations | ☐ |
| 32 | Use foreign keys and database constraints | ☐ |

`Student::create($this->all())` is forbidden — persist validated,
explicitly permitted fields only.

### 4. File upload security (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 33 | Validate uploaded file types | ☐ |
| 34 | Validate maximum file size | ☐ |
| 35 | Do not trust file extensions alone | ☐ |
| 36 | Validate MIME types | ☐ |
| 37 | Generate unique filenames | ☐ |
| 38 | Prevent executable uploads | ☐ |
| 39 | Store private documents on private disks | ☐ |
| 40 | Prevent unauthorized file downloads | ☐ |
| 41 | Restrict temporary upload endpoints | ☐ |
| 42 | Configure upload rate limits | ☐ |
| 43 | Clean up temporary uploaded files | ☐ |
| 44 | Consider malware scanning for untrusted documents | ☐ |

The storage disk must actually be private, and download
authorization must be verified independently.

### 5. Livewire actions and methods (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 45 | Authorize every public action that changes data | ☐ |
| 46 | Validate action parameters | ☐ |
| 47 | Never assume button clicks are legitimate | ☐ |
| 48 | Protect bulk-delete operations | ☐ |
| 49 | Protect export and download actions | ☐ |
| 50 | Protect import operations | ☐ |
| 51 | Prevent unauthorized method execution | ☐ |
| 52 | Keep internal helper methods non-public | ☐ |
| 53 | Recheck ownership before modifying records | ☐ |
| 54 | Prevent users from manipulating record IDs | ☐ |

Livewire public methods are callable over HTTP even when no button
renders them. Internal helpers belong in `protected`/`private`.

### 6. XSS and frontend security (Critical)

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 55 | Use escaped Blade output `{{ }}` | ☐ |
| 56 | Avoid unescaped output `{!! !!}` | ☐ |
| 57 | Sanitize user-generated HTML when HTML is required | ☐ |
| 58 | Avoid unsafe JavaScript execution | ☐ |
| 59 | Never insert untrusted content directly into HTML | ☐ |
| 60 | Validate URLs before rendering user-provided links | ☐ |
| 61 | Avoid unsafe Alpine.js expressions using untrusted data | ☐ |
| 62 | Use a Content Security Policy where practical | ☐ |

### 7. Authentication, sessions and CSRF

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 63 | Use secure password hashing | ☐ |
| 64 | Implement login rate limiting | ☐ |
| 65 | Implement password reset securely | ☐ |
| 66 | Use email verification where required | ☐ |
| 67 | Enable two-factor authentication where appropriate | ☐ |
| 68 | Use secure session configuration | ☐ |
| 69 | Regenerate sessions after authentication | ☐ |
| 70 | Invalidate sessions after logout | ☐ |
| 71 | Maintain CSRF protection | ☐ |
| 72 | Use HTTPS in production | ☐ |
| 73 | Configure secure, HTTP-only, SameSite cookies | ☐ |

Never disable Laravel's CSRF protection to fix Livewire errors.

### 8. Database, multi-user and tenant security

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 74 | Scope database queries to the authenticated user | ☐ |
| 75 | Verify record ownership before updates | ☐ |
| 76 | Verify record ownership before deletion | ☐ |
| 77 | Prevent access to another company's records | ☐ |
| 78 | Never trust client-provided `company_id` | ☐ |
| 79 | Apply tenant scoping to search and pagination | ☐ |
| 80 | Apply tenant scoping to exports and reports | ☐ |
| 81 | Prevent IDOR vulnerabilities | ☐ |
| 82 | Test access between different user accounts | ☐ |

### 9. Performance and abuse protection

| #  | Requirement | Check |
| -- | ----------- | ----- |
| 83 | Rate-limit sensitive operations | ☐ |
| 84 | Rate-limit login and registration | ☐ |
| 85 | Rate-limit password reset requests | ☐ |
| 86 | Limit search input length | ☐ |
| 87 | Limit pagination page sizes | ☐ |
| 88 | Prevent expensive unrestricted queries | ☐ |
| 89 | Prevent excessive bulk operations | ☐ |
| 90 | Set reasonable upload limits | ☐ |
| 91 | Monitor suspicious repeated requests | ☐ |

### 10. Production and deployment security

| #   | Requirement | Check |
| --- | ----------- | ----- |
| 92  | Set `APP_DEBUG=false` | ☐ |
| 93  | Set `APP_ENV=production` | ☐ |
| 94  | Keep `.env` outside public access | ☐ |
| 95  | Never commit `.env` to Git | ☐ |
| 96  | Keep Laravel dependencies updated | ☐ |
| 97  | Keep Livewire dependencies updated | ☐ |
| 98  | Review security advisories | ☐ |
| 99  | Configure database backups | ☐ |
| 100 | Protect backup files | ☐ |
| 101 | Configure appropriate server permissions | ☐ |
| 102 | Monitor application logs | ☐ |
| 103 | Remove debug tools from production | ☐ |
| 104 | Use secure production error handling | ☐ |

### 11. Security testing checklist

| #   | Scenario | Expected |
| --- | -------- | -------- |
| 105 | Guest opens protected dashboard | Redirect to login |
| 106 | Guest invokes protected Livewire action | Denied |
| 107 | User A edits User B's record | Denied |
| 108 | User A deletes User B's record | Denied |
| 109 | User modifies a `#[Locked]` property | Request rejected |
| 110 | User submits invalid form data | Validation fails |
| 111 | User submits an unauthorized role | Rejected |
| 112 | User uploads an executable file | Rejected |
| 113 | User uploads an oversized file | Rejected |
| 114 | User downloads an unauthorized document | Denied |
| 115 | User runs an unauthorized export | Denied |
| 116 | User accesses another company's data | Denied |
| 117 | User submits malicious HTML | Escaped or sanitized |
| 118 | User exceeds a sensitive action's rate limit | Throttled |

### 12. Useful Laravel security commands

```bash
composer audit              # PHP dependency advisories
npm audit                   # JavaScript dependency advisories
php artisan route:list      # routes and their middleware
php artisan test            # the test suite (incl. the security tests)
php artisan config:show app
php artisan about
php artisan optimize:clear
php artisan config:cache
```

### 13. Priority order

1. **Authorization** — policies, gates, ownership checks, roles.
2. **Public properties** — `#[Locked]`, sensitive data, untrusted props.
3. **Validation** — form validation, action params, mass assignment.
4. **File uploads** — MIME, extension, size, storage permissions.
5. **Frontend security** — XSS, Blade escaping, Alpine, CSP.
6. **Authentication** — sessions, CSRF, login protection, 2FA.
7. **Testing** — automated security + cross-user access tests.
8. **Production** — env config, dependency updates, backups, monitoring.

### 14. References

- [Livewire 4 — Security](https://livewire.laravel.com/docs/4.x/security)
- [Livewire 4 — Locked properties](https://livewire.laravel.com/docs/4.x/locked)
- [Livewire 4 — Validation](https://livewire.laravel.com/docs/4.x/validation)
- [Livewire 4 — File uploads](https://livewire.laravel.com/docs/4.x/uploads)
- [Laravel 13 — Security](https://laravel.com/docs/13.x/security)

### App-specific security invariants (from the audit)

These are the rules this codebase actually follows. A change that
breaks one of them needs a matching test.

- **Every mutating public method re-checks ownership on the server.**
  Blade visibility is never the check.
- **Never render user content with `{!! !!}` unless it went through a
  sanitizer.** `App\Support\MarkdownRenderer` is the only
  sanctioned markdown->HTML path (`html_input: 'escape'`,
  `allow_unsafe_links: false`). Plain `Str::markdown()` is **not**
  safe — it keeps league/commonmark's permissive defaults.
- **Model-typed public properties are safe from tampering** because
  Livewire's snapshot checksum is an HMAC over the payload
  (`Livewire\Mechanisms\HandleComponents\Checksum`). They are
  `#[Locked]` as well (defence in depth). Still re-check ownership
  inside the action — never rely on the mount-time check.
- **Uploads are validated by the server-detected MIME**
  (`App\Rules\SupportedAudioMime` / `SupportedImageMime`) — never by
  the filename. No SVG is accepted anywhere in `config/media.php`.
- **The Livewire checksum failure limiter** (10 failures / 10 min /
  IP) is the only rate limit in the app. Anything else needs an
  explicit `RateLimiter::for(...)`.
- **Private tracks must stay private**: the page, the audio stream
  and the embed controller all 404 for non-owners. Any new
  component that reads a track by id must apply the same rule.

### Track audio lives on the PRIVATE `tracks` disk

- **The audio is NOT on the public disk.** `config/filesystems.php`
  defines a `tracks` disk rooted at `storage/app/tracks`; it is not
  symlinked into `public/`, so the web server never serves it
  directly. `public/storage` is a symlink to `storage/app/public`,
  and a file that lives there is downloadable by anybody who learns
  its path — which would bypass the visibility check that
  `AudioStreamController` enforces for private tracks.
- **New uploads** go to the `tracks` disk in the stream-key layout:
  `audio/{stream_key}/audio.<ext>` (`Tracks\Upload::save()` mints
  the key BEFORE the row exists and names the file with `storeAs` --
  the disk path mirrors the web address, which is what lets nginx
  hand the bytes over directly; see "The audio's anti-scraping
  layers"). `php artisan tracks:rekey-audio-dirs` moves legacy rows
  (random names in the flat `audio/` directory, and the ones still
  on the public disk) into the layout. The waveform peaks
  (`ProcessTrackAudio`) are keyed by track id
  (`audio/{track_id}/peaks.json`) and stay where they are -- they
  are PHP-served only, so their location does not affect delivery.
- **The peaks are streamed**, not served as a static file:
  `GET /audio/{track:slug}/peaks` → `AudioStreamController::peaks()`,
  which applies the same visibility rule as the audio.
- **Every peaks consumer asks the MODEL for the URL**:
  `Track::peaksUrl()` returns the path-relative `audio.peaks` URL
  (or null while the track has no waveform). Do NOT build it by
  hand and do NOT use `Storage::disk('public')->url($waveform_path)`
  -- the file is not on the public disk, so that URL 404s and every
  waveform on the page silently disappears. The cards
  (`track-card-soundcloud`), the article embed and the track page
  all use `Track::peaksUrl()`; the global player asks
  `GlobalPlayer::peaksUrl()` (which applies the visibility rule).
  Coverage: `tests/Feature/Music/WaveformPeaksUrlTest.php`.
- **The cover image stays on the public disk** — it is meant to be
  shown in feeds.
- **Existing tracks** keep their audio on the public disk until
  `php artisan tracks:migrate-audio-to-private --execute` is run.
  The command copies → verifies the size → deletes the original, so
  a failed copy leaves the original in place. Both the controller
  and the delete action still fall back to the public disk, so
  nothing breaks while the migration is pending.
- `verifyFilePersisted($path, $size, $label, $disk)` takes the disk
  name explicitly — the audio is on `tracks`, the cover on `public`.

### nginx serves the private audio (X-Accel-Redirect)

- **PHP only AUTHORISES; nginx DELIVERS.** With
  `AUDIO_ACCEL_REDIRECT=true` (`config('media.accel.enabled')`,
  `media.accel.prefix` = `/protected-audio/`), `AudioStreamController`
  checks who may hear the track, answers with an
  `X-Accel-Redirect: /protected-audio/<audio_path>` header and exits
  **without a body**. The web server takes the file from the private
  disk itself (`sendfile`) and answers the `Range:` requests, so the
  php-fpm worker is free in milliseconds instead of being tied up for
  the whole playback. The visibility rules stay in PHP — nginx only
  ever serves a file the controller already authorised.
- **Only the AUDIO uses the handoff.** The waveform peaks JSON
  (`audio.peaks`, one request per waveform on a page) is answered
  from the APPLICATION CACHE instead — see "The peaks are cached in
  the application" below. There is nothing left for nginx to
  deliver once the bytes are in the cache.
- `accelRedirect()` builds the bare handoff; `accelResponse()` adds
  the download disposition on top.
- **The matching nginx location lives in the DOCKER stack**
  (`docker/resources/nginx/laravel.conf`):
  `location /protected-audio/ { internal; alias /app/storage/app/tracks/; gzip off; }`.
  `internal` makes it unreachable from outside (a direct GET is a
  404); the URI PHP sends is `<prefix><audio_path>`, where
  `audio_path` is relative to the disk root, and every segment is
  url-encoded by `AudioStreamController::accelUri()`. A stored path
  with a traversal segment (`.`, `..`, empty) is refused outright
  (`safeRelativePath()` → 404), so the internal location can never be
  talked into resolving outside the private directory.
- **The handoff only applies to the PRIVATE `tracks` disk.** An old
  track whose audio is still on the public disk keeps the PHP stream
  (the internal location does not alias it).
- **Audio must NEVER be gzipped** — on-the-fly compression breaks
  Range semantics (seeking starts answering `200` instead of `206`).
  `docker/resources/nginx/nginx.conf` lists no audio type in
  `gzip_types` and the internal location sets `gzip off`.
- **nginx sets Content-Length, ETag, Last-Modified and
  `Accept-Ranges` itself**, and it answers the conditional requests
  (304) and the ranges (206) — the controller therefore sends NO body
  and NO `Content-Length` on the handoff, and skips its own
  re-validation. Its ETag is the same `mtime-size` hex pair nginx
  builds, so the validators stay consistent.
- **It is OFF by default** (`php artisan serve`, the test suite, any
  stack without that location): the controller then falls back to
  `response()->file()`, which supports Range requests too, only
  slower.
- The nginx config is baked into the image — changing it needs
  `docker compose up -d --build`, not a reload.
- Coverage: `tests/Feature/Music/AudioAccelRedirectTest.php`;
  `docs/SPEED_PRIVATE_DOWNLOADS.md` is the guide it follows.

### The peaks are cached in the application

- The waveform peaks endpoint (`audio.peaks`) is answered from the
  **APPLICATION CACHE**, not from the disk and not through the nginx
  handoff. A page can hold twenty waveforms and every one of them is
  a request, so the FIRST request reads the peaks file once and every
  later one is served from memory -- no disk read, no php-fpm file
  I/O.
- The cache key is STABLE per track: `Track::peaksCacheKey()` is
  `peaks:<id>`. There is deliberately NO timestamp in it -- the peaks
  live at one deterministic path (`audio/{id}/peaks.json`), and a
  timestamp would be wrong in both directions (two writes inside one
  second would share a key; an unrelated row edit would throw the
  cached waveform away).
- **The processing job invalidates.** `ProcessTrackAudio` -- the ONLY
  writer of the peaks file -- calls `Track::forgetPeaksCache()` right
  after it writes the new file, so a rebuilt waveform is served on
  the next request. Any future writer of the file must do the same.
- **The TTL is `media.peaks.cache_seconds`**
  (`AUDIO_PEAKS_CACHE_SECONDS`, default 7 days -- the file only
  changes when the job rewrites it, and then the key is dropped
  explicitly). `0` turns the cache off and every request reads the
  file.
- **The visibility rule is checked on EVERY request** -- the cache
  holds the bytes, never the permission. A private track's peaks are
  404 for a stranger whether or not the owner has warmed the cache,
  and the owner's request does not leak the JSON into a stranger's
  response.
- Cache misses that find no file answer **404** and cache nothing.
- Coverage: `tests/Feature/Music/PeaksCacheTest.php`.

### The audio's anti-scraping layers

Anything a browser can play, a bot can download — there is no client
side trick that prevents it. These layers make bulk-downloading the
catalogue EXPENSIVE and VISIBLE; they do not make it impossible.

- **The stream URL is PLAIN and addressed by an opaque key.**
  `GET /audio/{stream_key}` — no signature, no expiry. The old
  `/audio/{slug}` is dead (a slug is derived from the title, so the
  catalogue could be walked by guessing names); a signed URL would
  mean a server round trip before the first byte of every play, and
  the round trip was exactly the playback-start latency being
  removed.
  - `tracks.stream_key` (migration
    `2026_12_28_000001_add_stream_key_to_tracks_table.php`) is 40 hex
    characters, unique, generated by `Track`'s `saving` hook (and
    backfilled by the migration). `App\Support\AudioUrl::streamKey()`
    force-fills a missing one with `saveQuietly()` — minting a URL on
    a legacy row must not fire the model's events.
  - **The authorization is the controller's per-request visibility
    rule** (`AudioStreamController::canAccess()`): the session is the
    visitor's credential, checked on EVERY request — "validate the
    visitor once, then let them listen", which is what a signed URL
    was approximating anyway. A private track streams for its owner
    and 404s for everybody else, one request at a time.
  - **Revocation is ROTATION, not expiry.** When a track's audience
    narrows without the owner re-consenting — a public-to-private
    flip (`UpdateTrack`) and a persona block (`SetPersonaBlocked`) —
    the stream keys are ROTATED (`Track::rotateStreamKey()`, a quiet
    write), which kills every URL minted anywhere instantly. The
    owner's next page render carries the fresh key.
  - **The player builds the URL itself.** Every payload that reaches
    the browser carries `stream_key` (+ `is_public`); the player
    builds `/audio/<key>` in `_streamUrlFor()` and starts playing
    with ZERO round trips. What is still forbidden: a SLUG-based
    URL, in any shape (`JsModulesTest` pins it — a slug can be
    guessed, a key cannot).
  - **`App\Support\AudioUrl` survives for the signed surfaces: the
    EMBED and the `?download=1` link** — an iframe is rendered once
    and left open (longer TTL), and a download must keep an hourly
    budget + attachment disposition. `Track::peaksUrl()` stays
    slug-based and unsigned (a few KB of derived data, one request
    per waveform).
  - **The player retries a failed fetch once through the PHP route.**
    A direct nginx URL cannot be re-minted client side, so the
    error-retry path (`retriedFreshUrl` guard, at most once per
    setup; a paused track is re-paused via a one-shot 'ready'
    listener) re-asks `_streamUrlFor()` with `direct: false` — the
    PHP route, which re-checks the visibility rule and always
    answers. A payload without a key asks the server for a fresh
    mint (`$wire.audioUrl`) instead — the mint is the FALLBACK, not
    the fast path.
- **The storage layout mirrors the address**
  (`audio/{stream_key}/audio.<ext>` on the private `tracks` disk —
  see "The nginx direct delivery" below). The upload names the file
  itself (`storeAs`) because the key is minted BEFORE the row
  exists. `php artisan tracks:rekey-audio-dirs` moves legacy rows
  (random names in the flat `audio/` directory, and the ones still on
  the public disk) into the layout: locate → copy → verify size →
  repoint the column → retire the original. Peaks stay keyed by track
  id and PHP-served — their location does not affect delivery.
- **The nginx direct delivery (the `secure_link` cookie)** — when
  `AUDIO_NGINX_SECRET` is set, streams flow from
  `/audiofile/<stream key>/audio.<ext>`, a location nginx serves
  DIRECTLY (sendfile, range requests, the shaping below) after
  validating the visitor's `audio_token` cookie locally. PHP mints
  the cookie once per TTL (`App\Support\AudioToken`: the middleware
  for signed-in accounts, `GlobalPlayer::verifyHuman()` for a
  Turnstile-verified guest) and is out of EVERY stream request.
  The MAC covers the location PREFIX (not the per-file path), so one
  cookie validates the whole session. WITHOUT the secret there is no
  nginx location at all (the entrypoint writes it only when the env
  carries a secret — never a placeholder one) and `/audiofile/...`
  falls through to PHP; the feature is invisible. The cookie is on
  the EncryptCookies exception list (nginx validates the value
  verbatim). The payload carries the direct URL as `audio_file_url`
  (`Track::audioFileUrl()` — null without the secret, for legacy
  files, or when the VISITOR cannot hold the cookie: it is minted
  only for signed-in accounts and Turnstile-verified guests, so a
  guest without the flag gets the PHP route — a 403-ing URL in their
  payload would only cost a round trip). The secret must be HEX ONLY
  (the entrypoint substitutes it with sed; PHP validates the same
  rule and falls back when it fails); the player prefers the direct
  URL and falls back to the PHP route. When a direct fetch DOES
  fail, the player asks `GlobalPlayer::refreshAudioToken()` for a
  fresh cookie on that very request — the cookie is httpOnly, so the
  browser cannot read its own expiry: no broadcast and no timer, the
  trigger is per-browser TIME, not a server event.
  - **THE TAB REGAINING VISIBILITY ALSO RENEWS THE COOKIE.** A tab
    left in the background can sleep past the TTL, so the first play
    afterwards used to 403 at nginx before the error path renewed it
    (a broken play, then a retry). `init()` installs ONE
    `visibilitychange` listener (`_tokenRefreshGuardInstalled`, so a
    re-created instance never stacks listeners) that calls
    `refreshAudioToken()` whenever the tab becomes visible again.
    The server still decides (`needsMint()` keeps a valid cookie
    from being churned), and the round trip is skipped where the
    cookie cannot matter: a deployment without the secure_link
    location (`data-audio-direct="0"`) or a session that already
    switched to PHP (`_directDisabled`). The URLs themselves carry
    no token, so nothing on the page has to be re-rendered.
  - **A GUEST'S PAYLOAD IS RENDERED BEFORE THEY ARE ELIGIBLE** — and
    the lookup NEVER HOLDS A PLAY BACK. The page a guest lands on is
    rendered while `Turnstile::sessionPassed()` is still false, so
    EVERY `audio_file_url` on it is null — and passing the gate mints
    the cookie without re-rendering the DOM. Two mechanisms upgrade
    the page, in order:

    1. **THE BATCH PREFETCH (one round trip for the whole page).**
       `_retryAfterGate()` calls `_prefetchDirectUrls()`, which
       collects the ids the page can play (the cards'
       `data-track-id` markers + the queue, deduped, capped at
       `GlobalPlayer::DIRECT_URL_BATCH_LIMIT` = 200) and asks
       `GlobalPlayer::audioFileUrls(array $ids): array` ONCE. The
       answer warms `_directUrlCache` (absent key = no information —
       a track left out is NOT cached as null), so every later play
       click on this page starts on the nginx delivery with zero
       round trips. The method is `#[Renderless]` (a URL lookup must
       not re-render the player mid-playback), applies the SAME
       visibility rule as the single lookup
       (`visibleTracks()` → `TrackPolicy::view`), and is fire-and-
       forget — the pending play starts before it answers.
    2. **THE PER-TRACK FALLBACK.** `_resolveStreamUrl()` asks for a
       missing direct URL **once per track id** (positives AND
       negatives cached in `_directUrlCache`, so a legacy row outside
       the stream-key layout never costs a second round trip) — but
       FIRE-AND-FORGET when the payload has a stream key: the play
       starts on the PHP route NOW and the background answer upgrades
       the NEXT play. The blocking await only remains for a payload
       with NO url at all (a stale cached session). The cache is
       emptied by `_retryAfterGate()` the moment the visitor becomes
       eligible.

    A signed-in account never pays any of it: their payloads already
    carry the URL. The `data-audio-direct` marker on the player root
    (`AudioToken::enabled()`) keeps a deployment without the
    secure_link location from spending a round trip at all.

    **A websocket was considered for the prefetch and rejected:** the
    URL is inert without the `audio_token` cookie (nginx validates it
    per request), the eligibility moment is already a synchronous
    Livewire call (the batch rides on ordinary requests), a
    deployment without a broadcaster must not lose the upgrade path,
    and a fresh navigation re-renders the payloads with URLs anyway
    — the stale window is exactly ONE page, which one batched call
    covers.

    Guards: `AudioTokenTest` (the server side, incl. the Renderless
    attribute),
    `JsModulesTest::test_a_guest_upgrades_to_the_direct_audio_url_after_the_gate`
    and `::test_a_play_uses_exactly_one_delivery_method_and_prefers_the_direct_one`.
- **The budgets** (all in `config/media.php` → `media.stream.*`,
  overridable per deployment):
  - `throttle:audio-stream` / `throttle:audio-peaks` — per IP (or per
    account), registered in
    `AppServiceProvider::configureAudioRateLimits()`. These are HTTP
    routes, so the `throttle` middleware applies (unlike the Livewire
    actions, which need `App\Support\Throttle`). They gate the PHP
    route (`/audio/...`); the `/audiofile/` location is bounded by
    nginx's own `limit_req` / `limit_conn` instead.
  - `?download=1` has its OWN hourly budget (`downloads_per_hour`, 10)
    enforced in `AudioStreamController::hitDownloadBudget()` — the
    flag travels in the query string of the same route, so a route
    middleware cannot separate it. A spent download budget does not
    touch the stream budget.
- **The bot guard** (`App\Http\Middleware\FlagSuspectAudioFetch`):
  `curl` and most scrapers send neither `Sec-Fetch-Dest` nor
  `Referer`; every browser sends one of them. It is **log-only by
  default** (`AUDIO_BOT_GUARD_LOG=true`,
  `AUDIO_BOT_GUARD_ENFORCE=false` — a privacy browser that strips
  both headers must not lose playback), and it never logs during the
  test suite. Turn the refusal on once the log shows the real
  traffic. It gates the PHP route only — the `/audiofile/` location
  never reaches PHP, which is exactly the point.
- **The nginx half** (`docker/resources/nginx/laravel.conf`, baked
  into the image — needs a rebuild):
  - `limit_req_zone` / `limit_conn_zone` in the `http` context, and
    `location ^~ /audio/` applies `limit_req` (10r/s, burst 40) and
    `limit_conn` (6) in front of PHP.
  - The `/protected-audio/` internal location carries
    `limit_rate_after 2m; limit_rate 320k;` — the buffer fills at
    full speed, the rest of a long stream is throttled. This is the
    ONLY place a PHP handoff can be shaped (after the handoff PHP is
    out of the path); the `/audiofile/` location carries the SAME
    shaping for the direct delivery.
  - **A `?download=1` handoff goes through a SECOND internal
    location**, `/protected-audio-download/`
    (`media.accel.download_prefix`), so an allowed download is not
    shaped. Point both prefixes at the same location if the stack
    only carries one.
  - **The `/audiofile/` location is written at STARTUP** by the
    entrypoint, from the baked template
    (`docker/resources/nginx/audiofile.conf.template`) — the secret
    is substituted out of `AUDIO_NGINX_SECRET` with sed (hex only:
    sed treats `/` and `&` as special). The location lives in a
    server-level include (`/etc/nginx/audiofile.d/*.conf`) because a
    `location` block may only sit inside a server; the include of an
    empty directory is not an error.
  - The audio access log STAYS ON: bytes served per client is the
    signal that tells a scraper from a listener (`$request_uri` is
    the original request even on the internal redirect; the direct
    delivery logs as `/audiofile/...`, which identifies the path).
- **robots.txt** (`SitemapController::robots()`) disallows `/audio/`
  and `/embed/` for `User-agent: *`, and blocks
  `ElevenlabsCrawler` / `ElevenlabsBot` entirely (they harvest audio
  for model training). It stops POLITE crawlers only — the opaque
  keys, the budgets, the shaping and the gate are the actual
  protection.
- Coverage: `tests/Feature/Security/AudioAntiScrapingTest.php`,
  `tests/Feature/Security/AudioTokenTest.php` (the MAC is pinned
  against the exact bytes nginx hashes),
  `tests/Feature/Music/RekeyAudioDirsTest.php`,
  `tests/Unit/JsModulesTest.php` (the client-built URL + the direct
  preference + the PHP fallback).

### The human check (Cloudflare Turnstile)

The design lives in [`docs/TURNSTILE.md`](./docs/TURNSTILE.md); the
mechanism in one line: the widget hands the browser a token, and the
SERVER exchanges it with Cloudflare's siteverify. Tokens are
single-use and expire after five minutes, so a bot needs a real
browser per verification. The check is **OFF by default**
(`TURNSTILE_ENABLED=false`) — the tests and a fresh clone never
reach the network.

- **Media requests cannot solve challenges.** An `<audio>` element
  never executes JavaScript, so Turnstile can never sit ON the audio
  endpoint or the embed. It gates PLAYBACK instead: the server
  renders the `data-audio-gate` marker on the global player only
  when `Turnstile::gated()` holds, and the client HOLDS playback
  back while it is set (`_requireGate()`); the PHP routes it still
  protects are the mint fallback (`audioUrl()` returns null for an
  unverified guest — a null is otherwise ambiguous: the track may
  just be invisible) and the click-minted download.
- **`App\Support\Turnstile`** is the only place that talks to
  Cloudflare and the only place that reads/writes the session flag:
  `verifyToken()` / `verifyRequest()` (siteverify, **fails closed** —
  a network error refuses, logged), `sessionPassed()` /
  `markSessionPassed()` and `gated()` (enabled + guest + no flag — a
  signed-in account is NEVER gated).
- **The auth forms**: registration (`CreateNewUser` adds the rule on
  the widget's `cf-turnstile-response` field), login
  (`FortifyServiceProvider::authenticateUsing()` — the verdict is
  STASHED in the session because Fortify calls the callback TWICE
  per login and a double-verified token would lock the real user
  out), and the reset-link request
  (`App\Http\Controllers\Auth\SendPasswordResetLink`, swapped in
  through the container — the human check runs BEFORE the mailer
  gets burned; its error is remapped to the `email` key so Flux's
  input renders it).
- **The player's guest gate**: the server renders the
  `data-audio-gate` marker on the player element when
  `Turnstile::gated()` holds; the client reads it in `init()` and
  holds playback back (`_requireGate()` asks
  `turnstileGateRequired()` for the authoritative verdict and
  raises the strip — `resources/js/turnstile-gate.js`, registered
  in `app.js`). The widget markup is rendered SERVER-side only
  when the check is enabled (`Turnstile::enabled()`), and the
  Cloudflare script is loaded EAGERLY for a gated guest: the gate
  module's own `init()` reads the same `data-audio-gate` marker
  and shows the widget ON PAGE LOAD, so the challenge — which
  usually passes without interaction — is out of the way (and the
  `audio_token` cookie minted) before the visitor reaches for a
  play button. The `turnstile-required` event remains the
  catch-up path (a play that arrives before the widget was
  solved). The solved token goes to
  `GlobalPlayer::verifyHuman(token)` (the server asks Cloudflare —
  the token is untrusted input), which clears the gate AND mints the
  `audio_token` cookie (see "The nginx direct delivery"), and
  `turnstile-verified` resumes whatever the gate interrupted (the
  pending play is retried through the same `_setupWaveSurfer(true)`
  path a play click takes) and warms the page's direct audio URLs
  (`_prefetchDirectUrls()`, so the first play after the gate can
  start on the nginx delivery with zero round trips). The PHP mint
  fallback (`GlobalPlayer::audioUrl()` → null for an unverified
  guest) and `turnstileGateRequired()` stay as the server-side
  half of the same gate.
- **THREE RULES KEEP THE WIDGET ALIVE** (all three were real
  production console errors: `api.js?render=explicit: Failed to
  execute 'postMessage' on 'DOMWindow': The target origin provided
  ('https://challenges.cloudflare.com') does not match the recipient
  window's origin` and `[Cloudflare Turnstile] Cannot find Widget
  cf-chl-widget-…, consider using turnstile.remove() to clean up a
  widget`):
  1. **`api.js` is loaded EXACTLY ONCE per page.** The auth forms
     already carry it in IMPLICIT mode (`<x-turnstile-widget />`), so
     the gate's loader reuses `window.turnstile`, keeps ONE promise
     on `window.__paxianismTurnstileApi` and, when a script tag is
     already on its way, WAITS for it instead of injecting a second
     `?render=explicit` one. Two API instances mean one owns the
     widget and the other does not know it.
  2. **A widget is torn down with `turnstile.remove(id)`**, never
     with `reset()` on a widget whose DOM may be gone — Cloudflare
     says so itself in the `Cannot find Widget` message. The box is
     emptied as a safety net, and the Alpine `destroy()` hook removes
     the widget when the scope goes away (a `wire:navigate` swap).
  3. **The strip is `wire:ignore`** and is rendered for
     `Turnstile::enabled()`, NOT `Turnstile::gated()`. The global
     player re-renders on every queue / like / mint round trip and a
     morph that replaces the widget's DOM orphans its iframe;
     `wire:ignore` stops a morph from UPDATING the strip but not from
     REMOVING it, so the block must stay in the markup for every
     session state (it is hidden + `x-cloak` until the server says
     the visitor owes a check).
  Guard: `tests/Unit/JsModulesTest.php`
  (`test_the_turnstile_gate_loads_api_js_once_and_removes_its_widget`).
- **The download is click-minted.** The card used to render the
  signed download href into the page, where a scraper could harvest
  the whole feed's URLs without clicking. The kebab item is now a
  button dispatching `track-download-request`; the player mints via
  `GlobalPlayer::mintDownload(id)` (gate + visibility + the SAME
  downloadability rule as `AudioStreamController::canDownload()`).
- **The CSP origins are unconditional** (`config/app.php`):
  `https://challenges.cloudflare.com` sits in `script-src` AND
  `frame-src` — the widget renders inside a Cloudflare-hosted
  IFRAME. The form partial's script carries the request nonce; the
  player gate loads `api.js` itself (`render=explicit`) and reuses
  `window.turnstile` when a form widget already loaded it.
- **The Http::fake gotcha**: the stubs of `Http::fake()` MERGE in
  insertion order — a second call with a new pattern does not
  displace an earlier `'*'` stub. `TurnstileTest` uses ONE
  conditional judge-stub in `setUp()` (the token reads `good-token`
  or it fails) and only ever re-fakes with the SAME `'*'` key.
- Coverage: `tests/Feature/Security/TurnstileTest.php` (the support
  class, the forms, the player gate, the CSP),
  `tests/Feature/Music/TrackCardMoreMenuTest.php` (the download is
  a button, and NO signed URL for the track appears in the page),
  `tests/Unit/JsModulesTest.php` (the gate module + the click-mint
  contract), `tests/Feature/Security/CspNonceTest.php` (the policy
  strings now carry the Cloudflare origin).

### Response headers and framing

- `App\Http\Middleware\SecurityHeaders` (appended to the `web`
  group) sets `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: strict-origin-when-cross-origin`,
  `X-Frame-Options: SAMEORIGIN` and the Content-Security-Policy.
- **Laravel 13 no longer registers `Illuminate\Http\Middleware\
  FrameGuard`** — nothing sent `X-Frame-Options` before this
  middleware existed, so every route was framable by any site
  (clickjacking). We set the header ourselves.
- **Only the embed route may be framed by a third-party site.**
  `AllowEmbedding` (route middleware on `/embed/...`) removes
  `X-Frame-Options` and rewrites the policy's `frame-ancestors`
  directive to `EMBED_FRAME_ANCESTORS` (default `*`). Every other
  page keeps `frame-ancestors 'self'`.
- The policy's directives live in `config/app.php` (`csp`).
  `CSP_ENABLED=false` turns it off — the local dev server needs it
  off (the Vite dev server serves assets from another origin and
  uses inline eval). The test suite runs with it **on**
  (`phpunit.xml`).
- `TRUSTED_PROXIES` (comma-separated IPs/CIDRs, or `*`) tells
  Laravel to trust a reverse proxy's `X-Forwarded-*` headers. It is
  read in `bootstrap/app.php` — the config is not loaded that early,
  and `env()` is not allowed outside `config/`.
- `SESSION_SECURE_COOKIE=true` in production marks the session
  cookie `Secure` (`http_only` and `same_site=lax` are on by
  default).

### Rate limiting

Livewire actions are not HTTP routes, so the `throttle` middleware
never sees them: **every content-creating action checks its own
budget** with `App\Support\Throttle::hit($key, $max, $seconds)`.
A `ValidationException` is thrown when the limit is exceeded, so
the user sees an inline error instead of a 500.

| Action | Budget |
| ------ | ------ |
| Track comment (`Actions\PostComment`) | 10 / minute |
| Community comment (`Communities\Actions\PostComment`) | 10 / minute |
| Message (`Messages\Show::reply`) | 20 / minute |
| Message deletion (`Messages\Show::deleteMessage`) | 30 / minute |
| Community vote (`Communities\Actions\Vote`) | 60 / minute |
| Like / repost / follow | 60 / minute |
| Playlist created (incl. "save queue as playlist") | 10 / hour |
| Track upload | 10 / hour |
| Listen (per user, or per guest token) | 60 / minute |


## Livewire ↔ Alpine event gotchas

These are easy to trip on. Document them so the next agent
doesn't relearn the same lesson the hard way.

- **`#[On('foo')]` listeners only catch Livewire-dispatched
  events.** A plain `window.dispatchEvent(new CustomEvent('foo',
  {detail: {...}}))` will NOT trigger a Livewire `#[On('foo')]`
  handler. If you need both Alpine listeners AND a Livewire
  listener on the same event, either (a) dispatch via
  `$dispatch('foo')` from Alpine (which goes through Livewire)
  or (b) have the Alpine handler call `$wire.call('methodName',
  ...args)` directly. The global player uses (b): `track-selected`
  is a plain window event consumed by the Alpine data factory,
  which in turn calls `$wire.call('replaceQueue', [trackId])`
  to keep the server-side queue in sync.
- **`@event.window` in Blade runs on the same window including
  the dispatcher.** If multiple Alpine components listen to the
  same `window` event, every one of them fires — including the
  one that dispatched it. The `local-track-playing` /
  `global-track-playing` coordination pattern guards against
  this with a per-instance `playerId` in the event detail
  (see `track-page-player.js` for the canonical example).
- **Livewire `wire:click` does not need a method that returns
  anything.** `public function removeFromQueue(int $id): void`
  is enough — the action runs, re-renders the panel, and
  Alpine's `$watch` picks up the new `$wire.queue` value. No
  return value, no manual `$this->dispatch()`, no `emitUp`.
- **Flux modals are bound by `wire:model`, not by a custom
  `open`/`close` method.** Declare `public bool $showQueue = false;`
  on the component and `<flux:modal wire:model="showQueue">`.
  Backdrop clicks and the close button both fire
  `wire:model=false` automatically. To open from a custom
  trigger, just `$this->showQueue = true` in a public method
  and call it from a button.