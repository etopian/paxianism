# Cloudflare Turnstile

How Turnstile keeps bots away from the things that should not be
free for a script: the auth forms, and a guest's FIRST audio-URL
mint (playback and download alike).

> **Status: IMPLEMENTED** (disabled by default).
> Everything below is in the codebase. The rollout order of §5 is
> done; what is left for a deployment is only §5's last step — set
> `TURNSTILE_ENABLED=true` and the key pair in the env, and watch
> the logs before flipping anything to enforced.

---

## 0. The mechanism in one paragraph

Turnstile is Cloudflare's CAPTCHA replacement. You embed a widget
(usually the invisible variant), the widget hands the browser a token
(form field `cf-turnstile-response`), and your **server** exchanges
that token with Cloudflare's `siteverify` API:

```
POST https://challenges.cloudflare.com/turnstile/v0/siteverify
  secret=<server secret>
  response=<the token from the browser>
  remoteip=<the client address>

→ {"success": true|false, "challenge_ts": ..., "hostname": ..., "error-codes": [...]}
```

Only a real browser that actually ran the widget JavaScript gets a
token, and tokens are **single-use** and expire after **5 minutes**.
So a bot can no longer scrape with an HTTP loop: it has to run a real
browser and solve the challenge on every verification, which is
orders of magnitude more expensive. Turnstile is free and does not
set a cookie (GDPR-friendly, unlike reCAPTCHA).

---

## 1. The one rule that matters here

**Media requests cannot solve challenges.** An `<audio>` element (and
therefore WaveSurfer.js, which drives one) never executes JavaScript
on its fetches, so Turnstile can never sit **on**
`GET /audio/{stream_key}` -- it would break every play. The embed
(`GET /embed/...`) cannot take it either: it is loaded inside a
third-party site's iframe, without a session, and a challenge there
would break the embed promise the share modal makes.

That is fine, because the audio is no longer addressed by a guessable
URL. Since the anti-scraping work (see
[`AGENTS.md`](../AGENTS.md) → "The audio's anti-scraping layers"),
every address is **opaque and short-lived**. The player builds the
stream URL ITSELF from the payload (`/audio/<stream key>`, zero round
trips); what is still minted on the server by
[`../htdocs/app/Support/AudioUrl.php`](../htdocs/app/Support/AudioUrl.php)
is the signed pair -- the EMBED (`AudioUrl::embed()`) and the click-
minted download (`AudioUrl::download()`):

- the stream route `/audio/{stream_key}` -- plain, authorized by the
  controller's per-request visibility rule; the SESSION is the
  visitor's credential
- `AudioUrl::download()` -- the track card's click-minted download
- `AudioUrl::embed()` -- the embed player's signed iframe URL

**The session (and, since the nginx direct delivery, the
`audio_token` cookie) is the chokepoint, and that is where Turnstile
goes: gate the START of playback for a guest, not the delivery of
the bytes.**

---

## 2. Where it fits

| Surface | Turnstile? | Why |
| --- | --- | --- |
| Register / login / password reset (Fortify) | **YES** -- the classic win | stops bot ACCOUNTS, which are what scrape at artist scale. The registration checkbox pattern already exists (`CreateNewUser` validates before creating anything) |
| A guest's FIRST play (the `data-audio-gate` marker + `GlobalPlayer::audioUrl()` mint fallback) | **YES** | one invisible solve per session, then a session flag covers every later play -- and `verifyHuman()` mints the `audio_token` cookie, so the verified guest gets the same nginx direct delivery a signed-in account has |
| The track card's download item | **YES** | the download is click-minted (`track-download-request` → `GlobalPlayer::mintDownload()`), so the gate applies exactly as it does for playback |
| Track pages, the peaks JSON, the sitemap | **no** | public by design. A challenge there kills SEO, link previews, the sitemap contract and the browser smoke tests |
| `/embed/...` | **NO, never** | breaks the embed contract (see §1) |

The peaks deliberately stay unsigned and slug-addressed (see
`AudioUrl`'s docblock); they are protected *implicitly* -- a guest
gate on the mint does not gate them, but they are a few KB of derived
data and the page they render on is the public surface anyway.

---

## 3. The implementation sketch

### 3.1 Configuration

`.env` / `.env.example` (both the application and the docker one):

```dotenv
TURNSTILE_ENABLED=false            # tests + local dev never hit Cloudflare
TURNSTILE_SITEKEY=0x4AAA...        # the widget's site key
TURNSTILE_SECRET=0x4AAA...         # the siteverify server secret
```

Read from `config/services.php`:

```php
'turnstile' => [
    'enabled' => env('TURNSTILE_ENABLED', false),
    'sitekey' => env('TURNSTILE_SITEKEY'),
    'secret'  => env('TURNSTILE_SECRET'),
],
```

### 3.2 The support class (the only place that talks to Cloudflare)

```php
// htdocs/app/Support/Turnstile.php
final class Turnstile
{
    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled');
    }

    /** The server-side verdict for the current request. */
    public static function verify(Request $request): bool
    {
        if (! self::enabled()) {
            return true;               // tests + local dev pass through
        }

        $response = Http::asForm()->post(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            [
                'secret'   => config('services.turnstile.secret'),
                'response' => (string) $request->input('cf-turnstile-response'),
                'remoteip' => $request->ip(),
            ],
        );

        return (bool) ($response->json('success') ?? false);
    }
}
```

### 3.3 The validation rule

```php
// htdocs/app/Rules/TurnstileToken.php
// -> errors: 'The human check failed. Please try again.'
```

A Laravel rule object that delegates to `Turnstile::verify()`, so
Fortify actions and Livewire components validate it like any other
rule (`'turnstile_token' => [new TurnstileToken]`).

### 3.4 The widget partial

A Blade component (`<x-turnstile-widget />`) rendering:

```html
<div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.sitekey') }}"
     data-theme="auto"></div>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" nonce="{{ ... }}"></script>
```

The script tag MUST carry the CSP nonce (`App\Support\Csp`), exactly
like the three inline scripts the page already carries.

### 3.5 The CSP additions (the biggest gotcha)

`config/app.php` → `csp.directives` must gain Cloudflare's origin:

- `script-src`: `https://challenges.cloudflare.com`
- `frame-src`: `https://challenges.cloudflare.com` -- the widget
  renders inside a Cloudflare-hosted IFRAME. Without the frame
  allowance the widget silently renders nothing, and the only sign of
  it is a line in the browser console (which the smoke tests would
  catch, but only after the fact).

`connect-src` needs nothing: the siteverify call is server-to-server
(PHP outbound, no browser involved).

### 3.6 The guest's playback gate

The flow in `App\Livewire\Player\GlobalPlayer` (server side -- the
CLIENT holds playback back while the `data-audio-gate` marker is
rendered, so an unverified guest never fetches audio at all):

```php
// the view: <div data-audio-gate="{{ Turnstile::gated() ? '1' : '0' }}">
public function audioUrl(int $trackId): ?string
{
    if (Turnstile::gated()) {
        return null;               // the view shows the widget instead
    }
    // ... the existing mint (visibleTrack + AudioUrl::stream)
}

public function verifyHuman(mixed $token): bool   // called by the widget's callback
{
    if (! Turnstile::verifyToken($token, request()->ip())) {
        return false;
    }
    Turnstile::markSessionPassed();
    AudioToken::mint();            // the direct-delivery cookie
    return true;
}
```

- The session flag is the ONLY store: verify once, then every later
  mint (audio, download, peaks config is unaffected) checks the flag.
- A signed-in account skips the gate entirely -- the signed URL and
  the budgets already hold them accountable per account.
- **The widget is solved ON PAGE LOAD, not at the first play.** The
  gate module (`resources/js/turnstile-gate.js`) reads the same
  `data-audio-gate` marker in its `init()` and shows the widget as
  soon as the page is up -- so the challenge (which usually passes
  without interaction) and the `audio_token` mint happen while the
  visitor browses, and the first play is never interrupted.
  `turnstile-verified` clears the player's local gate flag, empties
  the direct-URL cache and fires the batch prefetch
  (`_retryAfterGate()`), so the plays after it start on the nginx
  delivery with zero round trips. The `turnstile-required` window
  event remains the catch-up path for a play that arrives before
  the widget was solved.
- The view needs a visible state for "the widget is up" -- a guest
  must see WHAT is asked of them, not just silence. The player
  bar has the loading-state machinery (`_publishLoadingState`) the
  UI can hang this on.

### 3.7 The download link behind a click

Today the card renders `AudioUrl::download($track)` into the HTML, so
gating the page does not protect downloads. The change: the card's
"Download" item becomes a button that calls a small Livewire action,
which checks `human_verified` (guests) / the account (signed in),
mints with `AudioUrl::download($track)` and hands the href back. One
extra round trip on a deliberate click, and the URL stops being a
string a scraper can harvest from the page.

---

## 4. The caveats

1. **Tokens are single-use.** Never validate inline on every request:
   verify ONCE, set the session flag, and let everything after check
   the flag. A Livewire action re-firing on a flaky connection would
   otherwise consume the token and fail for the user.
2. **Testing.** Everything is gated behind `TURNSTILE_ENABLED=false`
   by default; `tests/` never talks to Cloudflare. The suite that
   guards this (`tests/Feature/Security/AudioAntiScrapingTest.php`)
   and the browser smoke tests must keep passing with the flag off.
3. **Latency budget.** The gate sits in front of a guest's first
   play. That is a real UX cost: measure it. The invisible variant
   usually passes without interaction, but the widget still loads a
   script and an iframe from challenges.cloudflare.com.
4. **It is a cost-raiser, not a wall.** Turnstile-solving farms exist.
   It stacks with the existing layers (signed URLs, per-IP budgets,
   the download budget, nginx `limit_rate`, the access log); it does
   not replace any of them.
5. **Edge challenges are a different tool.** If the site sits behind
   Cloudflare's proxy, edge-level *Managed Challenge* rules are the
   better instrument for HTML pages -- but NEVER point one at
   `/audio/`, for the same "media cannot solve challenges" reason as
   §1.
6. **The widget must not be orphaned.** Two console errors mean the
   widget's iframe lost its parent:
   `api.js?render=explicit: Failed to execute 'postMessage' on
   'DOMWindow': The target origin provided
   ('https://challenges.cloudflare.com') does not match the recipient
   window's origin` and `[Cloudflare Turnstile] Cannot find Widget
   cf-chl-widget-…, consider using turnstile.remove() to clean up a
   widget`. Three rules keep that from happening (all three are
   pinned by
   `../htdocs/tests/Unit/JsModulesTest.php::test_the_turnstile_gate_loads_api_js_once_and_removes_its_widget`):
   load `api.js` **once** per page (the auth forms already load it in
   implicit mode, so the player's gate waits for / reuses it instead
   of injecting a second `?render=explicit` copy), tear a widget down
   with **`turnstile.remove(id)`** rather than `reset()`, and keep the
   strip out of Livewire's morph (**`wire:ignore`**, rendered for
   `Turnstile::enabled()` rather than `Turnstile::gated()` so it is
   never removed from the markup).

---

## 5. Rollout order

1. ~~`Turnstile` support class + rule + widget partial + CSP
   additions, everything disabled by default.~~ — done.
2. ~~Wire into registration / login / password reset (Fortify).~~ —
   done.
3. ~~The guest first-mint gate in `GlobalPlayer` (+ the widget in
   the player bar, + the visible "verify to listen" state).~~ —
   done.
4. ~~The download item behind a click-minted action.~~ — done.
5. **To turn it on for real**: put the site key and the secret in
   the env (`TURNSTILE_ENABLED=true`), create a Turnstile widget
   for the production hostname, and watch the logs (the bot guard's
   `Audio fetched without browser headers.` lines, the nginx audio
   log) before tightening anything else.

---

## 6. What landed (the map)

The sketches above are indicative; the real API is this:

| Piece | File |
| --- | --- |
| The only Cloudflare caller + the session flag | `htdocs/app/Support/Turnstile.php` (`verifyToken()`, `verifyRequest()`, `gated()`, `sessionPassed()`, `markSessionPassed()`) |
| The validation rule | `htdocs/app/Rules/TurnstileToken.php` |
| The form widget (implicit mode, nonce'd script) | `htdocs/resources/views/components/turnstile-widget.blade.php` |
| Registration | `htdocs/app/Actions/Fortify/CreateNewUser.php` (rule on `cf-turnstile-response`, only while enabled) |
| Login | `htdocs/app/Providers/FortifyServiceProvider.php` (`authenticateUsing()` gate + the session flag surviving the double call) |
| Reset-link request | `htdocs/app/Http/Controllers/Auth/SendPasswordResetLink.php` (container-swapped for Fortify's controller) |
| The guest first-mint gate | `htdocs/app/Livewire/Player/GlobalPlayer.php` (`audioUrl()` gate, `turnstileGateRequired()`, `verifyHuman()`, `mintDownload()`) |
| The whole-page URL prefetch (one round trip after the gate) | `GlobalPlayer::audioFileUrls(array $ids)` (`#[Renderless]`, visibility-checked, capped) + `global-player.js` (`_prefetchDirectUrls` / `_collectPageTrackIds`, fired by `_retryAfterGate`) |
| The player's widget (explicit mode, solved on page load) | `htdocs/resources/js/turnstile-gate.js` + the strip in `htdocs/resources/views/livewire/player/global-player.blade.php` |
| The retry / download flow | `htdocs/resources/js/player/global-player.js` (`_requireGate`, `_retryAfterGate`, `_downloadTrack`) |
| The click-minted card download | `htdocs/resources/views/components/track-card-soundcloud.blade.php` + `htdocs/resources/js/track-card.js` (`track-download-request`) |
| CSP origins | `htdocs/config/app.php` (`script-src` + `frame-src`) |
| Env knobs | `TURNSTILE_ENABLED` / `TURNSTILE_SITEKEY` / `TURNSTILE_SECRET` in both `.env.example` files |
| Coverage | `htdocs/tests/Feature/Security/TurnstileTest.php`, `htdocs/tests/Feature/Music/TrackCardMoreMenuTest.php`, `htdocs/tests/Unit/JsModulesTest.php`, `htdocs/tests/Feature/Security/CspNonceTest.php` |

The architecture notes for agents live in
[`AGENTS.md`](../AGENTS.md) → "The human check (Cloudflare
Turnstile)".
