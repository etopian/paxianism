# Security TODO

The remaining security work after the
[`SECURITY_AUDIT.md`](./SECURITY_AUDIT.md) remediation.

Everything here is **not** a live vulnerability that is exploitable
today — it is either a deployment step, a hardening improvement, or
a gap in the test net. The checklist the work is measured against
lives in [`AGENTS.md`](../AGENTS.md#livewire-4-security-checklist).

**Legend:** 🔴 do before production · 🟡 do soon · 🟢 nice to have

---

## 🔴 Deployment steps (do these before going live)

### 1. Move the existing audio onto the private disk

The track audio moved from the public disk to the private `tracks`
disk. Files that were uploaded before that change are still on the
public disk, where the web server serves them directly.

```bash
php artisan tracks:migrate-audio-to-private            # dry run — reports what it would move
php artisan tracks:migrate-audio-to-private --execute  # copy → verify size → delete the original
```

The command is idempotent and never deletes a file it could not
copy and verify byte for byte. Run it on every environment that has
uploaded audio (including the development machine).

**While it is pending** the controller and the delete action fall
back to the public disk, so playback keeps working — but a private
track's audio is still reachable by URL on the public disk. Run the
command before the site is exposed to the internet.

### 2. Turn the Content-Security-Policy on in production

`CSP_ENABLED=false` is the local-development default (the Vite dev
server serves assets from another origin and uses inline eval). In
production:

```dotenv
APP_ENV=production
APP_DEBUG=false
CSP_ENABLED=true
SESSION_SECURE_COOKIE=true
```

### 3. Configure the reverse proxy

Behind nginx / Cloudflare / Forge, Laravel has to trust the proxy's
`X-Forwarded-*` headers, otherwise `url()` generation, signed URLs
and the secure-cookie decision are all wrong:

```dotenv
TRUSTED_PROXIES=10.0.0.0/8,203.0.113.5
```

Use `*` only when nothing can reach PHP directly. Leave it empty
when the app is served by PHP's own web server.

---

## 🟡 Application work

### 4. Make the anonymous listen token unforgeable

`App\Livewire\Actions\RecordListen` derives the guest's dedupe
token from `sha256(IP + User-Agent)`. A client that rotates its
User-Agent gets a fresh token, so the play counter can still be
inflated. The 60-per-minute budget added during the remediation
caps the damage but does not stop it.

**Suggested fix:** derive the token from the session id (or a signed
cookie) instead of the User-Agent, and keep the rate limit as the
second line of defence.

*Audit reference: L-4.*

### 5. Rate-limit the community post submission

`App\Livewire\Communities\Submit::save()` creates a post (and can
upload an image) and is not covered by any budget yet. Every other
content-creating action has one.

```php
Throttle::hit('community-posts:'.$userId, 5, 3600);
```

### 6. Tighten the Content-Security-Policy

The policy is deliberately permissive about inline scripts and
styles (`'unsafe-inline'`) because the app ships inline Alpine
expressions, inline `x-bind:style` rules and Livewire's inline
bootstrap script.

**Suggested fix:** move the inline scripts to nonce-based or
hash-based allowances (`'strict-dynamic'` + a per-request nonce),
then drop `'unsafe-inline'` from `script-src` and `style-src`. This
turns the policy from "limits what an injection can do" into
"blocks an injection outright".

### 7. Give the community domain real policies — **DONE**

Authorization for communities lived in
`Community::userCan()` + the `CommunityPermission` enum instead of
in Laravel policies. It worked and it was checked everywhere, but it
was a second mechanism to keep in sync with the policy layer.

**Fixed:** `CommunityPolicy` / `CommunityPostPolicy` /
`CommunityCommentPolicy` now exist, and the whole application has
ONE authorization mechanism — the policies in `app/Policies/`. The
community's role ladder and its `CommunityPermission` enum are
untouched; the policy is simply their only consumer now, so the rule
of a surface exists in exactly one place.

The layer is documented in [`AGENTS.md`](../AGENTS.md) (see "The policies (the
authorization layer)") and in `SECURITY_AUDIT.md` §0.1.

---

## 🟡 Test net

### 8. Extend the cross-user security suite — **PARTLY DONE**

`tests/Feature/Security/` currently covers the private-track
visibility rules, the markdown sanitiser, the rate limiter, the
response headers and the private audio storage.

The policy layer now carries its own suite in
`tests/Feature/Policies/`: one file per domain, each with the four
scenarios (the authorized owner, the authorized non-owner, the
account without the permission, the super admin where a bypass would
apply), plus `UnauthorizedActionTest` — the "wrong user changes
nothing" tests that call a Livewire action the way a hostile
browser would.

Still missing (each one is a test that would have caught a real
bug):

| Area | Scenario to pin | State |
| ---- | -------------- | ----- |
| Playlists | User A cannot add / remove / reorder tracks in User B's playlist; cannot edit it; cannot delete it | ✅ `PublishedContentPolicyTest` + `UnauthorizedActionTest` |
| Playlists | A private playlist 404s for a non-owner (the route exists, the mount check does the work) | ✅ `PublishedContentPolicyTest` |
| Communities | A non-mod cannot pin / lock / remove a post; a banned user cannot comment; a locked thread rejects replies | ✅ `CommunityPolicyTest` |
| Community settings | A plain member cannot change the community settings | ⬜ |
| Messaging | User A cannot read or reply to a thread they are not a participant in | ✅ `PrivateSurfacePolicyTest` |
| Articles | User A cannot edit or delete User B's article | ✅ `PublishedContentPolicyTest` |
| Track edit | User A cannot replace User B's cover or change the metadata | ⬜ |
| Notifications | User A cannot mark User B's notification as read | ✅ `PrivateSurfacePolicyTest` |
| Queue | User A's queue is not visible to (or mutable by) User B | ⬜ |

### 9. Add a "no new file-deletion path" guard for the new disks

`tests/Feature/Music/UploadAuditTest.php` walks `app/` for
file-deletion patterns and pins the allow-list. During the
remediation its pattern was tightened (it now also matches a delete
through a filesystem-adapter variable, which the old pattern missed)
and three previously unguarded callers were added to the allow-list:
`UpdateTrack`, `Articles\Editor` and
`Communities\UpdateCommunityProfile`.

**Suggested follow-up:** make sure the allow-list stays in sync with
[`AGENTS.md`](../AGENTS.md), which documents each caller's scope.

---

## 🟢 Web server hardening

### 10. Disable script execution inside the public storage

`public/storage` is a symlink to `storage/app/public`. Every file in
there is validated by a server-detected MIME allow-list (no SVG, no
executable), and the file names are generated — so this is defence
in depth, not a live hole.

**Apache** (add to `public/.htaccess`):

```apache
<Directory "storage/app/public">
    php_flag engine off
</Directory>
```

**nginx**:

```nginx
location ^~ /storage/ {
    add_header X-Content-Type-Options nosniff;
    # no PHP handler below this location
}
```

**Caddy**:

```
@storage path /storage/*
header @storage X-Content-Type-Options nosniff
```

*Audit reference: L-6.*

### 11. Keep the dependency tree patched

The remediation cleared every advisory:

| Package | Before | After |
| ------- | ------ | ----- |
| `laravel/framework` | v13.35.0 | v13.45.0 |
| `livewire/livewire` | v4.4.7 | v4.4.11 |
| `symfony/http-foundation` | v8.1.8 | v8.2.0 |
| `symfony/http-kernel` | v8.1.8 | v8.1.13 |
| `symfony/mailer` | v8.1.7 | v8.2.0 |
| `web-auth/webauthn-lib` | 5.3.x (vulnerable) | 5.3.17 |

**Suggested follow-up:** run `composer audit` (and `npm audit`) on
every dependency update. The npm advisories that remain are all in
the dev toolchain (`vitest`, `tinypool`, `shell-quote`, `ws`) and
are not shipped to production.

### 12. Re-run the audit periodically

The audit was a point-in-time review. The checklist in [`AGENTS.md`](../AGENTS.md)
is the standing reference — run it against every new Livewire
component before it is merged, and re-run the full audit whenever
the dependency tree moves.

---

## Done (for context)

| Finding | Fix |
| ------- | --- |
| C-1 stored XSS in community posts | `App\Support\MarkdownRenderer` |
| H-1 private-track metadata leak | `GlobalPlayer::visibleTrack()` |
| H-2 private-track lyrics leak | `LyricsModal::openLyrics()` visibility check |
| M-1 private audio on the public disk | the private `tracks` disk + `AudioStreamController::peaks()` |
| M-2 no rate limiting | `App\Support\Throttle` |
| M-3 no CSP | `App\Http\Middleware\SecurityHeaders` |
| M-4 no `trustProxies` | `TRUSTED_PROXIES` |
| M-5 no `SESSION_SECURE_COOKIE` | `.env.example` |
| L-1 playlist title length | `CreatePlaylist` + the queue form |
| L-2 community settings array | allow-listed against `Community::defaultSettings()` |
| L-3 search query length | capped at 100 characters |
| L-5 `#[Locked]` | every model-typed public property |
| Clickjacking (no `X-Frame-Options` in Laravel 13) | `SecurityHeaders` sets `SAMEORIGIN`; only the embed route is framable |
