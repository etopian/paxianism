# Security Audit — Laravel 13 + Livewire 4

**Scope:** the whole application — every Livewire component and
action, the Volt-style pages, the models / policies / gates, the
controllers, routes and middleware, the file upload + download
paths, the Blade / Alpine / JS layer, the session and CSRF setup,
the production configuration and the dependency tree.

**Method:** static review of every component (public properties +
public methods), targeted probes executed against the running app
(the probes were removed afterwards), dependency audits
(`composer audit`, `npm audit`) and a sweep of every unescaped
Blade output.

**Status of this document:** the audit was written first, with no
application file modified. The findings were then fixed in
priority order; the remediation status is in §0 below and the
follow-up work is tracked in
[`SECURITY_TODO.md`](./SECURITY_TODO.md). The checklist itself lives
in [`AGENTS.md`](../AGENTS.md#livewire-4-security-checklist).

---

## 0. Remediation status

| # | Severity | Finding | Status |
| - | -------- | ------- | ------ |
| C-1 | Critical | Stored XSS — community text post bodies rendered with `{!! Str::markdown() !!}` | **Fixed** — the body now goes through `App\Support\MarkdownRenderer` (renamed from `ArticleMarkdownRenderer`), which escapes raw HTML and strips `javascript:` links. 7 payloads pinned by `tests/Feature/Security/MarkdownSanitizationTest.php` |
| H-1 | High | Private-track metadata leak to guests (`GlobalPlayer::trackSummary()` / `peaksUrl()` / `audioUrl()`) | **Fixed** — a private `visibleTrack()` helper applies `is_public \|\| owner`. 9 tests in `tests/Feature/Security/PrivateTrackVisibilityTest.php` |
| H-2 | High | Private-track lyrics leak to guests (`LyricsModal::openLyrics()`) | **Fixed** — same rule as the share modal |
| M-1 | Medium | Private audio lived on the public disk | **Fixed** — the audio + peaks now live on the private `tracks` disk; the peaks are streamed by `AudioStreamController::peaks()`. `php artisan tracks:migrate-audio-to-private` moves the existing files |
| M-2 | Medium | No rate limiting on sensitive Livewire actions | **Fixed** — `App\Support\Throttle` budgets every content-creating action (see the table in [`AGENTS.md`](../AGENTS.md)) |
| M-3 | Medium | No Content-Security-Policy | **Fixed** — `App\Http\Middleware\SecurityHeaders` sets the policy from `config('app.csp.directives')` |
| M-4 | Medium | No `TrustProxies` configuration | **Fixed** — `TRUSTED_PROXIES` is read in `bootstrap/app.php` |
| M-5 | Medium | `SESSION_SECURE_COOKIE` missing from `.env.example` | **Fixed** |
| L-1 | Low | Playlist titles were not length-validated | **Fixed** — validated in `CreatePlaylist::create()` and in the queue-to-playlist form |
| L-2 | Low | Community settings accepted an unvalidated array | **Fixed** — the array is intersected with `Community::defaultSettings()` |
| L-3 | Low | No length cap on the search query | **Fixed** — capped at 100 characters |
| L-4 | Low | Anonymous listen counts are spoofable | **Partly fixed** — a 60/minute listen budget now caps the damage; the token itself is still IP+UA derived (see the todo) |
| L-5 | Low | `#[Locked]` was used in exactly one place | **Fixed** — every model-typed public property is locked |
| L-6 | Low | The public disk is not hardened against script execution | **Open** — web-server configuration, see the todo |
| M-7 | Medium | The authorization was spread over inline checks (58 `Auth::id()` ownership tests, a second mechanism for the communities, no policy for most of the domains) | **Fixed** — the whole authorization now lives in the policies (`app/Policies/`, 21 of them). Only a policy may read a role or a permission; the components, the actions and the views ask the gate. See the section below |

### Extra finding from the remediation

**Laravel 13 no longer registers `Illuminate\Http\Middleware\FrameGuard`**,
so no response carried an `X-Frame-Options` header. Every route of
the app — not just the embed — was framable by any site, which is a
clickjacking hole. `SecurityHeaders` now sets
`X-Frame-Options: SAMEORIGIN` on every response and keeps
`frame-ancestors 'self'` in the policy; only the embed route (whose
`AllowEmbedding` middleware rewrites the directive) may be framed by
a third party.

---

## 0.1 The authorization layer (the follow-up audit)

The first audit found the authorization rules spread over the code:
58 inline ownership checks (`Auth::id() === $record->user_id`),
a second mechanism for the communities
(`Community::userCan()` + `CommunityPermission`), a `TrackPolicy`
for one domain only, and the roles read from a dozen places at
once. Every one of those checks was *correct*, but the rule of a
given surface existed in several files, so a change to one of them
could leave the others behind.

The rules now live in **one layer**: the policies.

- **Every policy extends `App\Policies\Policy`** (`HandlesAuthorization`
  plus the two shared helpers `managesPersonaContent()` and
  `managesPersonaProfile()`). There is **no `before()` hook**: a
  blanket super-admin bypass would cancel the counter-rules the
  application relies on (owner-only track deletion, the super-admin
  email protection, "nobody may change their own roles").
- **Only a policy may read a role or a permission.** The sanctioned
  API is `App\Models\User::hasUserPermission()` /
  `hasUserRole()`; `tests/Feature/Policies/PolicyLayerTest.php`
  fails the build when a component, an action, a controller or a
  Blade view reads one itself.
- **The policy decides, the component reacts.** The policy answers
  the question; the component chooses the reaction — a `404` for a
  visibility failure (the existence of a private resource must not
  leak), a `403` or the historical silent no-op for a mutation.
- **The refusal reason lives in the policy** (`*Refusal()`
  methods), so the message and the rule cannot drift apart.
- **Blade asks the gate** (`@can`), never `@permission` — a
  permission cannot express ownership or tenancy. The layer test
  fails the build on a `@permission` directive.
- **`laratrust.permissions_as_gates` stays off**: its `Gate::before`
  hook would bypass the application's own policies.
- **The teams keep their own ladder** (`App\Enums\TeamRole`); the
  policy is the only reader of it, and the route group's
  `EnsureTeamMembership` middleware remains the coarse gate.

The layer is covered by `tests/Feature/Policies/` — one file per
domain, each with the four scenarios (the authorized owner, the
authorized non-owner, the account without the permission, and the
super admin where a bypass would apply), plus the "wrong user
changes nothing" tests, which call a Livewire action the way a
hostile browser would.

---

## 1. Executive summary

The application is **well defended on the authorization axis** —
which is the axis that matters most. Every mutating Livewire
method re-checks ownership or permission server-side, model
properties cannot be tampered with (Livewire's snapshot checksum
is a keyed HMAC), uploads are validated by the server-detected
MIME, and there is no unrestricted mass assignment anywhere.

Three real defects were found:

| # | Severity | Finding | Where |
| - | -------- | ------- | ----- |
| 1 | **Critical** | Stored XSS — community text post bodies are rendered with `{!! Str::markdown() !!}`, which keeps league/commonmark's permissive defaults (`html_input: allow`, `allow_unsafe_links: true`) | `resources/views/livewire/communities/posts/show.blade.php:123` |
| 2 | **High** | Private-track metadata leak to guests — `GlobalPlayer::trackSummary()` / `peaksUrl()` return the title, slug, artist, duration and waveform JSON of a **private** track to an unauthenticated caller | `app/Livewire/Player/GlobalPlayer.php:136`, `:118` |
| 3 | **High** | Private-track lyrics leak to guests — `LyricsModal::openLyrics()` has no `is_public` check (the sibling share modal has one) | `app/Livewire/Tracks/LyricsModal.php:58` |

Plus four medium and six low findings, all listed below with file
paths, line numbers and the recommended fix. **All of them are now
fixed** (see §0) except the listen token (L-4) and the web-server
hardening (L-6), which are tracked in `SECURITY_TODO.md`.

**Scorecard against the checklist:** the large majority of the 104
requirements are met. The gaps cluster in four places: the XSS
requirement (#56) has one critical failure, the read-only
visibility requirements (#8 / #74 / #81) have two leaks, the
rate-limiting requirements (#83–#91) are almost entirely
unimplemented outside login, and the production requirements
(#92–#104) are missing CSP, proxy trust and an up-to-date
dependency tree.

**Section 11 (security testing) is the weakest area.** Ownership is
tested in ~28 places, but there is no *dedicated* cross-user
security suite — no test asserts "user A cannot read user B's
private track", which is exactly the class of bug that produced
#2 and #3.

---

## 2. Critical vulnerabilities

### C-1 — Stored XSS in community text posts

**File:** `resources/views/livewire/communities/posts/show.blade.php:123`

```blade
@elseif ($post->body && $post->kind === \App\Enums\CommunityPostKind::Text)
    <div class="prose dark:prose-invert max-w-none">
        {!! \Illuminate\Support\Str::markdown($post->body) !!}
    </div>
```

`Str::markdown()` builds a `league/commonmark` converter with the
**library defaults**, not Laravel's safe ones:

| Config | commonmark default | consequence |
| ------ | ------------------ | ----------- |
| `html_input` | `allow` | raw HTML in the markdown body is passed through |
| `allow_unsafe_links` | `true` | `javascript:` URLs are kept |

Verified payload behaviour (run against the installed version):

```
<img src=x onerror=alert(1)>          => <img src=x onerror=alert(1)>     (raw!)
<svg onload=alert(1)>                 => <svg onload=alert(1)>            (raw!)
[x](javascript:alert(1))              => <a href="javascript:alert(1)">x</a> (raw!)
<script>alert(1)</script>             => &lt;script>alert(1)&lt;/script>   (escaped)
```

The first three are executable. Any user who can publish a text
post in a community can therefore run JavaScript in the browser of
**every visitor of that post** — including moderators and the
post's own author. The post body is validated only for length
(`max:50000`), never for content.

**Recommended fix** — reuse the sanitizer the article renderer
already uses (`App\Support\ArticleMarkdownRenderer` sets
`html_input: 'escape'` and `allow_unsafe_links: false`), or pass
the options explicitly:

```blade
{!! app(\App\Support\ArticleMarkdownRenderer::class)->render($post->body) !!}
```

```php
// or, without touching the view:
Str::markdown($post->body, [
    'html_input' => 'escape',
    'allow_unsafe_links' => false,
])
```

**Security test to add:**

```php
public function test_a_community_text_post_body_is_sanitized(): void
{
    $post = CommunityPost::factory()->create([
        'kind' => CommunityPostKind::Text,
        'body' => '<img src=x onerror=alert(1)> [x](javascript:alert(1))',
    ]);

    Livewire::test(CommunityPostShow::class, ['community' => $post->community, 'post' => $post])
        ->assertDontSee('onerror=alert(1)', false)
        ->assertDontSee('javascript:alert(1)', false);
}
```

---

## 3. High-risk vulnerabilities

### H-1 — Private-track metadata is readable by guests

**Files:**
`app/Livewire/Player/GlobalPlayer.php:99` (`audioUrl`), `:118`
(`peaksUrl`), `:136` (`trackSummary`)

`GlobalPlayer` is mounted in **both** layouts, including the public
`layouts.landing` one, so its public methods are callable by an
anonymous visitor through Livewire's `/livewire/update` endpoint.
None of the three methods checks the track's visibility:

```php
public function trackSummary(int $trackId): ?array
{
    $track = Track::with('user:id,name,username')->find($trackId);

    if ($track === null) {
        return null;
    }

    return ['id' => ..., 'slug' => ..., 'title' => $track->title, 'artist' => ..., 'duration_ms' => ...];
}
```

Verified with a probe (guest, private track):

```
trackSummary => ['id' => 1, 'slug' => 'secret-song-title', 'title' => 'Secret Song Title',
                 'artist' => '...', 'duration_ms' => 123000, 'cover_url' => null]
```

Impact: the title, slug, artist and duration of **any private
track** are enumerable by id (ids are sequential). `peaksUrl()`
additionally hands out the waveform JSON, and `audioUrl()` hands out
the stream path (the stream controller itself 404s for non-owners,
so the audio itself stays protected — but the existence and slug
of the private track leak).

**Recommended fix** — apply the same rule the rest of the app uses
(`is_public` OR the caller is the owner):

```php
private function visibleTrack(int $trackId): ?Track
{
    $track = Track::with('user:id,name,username')->find($trackId);

    if ($track === null) {
        return null;
    }

    if (! $track->is_public && $track->user_id !== Auth::id()) {
        return null;
    }

    return $track;
}
```

Use it in `audioUrl()`, `peaksUrl()` and `trackSummary()`.

### H-2 — Private-track lyrics are readable by guests

**File:** `app/Livewire/Tracks/LyricsModal.php:58`

```php
public function openLyrics(int $trackId): void
{
    $track = Track::with('user:id,name,username')->find($trackId);

    if ($track === null) {
        $this->open = false;
        return;
    }
    // ... no is_public check
```

Verified with a probe (guest, private track):

```
lyrics modal open => true
lyrics leaked     => "secret lyrics here"
```

The sibling component `Tracks\ShareModal::openShare()` **does**
check `! $track->is_public` (`app/Livewire/Tracks/ShareModal.php:71`),
so this is an inconsistency rather than a deliberate decision.

**Recommended fix** — mirror the share modal:

```php
if ($track === null || (! $track->is_public && $track->user_id !== Auth::id())) {
    $this->close();
    return;
}
```

**Security test to add** (both H-1 and H-2):

```php
public function test_a_guest_cannot_read_private_track_metadata(): void
{
    $track = Track::factory()->create(['is_public' => false]);

    Livewire::test(GlobalPlayer::class)->call('trackSummary', $track->id);
    Livewire::test(LyricsModal::class)->call('openLyrics', $track->id);

    $this->assertNull(Livewire::test(GlobalPlayer::class)->instance()->trackSummary($track->id));
    $this->assertFalse(Livewire::test(LyricsModal::class)->instance()->open);
}
```

---

## 4. Medium-risk vulnerabilities

### M-1 — Private audio lives on the public disk

**File:** `app/Livewire/Tracks/Upload.php:96`

```php
$audioPath = $this->audio->store('audio', 'public');
```

Every uploaded track — including **private** ones — is written to
`storage/app/public/audio/`, which is symlinked to
`public/storage` and served directly by the web server. The
visibility rule lives **only** in `AudioStreamController`, so the
raw file is downloadable by anyone who learns the (random, 40-char)
path. The hash is unguessable, but it is not access control, and
the path leaks through `GlobalPlayer::audioUrl()` (H-1) and
through the file listing of a misconfigured server.

**Recommended fix** — store the audio on a **private** disk and
serve it through the existing (range-capable) controller, or keep
the public disk and accept the trade-off explicitly. If the audio
stays public, at minimum never expose the path for a private
track (see H-1).

### M-2 — No rate limiting on sensitive Livewire actions

Nothing in the app throttles the actions that create content:
post comments (`app/Livewire/Actions/PostComment.php`),
community comments, votes (`app/Livewire/Communities/Actions/Vote.php`),
likes/reposts/follows, message sending
(`app/Livewire/Messages/Show.php:120`), playlist creation
(`app/Livewire/Actions/CreatePlaylist.php`), track upload and
queue-to-playlist saving. Fortify throttles **login** ✓, but
everything else is unlimited.

Note: Livewire's own checksum-failure limiter (10 failures / 10
minutes / IP) protects the *protocol*, not the *actions*.

**Recommended fix** — `RateLimiter::for('comments')` etc. in
`AppServiceProvider::boot()` and apply it inside the action
classes (`RateLimiter::tooManyAttempts(...)`).

### M-3 — No Content-Security-Policy

The only CSP in the app is the `frame-ancestors` directive that
`App\Http\Middleware\AllowEmbedding` sets on the embed route. A
successful XSS injection (see C-1) has no CSP backstop, and the
app loads scripts from a CDN-less Vite bundle but still allows
inline scripts in several Blade views.

**Recommended fix** — a conservative `default-src 'self'` policy
plus `script-src 'self' 'unsafe-inline'` (the inline scripts are
needed today) as a first step, tightened over time.

### M-4 — No `TrustProxies` configuration

`bootstrap/app.php` does not call `$middleware->trustProxies()`.
Behind a reverse proxy (nginx, Cloudflare, Forge) Laravel sees the
proxy's IP and HTTP scheme, which breaks: `url()`/`route()`
generation, `SESSION_SECURE_COOKIE` detection, signed URLs and
the `X-Forwarded-*` trust.

**Recommended fix** — configure `trustProxies(at: '*')` (or the
operator's proxy CIDRs) in `bootstrap/app.php` when deploying
behind a proxy.

### M-5 — `SESSION_SECURE_COOKIE` is not in `.env.example`

`config/session.php:172` reads `env('SESSION_SECURE_COOKIE')` and
`.env.example` does not set it, so the session cookie is not
marked `Secure` unless the operator remembers to. `http_only` ✓
and `same_site: lax` ✓ are safe by default.

**Recommended fix** — add `SESSION_SECURE_COOKIE=true` to the
production section of `.env.example` (and `SESSION_ENCRYPT=true`
for defence in depth).

### M-6 — Dependencies with known advisories

`composer audit` reports **29 advisories across 10 packages**;
the installed versions are behind the patched releases:

| Package | Installed | Patched in | Advisory |
| ------- | --------- | ---------- | -------- |
| `laravel/framework` | v13.35.0 | ≥ 13.43.0 | CVE-2026-142611 (empty array key validation bypass, medium) |
| `laravel/framework` | v13.35.0 | ≥ 13.38.0 | CVE-2026-142612 (DoS via crafted JSON body, high) |
| `livewire/livewire` | v4.4.7 | ≥ 4.4.8 | `#[Authorize]` bypass via reordered parameter keys + `#[Json]` order (medium) — **not reachable in this app**, no `#[Authorize]` usage |
| `symfony/http-foundation` | v8.1.8 | ≥ 8.1.11 | 4 advisories (trusted-proxy ranges, generated URLs, path rules, HEAD bypass) |
| `symfony/http-kernel` | v8.1.8 | ≥ 8.1.12 | untrusted forwarded headers change generated URLs |
| `symfony/mailer` | v8.1.7 | ≥ 8.1.12 | `require_tls` bypass (MitM) |

`npm audit` reports 10 advisories, all in the **dev toolchain**
(`vitest`, `tinypool`, `shell-quote`, `ws`) — not shipped to
production.

**Recommended fix** — `composer update laravel/framework
livewire/livewire symfony/*` and re-run the test suite.

---

## 5. Low-risk issues

### L-1 — Playlist titles are not length-validated

`app/Livewire/Player/GlobalPlayer.php:447`
(`saveQueueAsPlaylist()`) takes the title from the public
property `$playlistTitle` with no `max:255`, and
`app/Livewire/Actions/CreatePlaylist.php:21` does not validate it
either. On SQLite the column length is not enforced; on MySQL /
Postgres an over-long title truncates or raises a 500.

**Fix** — validate `'playlistTitle' => ['nullable', 'string', 'max:255']`
before creating the playlist.

### L-2 — Community settings accept an unvalidated array

`app/Livewire/Communities/Actions/ModAction.php:461`
(`updateSettings()`) merges the caller's `$settings` array into the
community's JSON column without an allow-list, so arbitrary keys can
be persisted. Nothing renders them today, so the impact is
currently nil, but it is an unbounded write into a JSON column.

**Fix** — intersect the array with `Community::defaultSettings()`
before merging.

### L-3 — No length cap on the search query

`app/Livewire/Search/Index.php:39` accepts any length; the query
is interpolated into a `LIKE` pattern. The leading wildcard means
a full table scan on every keystroke (mitigated by the 25-row
cap, not by the scan itself).

**Fix** — cap the query length (`max:100`) and index the columns
that are searched.

### L-4 — Anonymous listen counts are spoofable

`app/Livewire/Actions/RecordListen.php:48` derives the guest's
dedupe token from the IP + User-Agent, so a client that rotates
its User-Agent can inflate a track's play count without bound.

**Fix** — rate-limit `recordPlay()` and/or sign the token with the
session id.

### L-5 — `#[Locked]` is used in exactly one place

Only `App\Livewire\Messages\Icon::$unread` carries `#[Locked]`.
Model-typed public properties (`$track`, `$playlist`, `$post`,
`$thread`, …) are **not** locked, which is safe today because
Livewire's snapshot checksum is a keyed HMAC (see §7) — but
`#[Locked]` is cheap defence in depth and documents the intent.

**Fix** — add `#[Locked]` to the model-typed public properties.

### L-6 — The public disk is not hardened against script execution

`public/.htaccess` does not disable PHP execution inside
`public/storage`, and nginx/Caddy configs (see [`EMBEDDING.md`](./EMBEDDING.md))
have no such rule either. Today this is harmless — every stored
file has a server-detected MIME from a safe allow-list and a
generated extension — but it removes the last line of defence if
that allow-list is ever widened.

**Fix** — `php_flag engine off` / `location ~ ^/storage/ { ... }`
in the web-server config.

---

## 6. Findings by checklist item

### 1. Authentication and access control — **mostly met**

| Item | Status | Evidence |
| ---- | ------ | -------- |
| 1 | ✅ | All private pages live in the `auth` + `verified` group (`routes/web.php`) |
| 2 | ✅ | The dashboard is inside `{current_team}` with `auth` + `verified` + `EnsureTeamMembership` |
| 3 | ✅ | No private component is mounted in a public layout; the public layout carries only the player, the notification bell and the share/lyrics modals |
| 4 | ✅ | Every domain has a policy (`app/Policies/`, 21 of them) — the communities included (`CommunityPolicy` + `CommunityPostPolicy` + `CommunityCommentPolicy`). The policy is the only consumer of `Community::userCan()` / `CommunityPermission` |
| 5–8 | ✅ | Every create / update / delete re-checks ownership (see §7) |
| 9 | ✅ | `ModAction` gates every moderation action behind `CommunityPermission`; `Communities\Settings::mount()` 403s for non-admins |
| 10 | ✅ | Role changes (`promoteModerator` / `demoteModerator`) are owner-only and re-checked per call |

### 2. Public properties — **met**

No password, token or secret is exposed in any public property
(`grep` over `app/Livewire` is clean). Model-typed properties are
tamper-proof (HMAC checksum, §7). Every model-typed public property
is `#[Locked]` (L-5), and the identifier properties that the browser
sends are locked too — where Livewire allows it (a `wire:model`
input cannot be locked; those are validated on the server instead).

### 3. Validation & database — **mostly met**

Every mutating method validates (`$this->validate()` or a
`ValidationException` from the action layer). No `create($this->all())`
anywhere. Foreign keys with `cascadeOnDelete` throughout ✓.
Transactions wrap the playlist mutations ✓. Gaps: L-1, L-2.

### 4. File uploads — **mostly met**

Server-detected MIME (`App\Rules\SupportedAudioMime`,
`SupportedImageMime`) ✓; no SVG anywhere in `config/media.php` ✓;
size caps from the same config ✓; generated filenames with a
**detected** extension (`UploadedFile::hashName()` → finfo) ✓ — so
an uploaded `evil.php` is stored as `<hash>.mp3` and cannot be
executed; temporary uploads handled by Livewire ✓. Gaps: M-1
(private audio on the public disk), M-2 (no rate limit), L-6.

### 5. Actions & methods — **met**

Every public mutating method authorizes. Action parameters that are
ids are validated (`exists`-style checks or ownership checks after
the lookup). Helper logic lives in private methods (`ModAction::can()`,
`ModAction::log()`). No bulk-delete or export endpoint exists.

### 6. XSS & frontend — **one critical failure**

Six unescaped outputs exist in the app; five are safe:

| Location | Content | Verdict |
| --------- | ------- | ------- |
| `articles/editor.blade.php:173` | `ArticleMarkdownRenderer::render()` | ✅ `html_input: 'escape'`, `allow_unsafe_links: false` |
| `articles/show.blade.php:187,194` | `$article->body_html` | ✅ re-rendered from the markdown on every save (`Article::boot()` `saving` hook) |
| `tracks/show.blade.php:1452,1527` | `$comment->renderedBody()` | ✅ `e()` first, then a mention regex limited to `[a-z0-9_-]` |
| `flux/sidebar/item.blade.php:67` | `$iconClasses` | ✅ server-side constant |
| `⚡two-factor-setup-modal.blade.php:239` | `$qrCodeSvg` | ✅ server-generated QR SVG |
| **`communities/posts/show.blade.php:123`** | **`Str::markdown($post->body)`** | ❌ **C-1** |

Also: the `url` validation rule correctly rejects `javascript:` and
`data:` URIs (verified), and `link_url` is rendered through `{{ }}` ✓.

### 7. Auth, sessions, CSRF — **mostly met**

bcrypt ✓ (`Password::defaults` ✓), Fortify's login throttle ✓,
email verification ✓, 2FA ✓, passkeys ✓, `http_only` ✓,
`same_site: lax` ✓, logout invalidates the session + regenerates
the token ✓ (`app/Livewire/Actions/Logout.php`), CSRF untouched ✓,
HTTPS assumed in production. Gaps: M-4, M-5.

### 8. Multi-user / tenant scoping — **met**

Queries are scoped to the authenticated user (`GlobalPlayer`'s queue
✓, `Notifications` ✓, `Messages` ✓), ownership is verified before
updates and deletes ✓, URL smuggling is blocked (the owner is part
of the URL and `mount()` 404s on a mismatch ✓), cross-user tests
exist for the main flows. Gaps: H-1, H-2 (the two leaks above).

### 9. Performance & abuse — **partially met**

Login is throttled ✓, search results are capped ✓, pagination sizes
are fixed in code ✓, upload sizes are capped ✓. Gaps: M-2, L-3, L-4.

### 10. Production & deployment — **partially met**

`.env` is gitignored ✓, `DB::prohibitDestructiveCommands()` in
production ✓, `Password::defaults()` is stricter in production ✓.
Gaps: M-3, M-4, M-5, M-6.

---

## 7. What the application gets right

These were checked explicitly and are worth keeping:

- **Ownership is re-checked in every mutating action.** A hide-the-
  button approach is never used as the authorization mechanism.
  Examples: `Playlists\Show::addTrack/saveEdit/saveTrackOrder/deletePlaylist`,
  `Tracks\Show::saveEdit/deleteComment/deleteTrack`,
  `Communities\Posts\Show::deletePost`, `ModAction::*`.
- **Model properties cannot be swapped by a client.** Livewire's
  snapshot checksum is `hash_hmac('sha256', json_encode($snapshot), $appKey)`
  (`vendor/livewire/livewire/src/Mechanisms/HandleComponents/Checksum.php`),
  so a tampered payload is rejected with `CorruptComponentPayloadException`
  before the component is hydrated. This closes the classic
  "change the id in the browser" IDOR for every model-typed public
  property. (Verified: a probe that tried to swap the thread model
  could not move a message into a foreign thread.)
- **Models in public properties are re-fetched from the database**
  (`ModelSynth::hydrate()` → `newQueryForRestoration($key)->firstOrFail()`),
  so their *attributes* cannot be edited by the client either.
- **Uploads**: server-detected MIME, no SVG, generated names, safe
  extensions, size caps, and the `verifyFilePersisted()` check
  after every `store()`.
- **No mass assignment** anywhere; every `create()`/`update()`
  passes an explicit, validated array.
- **The share / embed / stream paths all 404 for private tracks**
  to non-owners (`AudioStreamController`, `EmbedController`,
  `Tracks\Show::mount()`, `Playlists\Show::mount()`).
- **Laravel's `FrameGuard` middleware** adds
  `X-Frame-Options: SAMEORIGIN` to every response; the embed route
  removes it deliberately.
- **The `UploadAuditTest` guard** prevents a new file-deletion path
  from being added without review.

---

## 8. Recommended order of work

1. **C-1** — sanitize the community post body (one-line fix, one test).
2. **H-1 / H-2** — apply the `is_public || owner` rule in
   `GlobalPlayer` and `LyricsModal` (one helper, two tests).
3. **M-6** — update the dependencies (one command, then the suite).
4. **M-1** — decide whether private audio may live on the public disk;
   if not, move it to a private disk and serve it through the
   controller.
5. **M-2** — add rate limiters to the content-creating actions.
6. **M-3 / M-4 / M-5** — CSP, `trustProxies`, `SESSION_SECURE_COOKIE`.
7. **L-1 … L-6** — the small ones.
8. **Section 11** — add the cross-user security test suite so the
   next audit is a diff, not a dig.

---

## 9. Final checklist

| #   | Scenario | Expected | Current |
| --- | -------- | -------- | ------- |
| 105 | Guest opens protected dashboard | Redirect to login | ✅ |
| 106 | Guest invokes protected Livewire action | Denied | ⚠️ H-1/H-2 leak read-only data; writes are denied |
| 107 | User A edits User B's record | Denied | ✅ |
| 108 | User A deletes User B's record | Denied | ✅ |
| 109 | User modifies a `#[Locked]` property | Request rejected | ✅ (and the checksum rejects any payload edit) |
| 110 | User submits invalid form data | Validation fails | ✅ |
| 111 | User submits an unauthorized role | Rejected | ✅ |
| 112 | User uploads an executable file | Rejected | ✅ (MIME allow-list + detected extension) |
| 113 | User uploads an oversized file | Rejected | ✅ |
| 114 | User downloads an unauthorized document | Denied | ⚠️ M-1 (private audio on the public disk) |
| 115 | User runs an unauthorized export | Denied | ✅ (no export endpoints) |
| 116 | User accesses another user's data | Denied | ⚠️ H-1/H-2 |
| 117 | User submits malicious HTML | Escaped or sanitized | ❌ C-1 |
| 118 | User exceeds a sensitive action's rate limit | Throttled | ⚠️ M-2 (only login + the checksum are throttled) |

---

## 10. Audit scope — what was inspected

- **Livewire components (56 files):** every file under `app/Livewire/`
  plus the 15 Volt-style pages under `resources/views/pages/` —
  every public property and public method was extracted by
  reflection and reviewed.
- **Actions:** `app/Livewire/Actions/*` (16) and
  `app/Livewire/Communities/Actions/*` (7).
- **Models / policies / gates:** all models, the whole policy layer
  (`app/Policies/` — 21 policies), the gate definitions in
  `AppServiceProvider`, `Community::userCan()` +
  `CommunityPermission`.
- **Controllers / routes / middleware:** `AudioStreamController`,
  `EmbedController`, `AllowEmbedding`, `SetTeamUrlDefaults`,
  `EnsureTeamMembership`, `routes/web.php`, `routes/settings.php`.
- **Uploads:** `config/media.php`, `SupportedAudioMime`,
  `SupportedImageMime`, `ImageProcessor`, the shared
  `<x-image-cropper>` component, `App\Rules\*`.
- **Frontend:** every `{!! !!}` output, the Alpine/JS layer, the CSP
  and frame headers.
- **Config:** session, auth, fortify, hashing, filesystems, media.
- **Dependencies:** `composer audit` (29 advisories / 10 packages),
  `npm audit` (10 advisories, dev-only).

Not in scope: the production web-server / PHP / database
configuration, backups, monitoring and the operator's infrastructure.
