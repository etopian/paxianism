# Paxianism — the features

*This page presents the platform the way we present it to the world: what
Paxianism does, and what it looks like doing it. Every screenshot below lives
in `htdocs/public/images/features/` and is shown — with the same copy — on the
in-app marketing page at **`/features`**
(`App\Livewire\Features` + `resources/views/livewire/features.blade.php`).
When you change a feature in a way the screenshot shows, re-shoot it; when you
add a feature, give the page a section.*

Paxianism is a music platform with a conscience: artists publish, listeners
discover, and nobody is ranked by an algorithm. Everything below ships today —
these are the features of the app, not a roadmap.

## At a glance

| Area | What you get |
| --- | --- |
| Listening | Front page curation, the stream, the global player with a persistent queue, waveforms, likes, reposts, comments, lyrics, share & embed |
| Publishing | SoundCloud-style uploads with audio metadata, waveform processing, cover art with extracted colours, schedules, permissions, licensing |
| Identity | Personas (public identities) with banner profiles, per-persona teams, profile sections, follow graphs |
| Releases | Albums and playlists with covers, drag & drop tracklists, private drafts, share sheets |
| Discovery | Typesense-powered search, tags, trending albums, human curation — no recommendation algorithms |
| Community | Communities with moderation tooling, articles about any track, artist services, an event calendar |
| For the artist | Audience statistics (plays, listeners, countries, sources), a library, notifications, direct messages |
| Trust & safety | Policies everywhere, rate limits, a private audio disk, a human check (Cloudflare Turnstile), an admin panel with impersonation and quotas |

---

## The front page

![The front page hero](../htdocs/public/images/features/hero.png)

The front page is the curated face of the platform: the mission up top, the
**"Hear what's trending"** albums right beneath it, and the tracks an
administrator put on the front page below that. A signed-in account skips the
hero and opens straight on the curation.

![Trending albums](../htdocs/public/images/features/trending-albums.png)

Every tile is play-only: press it and the album's public tracks replace the
queue and the first one starts. The row is a carousel — swipe on a phone,
arrows on a desktop — and the whole curated list lives on the explore page at
`/albums`.

## The stream and the track card

![The stream](../htdocs/public/images/features/stream.png)

`/stream` is the chronological feed of the latest public tracks. It is the
discovery surface — newest first, no ranking, no "suggested for you".

![A track card](../htdocs/public/images/features/track-card.png)

Each card carries the artwork with its cover-derived gradient, a peaks-only
waveform that follows the player, the play counter, and the actions: like,
repost, share, add to queue (top right, deliberately bigger than the rest), a
menu for playlists/communities/related tracks, lyrics when the track has
them, and the download when the artist allows it.

## The track page

![The track page](../htdocs/public/images/features/track-page.png)

The hero holds the artwork (click it for the full-size lightbox), the
description, the tags, the genre, and the credits; the sidebar holds the
artist, the related tracks and the "write an article about this track" hint.
Dark mode is a first-class appearance everywhere:

![The track page in dark mode](../htdocs/public/images/features/track-page-dark.png)

### Comments

![Comments](../htdocs/public/images/features/track-comments.png)

A comment composer with @mentions, timestamps that jump back into the
waveform, and per-track permission — the artist can close comments on any
track, and the server enforces it.

### Lyrics, share and embed

![The lyrics modal](../htdocs/public/images/features/lyrics-modal.png)

Lyrics are editable while uploading and later, shown in a modal from any
track card.

![The share modal](../htdocs/public/images/features/share-modal.png)

The share modal builds the per-network targets **server side** from the
track's current URL — a renamed artist never hands out a stale link — and the
**Embed** tab hands over a ready-to-paste iframe with a live preview:

![The embed tab](../htdocs/public/images/features/embed-modal.png)

Third-party sites can frame the player; the embedding configuration (nginx /
Apache / Caddy) is documented for self-hosters.

### The cover lightbox

![The cover lightbox](../htdocs/public/images/features/cover-lightbox.png)

Every cover opens full-screen, and the arrows page through the covers of the
page.

## The global player

![The player bar](../htdocs/public/images/features/player.png)

One player, mounted once, persists across navigation: the track you started
on the front page keeps playing while you browse. The bar carries the like
heart, a follow button for the artist of the playing track, shuffle, repeat
(off / all / one), and the queue.

![The queue panel](../htdocs/public/images/features/queue-panel.png)

The queue is a real surface: drag & drop reordering (chevrons on a touch
screen), remove, jump to any track, and **save the whole queue as a playlist**
in one click. It works for guests too — a visitor's queue lives in their
session until they sign in. Positions are remembered per track, so a reload
continues where you left off.

## Profiles and personas

![A profile](../htdocs/public/images/features/profile.png)

A profile is a **persona** — a public identity. An account can hold several
(the default one is created at registration, the limit is per account), act
as any of them, and hand out per-persona roles to collaborators. The header
always names the persona acting, so it is never ambiguous who publishes.

![The personas page](../htdocs/public/images/features/personas.png)

Profiles carry tabbed sections — tracks, popular tracks, albums, playlists
(sets), articles, events, services, reposts — each of which the artist can
hide, plus a profile-scoped track search that can never surface a private
track to a visitor.

## Albums and playlists

![An album page](../htdocs/public/images/features/album.png)

An album is a release: a fixed tracklist, a cover, a release date. A playlist
is a curation the owner keeps editing. They share every mechanic — covers,
drag & drop tracklists, privacy, share sheets, the "add to play queue"
button — and have separate URLs and separate profile tabs.

![The albums explore page](../htdocs/public/images/features/albums-explore.png)

![The albums tab of a profile](../htdocs/public/images/features/profile-albums.png)

## Search and tags

![The search page](../htdocs/public/images/features/search.png)

Search runs on Typesense (with a database fallback so a search page never
500s) across tracks, personas, playlists — and services. Only **public**
content is indexed; blocked personas are filtered out of the results even if
they are still in the index.

## Uploads

![The upload form](../htdocs/public/images/features/upload.png)

The upload form mirrors what an artist expects: artwork with a cropper, audio
with an upload progress bar, permalink, main artists, genre (44 seeded
genres) and free-form tags, description, visibility (public / private /
**scheduled release** — the track flips public automatically at its time),
eight permission switches (downloads, offline listening, RSS, embed, app
playback, comments, revealing comments, revealing stats), advanced metadata
(label, ISRC, P-line, composer…), a 20-second preview clip, and licensing
including the Creative Commons set.

The form reads the **file itself**: the title pre-fills from the file name,
the ID3 tags fill the fields the artist left empty, and an embedded album
cover becomes the track's artwork. Behind the scenes a queue worker decodes
the audio with ffmpeg, generates the waveform peaks, and — when the cover
allows it — extracts the four gradient colours from the artwork, so every
card is painted with the track's own palette on first paint.

Artists get a **storage allowance in seconds of audio** (three hours by
default, administrator-editable per account) measured before the file is
written, and a library that shows tracks that are still processing:

![The library](../htdocs/public/images/features/library.png)

## Audience statistics

![Track statistics](../htdocs/public/images/features/track-stats.png)

Every track has a stats page for its artist: plays, listeners, likes,
reposts, comments, plays per day, and the audience breakdown — **countries**
(a world map tinted by share), **sources** (profile, playlist, search, embed,
another site…) and **referrers**. The audience is aggregated by design:
a country is resolved, an address is never stored, and there is no list of
listeners anywhere in the app.

## Articles

![An article](../htdocs/public/images/features/article.png)

Long-form writing lives next to the music: articles are written in markdown,
can pin **any public track on the platform** as their subject (an article is
a piece of writing *about* a song, whoever released it), carry covers, and
are reposted like tracks.

## Events

![The events tab](../htdocs/public/images/features/events.png)

An artist announces dates from their own profile: venue, city, country,
tickets link, any number of extra links, and a description. Announcing an
event notifies the followers; past events stay listed under their own
heading.

## Services

![The services directory](../htdocs/public/images/features/services.png)

Artists can offer what they do — mixing & mastering, session guitar, custom
beats — with a rich-text body written in a Tiptap editor (bubble toolbar,
images with resize and alignment), a location, and a searchable public
directory at `/services`.

## Communities

![Communities](../htdocs/public/images/features/communities.png)

Communities are the flagship social surface: membership, posting (with a
pinned track), comments, votes, subscriptions, pins and locks, a moderation
team with a mod log and a ban list. A track card's menu posts the track
straight into a community.

## Messaging and notifications

![Messages](../htdocs/public/images/features/messages.png)

Direct messages with read markers, live badges in the header (broadcast over
WebSockets, with polling as the fallback), and a deletion window: a message
can be unsent until the other side has seen it or ten minutes have passed.

![Notifications](../htdocs/public/images/features/notifications.png)

The bell collects the social life of the account — likes, comments, reposts,
new followers, event announcements, related-track mentions, messages — and
lights up live.

## The phone

![The stream on a phone](../htdocs/public/images/features/mobile-stream.png)

![A track page on a phone](../htdocs/public/images/features/mobile-track.png)

The layout is responsive throughout, the installable PWA puts Paxianism on a
home screen as an app icon (see `/install`), and passkeys sign you in without
a password.

## For the administrators

![The admin panel](../htdocs/public/images/features/admin.png)

A policy-gated admin panel: accounts (search, filters, editing, quotas in
hours of audio and personas per account, roles and permissions), personas
with blocking, custom roles, processing-track diagnostics, and
super-admin-only impersonation with a visible banner.

![Curating the front page](../htdocs/public/images/features/admin-promoted.png)

The front page and the trending-albums row are curated by hand: promote a
track, add an album, drag the rows into order. Curation is a feature, not a
black box — which is the point of the whole platform.

## Under the hood (the part listeners never see, but benefit from)

- **Policies, not vibes.** Every "may this account do this?" question is
  answered by a Laravel policy; there is no blanket super-admin bypass.
- **A private audio disk.** Audio never sits on the public web root: streams
  are authorised per request, anti-scraping layers (rate limits, budgets,
  bot flagging, robots rules) make bulk download expensive, and revocation
  is instant when a track goes private or a persona is blocked.
- **A human check.** Cloudflare Turnstile can gate playback and the auth
  forms; media requests can never solve a challenge, so the gate holds
  playback instead.
- **CSP everywhere.** A nonce-based Content-Security-Policy with no
  `unsafe-inline` scripts, and an Alpine build that can't `eval`.
- **Feeds that behave.** Every paginated page has its own URL, every list is
  server-rendered, and the sitemap splits per content type with only public
  content listed.
