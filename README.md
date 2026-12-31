# Paxianism

A Laravel application customised with a SoundCloud-style
music platform with open academic journal system (iqra). 

This artistic endevour is to use AI to free knowledge: music and journal articles.

How to do research:
Start with the narrative of the The Fall of Man in the Bible and love and finance, and make it produce coherence about how life should be engineered.

The most important thing is the preservation of the Earth and lives of man and animals the finite in the infinite, this attempts to further that goal by allowing anyone to research anything and publish and share their research openly rather than behind paywalls... and create music that fits the research. It's a prayer.

From delusion lead me to truth

From darkness lead me to light

From death lead me to immortality

Lead me from Duhka to Nirvana

The starter kit's Teams feature is preserved untouched;
the music data lives at the top level (user-scoped URLs).

Example deployment: https://www.paxianism.com

## Repository layout

```
paxianism/            the git repository
├── docker/           the docker stack (images, compose files, nginx, supervisor)
│                     -- NOT mounted into the application containers
├── htdocs/           the Laravel application (everything Laravel needs)
│   ├── app/          bootstrap/  config/  database/  public/  resources/
│   ├── routes/       storage/    tests/    vendor/    node_modules/
│   └── artisan, composer.json, package.json, phpunit.xml, .env, ...
├── docs/             the project's documents (PLAN.md, EMBEDDING.md,
│                     FEATURES.md, SECURITY_AUDIT.md, SECURITY_TODO.md,
│                     COMMUNITY-FEATURE.md, IQRA.md) -- new documents go here
├── AGENTS.md         the guidance for AI coding agents
└── README.md         this file
```

The **application lives in `htdocs/`** and the **docker configuration in
`docker/`**. The containers bind-mount `htdocs/` at `/app`, so the
docker configuration is never exposed to the Laravel container.

Every command below runs **inside `htdocs/`**:

```bash
cd htdocs
```

## Stack

- **Framework:** Laravel 13 (`^13.17`)
- **Frontend:** Livewire 4, Flux 2, Tailwind v4
- **Bundler:** Vite Plus (`vp build`, `vp dev`)
- **Auth:** Fortify + `@laravel/passkeys`
- **DB:** SQLite (default), Eloquent ORM
- **Tests:** PHPUnit 12 (Unit + Feature, in-memory SQLite)
- **Lint:** Pint (Laravel preset)
- **Types:** Larastan (PHPStan level 7)
- **PHP:** `^8.3`

## Quick start

```bash
cd htdocs                    # the Laravel application lives here

composer setup          # First-time install (composer + .env + key + migrate + npm + build)
composer dev           # Run artisan dev (server + queue + logs + vite) concurrently
composer test          # Full CI gate: config:clear + lint:check + types:check + phpunit
composer lint          # Pint --parallel (auto-fix)
composer lint:check    # Pint --parallel --test (CI, no fixes)
composer types:check   # phpstan analyse (level 7)
```

NPM scripts (`npm run dev`, `npm run build`) call `vp` (Vite Plus).

## Environment requirements

In addition to PHP 8.3+ and Composer, the upload pipeline needs
**ffmpeg** and **ffprobe** on `$PATH` (see "Audio processing"
below). SQLite is the default database.

```bash
ffmpeg -version    # any 4.x–8.x build works
ffprobe -version
```

If you can't install system-wide, override the binary paths in `.env`:

```env
MEDIA_FFMPEG_PATH=/opt/homebrew/bin/ffmpeg
MEDIA_FFPROBE_PATH=/opt/homebrew/bin/ffprobe
```

### PHP upload limits

The upload form accepts audio files up to **50 MB** (configurable in
`config/media.php`). PHP's built-in defaults are much lower
(`upload_max_filesize=2M`, `post_max_size=8M` on most distros), which
will reject anything bigger **before** the app sees it. The upload
form detects this and surfaces a hint when the PHP cap is too low,
but the underlying fix is in `php.ini`:

```ini
; /etc/php/8.3/cli/php.ini  (and /etc/php/8.3/fpm/php.ini if using FPM)
upload_max_filesize = 50M
post_max_size = 60M
```

For local dev with `php artisan serve` (which uses the CLI ini), you
can override per-invocation without editing the system file:

```bash
php -d upload_max_filesize=50M -d post_max_size=60M artisan serve
```

The Livewire temp-upload cap in `config/livewire.php` (`max:51200`
kilobytes) tracks the media cap; bump both if you change the limit.

## Audio processing

Track uploads do not block the user on processing. The flow:

1. `POST /upload` validates the audio + cover + tags + visibility,
   persists the `tracks` row, and **dispatches
   `App\Jobs\ProcessTrackAudio` to the queue**.
2. The job runs `ffprobe` for duration, `ffmpeg` to decode to mono
   16-bit LE PCM, and `App\Support\PeakGenerator` to bucket the
   audio into 512 peaks. It writes `peaks.json` next to the audio
   and updates the track row.
3. The track page (`/track/{slug}`) shows a "processing" notice
   while `waveform_path` is null. Once the job lands, the page
   shows the waveform preview and the play button enables the
   global player.

### Running the queue worker

`phpunit.xml` sets `QUEUE_CONNECTION=sync` so tests run jobs inline.
In every other environment you need a worker for the job to run:

```bash
# Foreground (one process, Ctrl-C to stop)
php artisan queue:work

# Foreground, auto-reload on code changes
php artisan queue:work --watch

# Background via supervisord / systemd / Horizon
# (configurable QUEUE_CONNECTION=redis in production)
```

`composer dev` already runs the queue listener alongside the dev
server and Vite.

### Integration tests against real ffmpeg

`ProcessTrackAudioTest` includes a `#[Group('RequiresFfmpeg')]`
subset that shells out to the real binaries. They are excluded
by default in `phpunit.xml` and self-skip if ffmpeg is missing:

```bash
# Default (skips RequiresFfmpeg): ~200 tests
php artisan test

# With ffmpeg integration: ~204 tests
php artisan test --group=RequiresFfmpeg
```

## Music feature tour

| Route                       | Component                       | Notes                                  |
| --------------------------- | ------------------------------- | -------------------------------------- |
| `/`                         | `Stream\Index`                  | Paginated latest public tracks (12/pg) |
| `/stream`                   | `Stream\Index`                  | Alias of `/`                           |
| `/u/{username}`             | `Profiles\Show`                 | Public profile + own-private tracks    |
| `/track/{slug}`             | `Tracks\Show`                   | Player page + comments + delete        |
| `/upload`                   | `Tracks\Upload`                 | New track form                         |
| `/library/tracks`           | `Library\Tracks`                | Authed: own tracks (public + private)  |
| `/library/likes`            | `Library\Likes`                 | Authed: own liked tracks               |
| `/library/playlists`        | `Playlists\Index`               | Authed: own playlists                  |
| `/playlists/new`            | `Playlists\Edit`                | Authed: create playlist                |
| `/playlists/{slug}`         | `Playlists\Show`                | Public; private 404s for non-owners    |
| `/playlists/{slug}/edit`    | `Playlists\Edit`                | Authed: edit + add/remove tracks       |
| `/albums/new`               | `Playlists\Edit`                | Authed: create album                   |
| `/u/{username}/album/{slug}` | `Playlists\Show`              | Public; a release (with a release date) |
| `/search`                   | `Search\Index`                  | Public; `?q=` round-trips              |
| `/tags/{tag}`               | `Tags\Show`                     | Public; paginated tag facet            |
| `/notifications`            | `Notifications\Index`           | Authed: bell target                    |
| `/audio/{slug}`             | `AudioStreamController`         | Range-request audio stream             |

## Roles and the admin panel

The platform uses [Laratrust](https://laratrust.santigarcor.me/)
(`santigarcor/laratrust`) for roles and permissions.

**Roles** (defined by the `App\Enums\UserRole` enum, seeded into the
`roles` table):

| Role         | What it is                                                    |
| ------------ | ------------------------------------------------------------- |
| `super_admin`| Everything, including the management of the roles themselves.  |
| `admin`      | Manages the users (roles, suspensions) and the content.        |
| `artist`     | A member recognised as a creator (the profile shows a badge).  |
| `listener`   | The default role of every registered account.                  |

**Permissions** (`App\Enums\UserPermission`): `view-admin`,
`manage-users`, `disable-users`, `assign-roles`, `manage-roles`,
`moderate-content`, `promote-tracks`.

**The admin panel** lives at `/admin`:

| Route            | What it does                                              |
| ---------------- | --------------------------------------------------------- |
| `/admin`         | The overview: counters and the newest accounts.            |
| `/admin/users`   | Search, filter, edit the details, the roles, suspend.       |
| `/admin/roles`   | The roles, their permissions, create / delete a custom one.|
| `/admin/laratrust`| The panel that ships with the package (super admins only).|

A suspended account keeps its data but can no longer sign in (with a
password or a passkey), and an open session is ended on the next
request.

### Tracks that are still processing

A track appears in the feeds only once its waveform is ready -- an
upload that is still being processed would render an empty
waveform. The uploads are not lost:

- **your own** are on `/library/processing` (the "Processing" entry
  in the account menu, the top-right dropdown),
- **all of them** are on `/admin/processing` for an administrator,
  with the diagnostics: how long the upload has been waiting,
  whether the audio file is still on disk, and whether the
  background job failed (with the error) or is still queued.

### Uploading a track

`/upload` is modelled on SoundCloud's upload form: the artwork
picker next to the title, the **track link** (the permalink), the
**main artist(s)**, the **genre**, the tags and the description,
then the visibility (public / private / scheduled), the permission
switches (downloads, offline listening, RSS, embed code, app
playback, comments), the advanced details (buy link, record label,
release title and date, publisher, composer, ISRC, P line), the
20 second preview clip and the licensing choice (all rights
reserved or one of the Creative Commons licences).

The **lyrics** are pasted in the lyrics modal (the same one the
track page uses to show them) -- the "Add lyrics" button on the
form opens it as an editor.

The **genres** are a seeded catalogue (`genres` table, 44 entries),
so the vocabulary is the same everywhere; the **tags** are free
form and live in a JSON column on the track. A scheduled track is
stored as private and goes public on its own
(`php artisan tracks:publish-scheduled`, run every minute).

```bash
php artisan db:seed --class=GenreSeeder    # the genre catalogue
```

#### The seeder guards itself

`php artisan db:seed` (the `DatabaseSeeder`) carries two guards:

- **It refuses to run twice.** A successful run writes a marker
  file in the APPLICATION root -- `htdocs/.seeded`, not in the
  document root -- and every later run aborts with
  "The database has already been seeded ... Delete that file to
  seed again." Delete the file by hand when you really want to
  seed again. The file is written last, so a run that failed
  half-way leaves no marker and can simply be repeated. The
  per-class seeders (`--class=LaratrustSeeder`,
  `--class=GenreSeeder`) are idempotent and are NOT guarded.
- **It never seeds demo data into production.** With
  `APP_ENV=production` the demo account (`test@example.com`) is
  skipped; the roles, the permissions and the genre catalogue are
  part of the application and are still seeded.

#### The super admin account

A fresh installation has nobody who may open the admin panel, so
in production the seeder also creates `contact@etopian.com` with
the **Super Admin** role (`SuperAdminSeeder`): the account, its
personal team and its default persona, with a verified address
and a RANDOM password -- use "Forgot password" on the sign-in
page (or a passkey) to set one. `terms_accepted_at` stays NULL,
because nobody ticked the checkbox.

The seeder is idempotent and is NOT behind the `.seeded` marker,
so it can be run by hand on a database that was seeded long ago:

```bash
php artisan db:seed --class=SuperAdminSeeder
```

An account that already exists keeps its name, its password and
its suspended state; it only gains the Super Admin role.

### Replacing the audio of a track

If a track's recording never reached the server (the track is
there, the audio file is not), the owner can upload the
recording again from the track page -- the **"Replace audio"**
button, and the same button in the "we can't play this track"
banner. The title, the artwork, the tags, the lyrics, the
comments and the likes all stay as they are; only the recording
is swapped, and the waveform is rebuilt in the background.

The button is offered to the accounts that hold the
**re-upload tracks** permission -- the `artist` role holds it.

### The audio storage limit

Every account may hold **three hours of audio** by default. The
allowance is measured in the length of the recordings, not in the
size of the files, and it is shown in the account menu (the avatar
drop-down on the right): "Audio storage -- 5 min / 3 h", with a
meter underneath.

An upload that does not fit is refused before anything is written
to the disk, with a plain message: *"Your storage limit is full:
your account can hold 3 h of audio, and this recording is 1 h 20
min long."*

An administrator can change the allowance per account in
**Admin -> Users -> Edit -> "Audio storage limit (hours)"** (the
field also shows how much the account is using). **Zero means no
limit.**

### The play counter

A track's play count moves when somebody actually listens to it:
after **30 seconds of listening**, or when the track ends -- a
three second jingle counts too. It is listening time, not the
position, so a track you pick up again at 2:00 does not count the
instant it starts.

Reloading the page, seeking back and forth or leaving the tab open
does not inflate the count: the same listener counts **once every
30 minutes** per track. Come back tomorrow and the replay counts
again.

The number on the card updates on its own while the track plays --
no reload needed.

### Following an artist from the player

While a track plays, the player bar shows the artist next to the
title -- with a **Follow** button. One click follows the artist (or
unfollows them); the button is hidden on your own tracks and
disabled for visitors who are not signed in.

### Albums

An album is a **release**: a fixed tracklist with a cover and a
release date. The profile has an **"Albums" tab**
(`/u/{username}/albums`) next to the "Playlists" tab, and the two
never overlap -- a playlist you keep editing and an album you
released are listed separately.

An album has its own page (`/u/{username}/album/{slug}`) with
the same look as a playlist: the banner, the tracklist, the
**"Add track"** search, the share menu and the **"Edit"** modal.
The modal carries one extra field, the **release date**.

Create one from **"New album"** on the Albums tab, or from
`/albums/new`.

### Creating a playlist or an album

Both tabs have their own **create modal**: the **"New playlist"**
and **"New album"** buttons (above the list, and in the empty
state) open the **same modal the playlist's own page uses to
edit it** -- three tabs, like SoundCloud:

- **Basic info** -- the title, the description, the **cover**
  (upload it and crop it to the 6:1 banner ratio), whether the
  playlist is public or private and -- for an album -- the
  **release date**.
- **Tracks** -- search for a track, add it, and drag the tracks
  into the order you want them in. They go into the new playlist
  in that order.
- **Metadata** -- the permalink the playlist will get (it follows
  the title) plus a summary of what it will contain.

The row is created right there: no page reload, no detour through
another page.

### Events

An artist announces their dates from their own profile. The
**"Add event"** button (next to "Write article", and above the
list on the tab itself) opens a small form for the name of the
show, the date, the venue and where the tickets are sold; the
events then show up in the **"Events" tab** of the profile, with
the upcoming dates first and the ones that already happened
below them. Every event carries an **"Edit"** button, so a date
can be moved or corrected later.

### Articles live on the profile

An artist's articles are a **tab of their profile**
(`/u/{username}/articles`) -- the same strip as the tracks, the
playlists and the reposts. The list mixes what they wrote with
what they reposted, and the pills above it narrow it down to
"Originals" or "Reposts".

### Writing an article

The article editor is a markdown field with a live preview. The
**"Insert image"** button uploads a picture and drops it into the
text **where your cursor is**, as `![name](url)` -- so the picture
ends up where you want it, not at the end of the article.

### The front page a visitor sees

The front page shows **different feeds** depending on the visitor:

| Visitor            | What `/` shows                                     |
| ------------------ | -------------------------------------------------- |
| Not signed in      | ONLY the **promoted** tracks ("Featured tracks").  |
| Signed in          | The latest public tracks ("Latest tracks").         |

A track is promoted with the **"Promote"** button on its card --
visible only to the accounts that hold the `promote-tracks`
permission (the `admin` and `super_admin` roles). Only a public
track can be promoted, because the front page renders the card.

**Bootstrapping.** On a fresh installation nobody holds the
`super_admin` role yet, so grant the first one from the command line:

```bash
php artisan migrate --seed                              # the roles + permissions
php artisan role:assign you@example.com super_admin    # the first administrator
php artisan role:list                                  # who holds what
```

The "Admin" entry of the header's account menu shows up for the
accounts that hold the `view-admin` permission.

Anonymous visitors see the same `/` and `/u/{username}` pages as
authed users; the only differences are the "Listen now" hero on
`/` and the absence of the follow / library links.

The **global player** is mounted in both the in-app sidebar layout
(`resources/views/layouts/app.blade.php`) and the public landing
layout (`resources/views/layouts/landing.blade.php`). Playback
state (current track + position) is persisted in `localStorage`
so it survives page navigation and layout transitions.

The **queue** ("Add to queue" on a track card, "Add to play queue"
on a playlist page) works for signed-in users AND for visitors: a
signed-in user's queue lives in the database (`play_queue_items`),
a guest's in their session. Only tracks the viewer may see can be
queued, so a private track never leaks its title through the queue
panel. "Save as playlist" needs an account, so it is only offered
to signed-in users.

The player bar also carries a **heart button** that likes the
track that is playing: the icon fills (and the count next to it
goes up) when the track is liked. It is disabled for visitors --
only a signed-in user can like a track.

### The sitemap

`/sitemap.xml` is a **sitemap index** and every content type lives
in its own part:

```
/sitemap.xml                  the index (the list of the parts)
/sitemap-static-1.xml         the fixed pages
/sitemap-users-1.xml          the public profiles
/sitemap-tracks-1.xml         the public tracks
/sitemap-playlists-1.xml      the public playlists
/sitemap-articles-1.xml       the public articles
/sitemap-communities-1.xml    the public communities
```

A type that outgrows one file is split into chunks
(`/sitemap-tracks-2.xml`, ...) and the index lists every chunk --
the search engines accept at most 50,000 URLs (and 50 MB) per
sitemap. The chunk size and the cache TTL are configurable:

```bash
SITEMAP_CHUNK_SIZE=10000      # URLs per file
SITEMAP_CACHE_MINUTES=10      # how long a generated part is cached
```

Only **public** content is listed: a private track, playlist or
article is a 404 for everybody but its owner, so listing it would
leak a page that does not exist for the crawler. `robots.txt` is
generated by a route (not a static file) so it can point at the
sitemap with an absolute URL.

## Conventions

See [`AGENTS.md`](./AGENTS.md) for the full list, and [`docs/`](./docs)
for the project's documents (the implementation plan, the embedding
webserver configuration, the security audit and its follow-up, the
communities feature, the feature tour in
[`docs/FEATURES.md`](./docs/FEATURES.md)). In short:

- `declare(strict_types=1);` everywhere
- 4-space indent, LF line endings, final newline (Pint laravel preset)
- PHP 8.3 syntax (readonly classes, constructor promotion, enums, `match`)
- PHP attributes (`#[Fillable]`, `#[Hidden]`, `#[Layout]`, `#[Title]`)
- Eloquent relations with generic PHPDoc
- Counter caches via `created` / `deleted` model events
- `tests/Feature/Music/` for the music surface
