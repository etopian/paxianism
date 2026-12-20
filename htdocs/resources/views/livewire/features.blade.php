{{-- The public "Features" page (`/features`).

     The marketing tour of the platform: what Paxianism does,
     shown with real screenshots (`public/images/features/`).
     The same copy -- with the same pictures -- lives in
     `docs/FEATURES.md` in the repository root; when a feature
     changes in a way a screenshot shows, re-shoot it and keep
     the two in step.

     The page is pure content -- there is no state and no action
     behind it, and no Alpine: every expression below would have
     to parse under the CSP-safe build, so there are none. The
     palette is the house one: zinc neutrals with a rose accent.

     The highlight cards render their icon with `<flux:icon
     :icon="...">` -- the PROP form, never the dynamic component
     name `<flux:icon.{{ ... }}>`: the Blaze resolver resolves a
     dynamic Flux component name to ITSELF and the view recurses
     (see the "add to playlist" modal in AGENTS.md). --}}

<div class="mx-auto w-full max-w-5xl space-y-16 py-6 sm:py-10" data-test="features-page">
    {{-- The hero --}}
    <header class="space-y-4" data-test="features-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('The platform, feature by feature') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="features-title">
            {{ __('Everything a musician needs to share their sound') }}
        </h1>

        <p class="max-w-3xl text-lg text-zinc-600 dark:text-zinc-300" data-test="features-tagline">
            {{ __('Publish with waveforms and real metadata. Build a profile that is yours. Curate albums, write about music, announce dates, offer your craft — and see who is listening, by country and by source, without ever profiling a single listener.') }}
        </p>

        <div class="flex flex-wrap gap-3 pt-2">
            @guest
                <a
                    href="{{ route('register') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="features-cta-join"
                >
                    <flux:icon.user-plus class="size-4" />
                    {{ __('Join Paxianism ') }}
                </a>

                <a
                    href="{{ route('login') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    data-test="features-cta-login"
                >
                    <flux:icon.arrow-right-start-on-rectangle class="size-4" />
                    {{ __('Log in') }}
                </a>
            @endguest

            @auth
                <a
                    href="{{ route('tracks.upload') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="features-cta-upload"
                >
                    <flux:icon.arrow-up-tray class="size-4" />
                    {{ __('Upload your music') }}
                </a>
            @endauth

            <a
                href="{{ route('about') }}"
                wire:navigate
                class="inline-flex items-center gap-2 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                data-test="features-cta-about"
            >
                <flux:icon.flag class="size-4" />
                {{ __('Read our mission') }}
            </a>
        </div>
    </header>

    {{-- The highlights: every headline feature in one glance --}}
    <section class="space-y-4" data-test="features-highlights-section">
        <x-section-heading icon="bolt">
            {{ __('At a glance') }}
        </x-section-heading>

        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3" data-test="features-highlights">
            @foreach ([
                'player' => [
                    'icon' => 'speaker-wave',
                    'title' => __('A player that follows you'),
                    'text' => __('One player for the whole site: waveforms, a queue you can drag into order, shuffle, repeat and play counts — and the music keeps playing while you browse.'),
                ],
                'publishing' => [
                    'icon' => 'arrow-up-tray',
                    'title' => __('Publishing with real metadata'),
                    'text' => __('Uploads that read the file itself: ID3 tags, embedded cover art, waveform peaks, genres, tags, licensing and a scheduled release date.'),
                ],
                'personas' => [
                    'icon' => 'user-group',
                    'title' => __('Personas'),
                    'text' => __('One account, several public identities. Act as a band, a label or yourself — the header always names who is publishing.'),
                ],
                'albums' => [
                    'icon' => 'rectangle-stack',
                    'title' => __('Albums & playlists'),
                    'text' => __('Albums are releases, playlists are curation. Both carry covers, ordered tracklists, privacy and their own share sheets.'),
                ],
                'discovery' => [
                    'icon' => 'magnifying-glass',
                    'title' => __('Discovery without algorithms'),
                    'text' => __('Full-text search, tags, trending albums and front pages curated by hand. No recommendations pushed at anybody.'),
                ],
                'audience' => [
                    'icon' => 'chart-bar',
                    'title' => __('Audience statistics'),
                    'text' => __('Plays, listeners, countries, sources and referrers for every track — aggregated, anonymous by design, never a list of people.'),
                ],
                'communities' => [
                    'icon' => 'chat-bubble-left-right',
                    'title' => __('Communities'),
                    'text' => __('Spaces with membership, posts, comments, votes and a moderation team with its own log and ban list.'),
                ],
                'articles' => [
                    'icon' => 'document-text',
                    'title' => __('Articles'),
                    'text' => __('Long-form writing about any track on the platform — whoever released it — with covers, reposts and comments.'),
                ],
                'events' => [
                    'icon' => 'calendar-days',
                    'title' => __('An event calendar'),
                    'text' => __('Announce dates with venue, city, tickets and extra links. Followers hear about it the moment it is announced.'),
                ],
                'services' => [
                    'icon' => 'briefcase',
                    'title' => __('Services'),
                    'text' => __('Offer what you do — mixing, mastering, session work — with a rich-text page and a searchable public directory.'),
                ],
                'messages' => [
                    'icon' => 'envelope',
                    'title' => __('Messaging & notifications'),
                    'text' => __('Direct messages with read markers and live badges, and a bell that collects the social life of the account.'),
                ],
                'pwa' => [
                    'icon' => 'device-phone-mobile',
                    'title' => __('An app without a store'),
                    'text' => __('Add Paxianism to a home screen as an app icon, sign in with a passkey, and carry it in your pocket.'),
                ],
            ] as $key => $highlight)
                <li
                    class="flex items-start gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="features-highlight-{{ $key }}"
                >
                    <flux:icon :icon="$highlight['icon']" class="mt-0.5 size-5 shrink-0 text-rose-500" />
                    <div class="space-y-1">
                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $highlight['title'] }}</h3>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $highlight['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Curation & the stream --}}
    <section class="space-y-4" data-test="features-section-discovery">
        <x-section-heading icon="sparkles">
            {{ __('Curation, not a feed') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The front page is put together by people: the mission, the trending albums and the tracks an administrator chose to feature. The stream beside it is chronological — the latest public tracks, newest first. Nothing is ranked, nothing is "suggested for you".') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/hero.png') }}"
            alt="The front page: the mission hero above the trending albums"
            :width="1252" :height="375"
            caption="{{ __('The front page for a visitor — the mission and the curated tracks beneath it.') }}"
            test="features-shot-hero"
        />

        <x-features-shot
            src="{{ asset('images/features/trending-albums.png') }}"
            alt="The trending albums carousel"
            :width="1252" :height="292"
            test="features-shot-trending"
        />

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/stream.png') }}"
                alt="The stream: the latest public tracks"
                :width="1240" :height="1000"
                caption="{{ __('The stream — newest first, no ranking.') }}"
                test="features-shot-stream"
            />
            <x-features-shot
                src="{{ asset('images/features/track-card.png') }}"
                alt="A track card with artwork, waveform and actions"
                :width="1240" :height="212"
                caption="{{ __('A track card — artwork, waveform, play count, and the actions one click away.') }}"
                test="features-shot-track-card"
            />
        </div>
    </section>

    {{-- The track page --}}
    <section class="space-y-4" data-test="features-section-track">
        <x-section-heading icon="musical-note">
            {{ __('A page for every track') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Every track gets its own address — artist and title in the URL, ready to share. The hero carries the artwork (click it for the full-size view), the story behind the track, its tags and its credits; the sidebar carries the artist, the related tracks and the writing it inspired. Dark mode is a first-class appearance everywhere.') }}
        </p>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/track-page.png') }}"
                alt="A track page in light mode"
                :width="1240" :height="940"
                caption="{{ __('Light mode.') }}"
                test="features-shot-track-light"
            />
            <x-features-shot
                src="{{ asset('images/features/track-page-dark.png') }}"
                alt="The same track page in dark mode"
                :width="1240" :height="940"
                caption="{{ __('Dark mode.') }}"
                test="features-shot-track-dark"
            />
        </div>

        <x-features-shot
            src="{{ asset('images/features/cover-lightbox.png') }}"
            alt="A cover opened full-screen in the lightbox"
            :width="1440" :height="900"
            caption="{{ __('Every cover opens full-screen, and the arrows page through the covers of the page.') }}"
            test="features-shot-lightbox"
        />

        <x-features-shot
            src="{{ asset('images/features/track-comments.png') }}"
            alt="The comments of a track, with mentions and timestamps"
            :width="839" :height="472"
            caption="{{ __('Comments with @mentions and timestamps that jump back into the waveform — and a switch the artist controls.') }}"
            test="features-shot-comments"
        />

        <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/lyrics-modal.png') }}"
                alt="The lyrics modal"
                :width="308" :height="281"
                caption="{{ __('Lyrics, readable from any track card.') }}"
                test="features-shot-lyrics"
            />
            <x-features-shot
                src="{{ asset('images/features/share-modal.png') }}"
                alt="The share modal with the track link and the share targets"
                :width="532" :height="484"
                caption="{{ __('Sharing — the link and the networks, built from the track’s current address.') }}"
                test="features-shot-share"
            />
        </div>

        <div class="mx-auto w-full max-w-md">
            <x-features-shot
                src="{{ asset('images/features/embed-modal.png') }}"
                alt="The embed tab: an iframe snippet with a live preview"
                :width="532" :height="780"
                caption="{{ __('And the embed: a ready-to-paste player for any other site.') }}"
                test="features-shot-embed"
            />
        </div>
    </section>

    {{-- The player --}}
    <section class="space-y-4" data-test="features-section-player">
        <x-section-heading icon="play">
            {{ __('A player that follows you') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Start a track anywhere and keep browsing: the player stays with you, remembers where you were, and keeps the queue in order. Like the playing track, follow its artist, shuffle, repeat — or save the whole queue as a playlist in one click. It works for signed-out visitors too.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/player.png') }}"
            alt="The player bar with the playing track"
            :width="1440" :height="42"
            test="features-shot-player"
        />

        <div class="mx-auto w-full max-w-md">
            <x-features-shot
                src="{{ asset('images/features/queue-panel.png') }}"
                alt="The queue panel with the up-next list"
                :width="430" :height="238"
                caption="{{ __('The queue — reorder it, or save it as a playlist.') }}"
                test="features-shot-queue"
            />
        </div>
    </section>

    {{-- Personas --}}
    <section class="space-y-4" data-test="features-section-personas">
        <x-section-heading icon="user-group">
            {{ __('Be who you are — several times over') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('A profile is a persona: a public identity with its own banner, its own sections and its own team. An account can hold several and act as any of them — a solo project, a band, a label — and hand out per-persona roles to collaborators. The header always names the persona acting, so it is never ambiguous who published.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/profile.png') }}"
            alt="A profile page with banner, avatar and track tabs"
            :width="1240" :height="1000"
            test="features-shot-profile"
        />

        <x-features-shot
            src="{{ asset('images/features/personas.png') }}"
            alt="The personas management page"
            :width="1440" :height="800"
            test="features-shot-personas"
        />
    </section>

    {{-- Albums & playlists --}}
    <section class="space-y-4" data-test="features-section-albums">
        <x-section-heading icon="rectangle-stack">
            {{ __('Albums are releases. Playlists are curation.') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('An album is a fixed tracklist with a cover and a release date; a playlist is a collection you keep editing. Both get covers, drag-and-drop ordering, privacy and their own pages, tabs and share sheets.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/album.png') }}"
            alt="An album page with its tracklist"
            :width="1240" :height="564"
            test="features-shot-album"
        />

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/albums-explore.png') }}"
                alt="The albums explore page"
                :width="1240" :height="420"
                caption="{{ __('The public album directory.') }}"
                test="features-shot-albums-explore"
            />
            <x-features-shot
                src="{{ asset('images/features/profile-albums.png') }}"
                alt="The albums tab of a profile"
                :width="1240" :height="685"
                caption="{{ __('An artist’s releases, on their profile.') }}"
                test="features-shot-profile-albums"
            />
        </div>
    </section>

    {{-- Search --}}
    <section class="space-y-4" data-test="features-section-search">
        <x-section-heading icon="magnifying-glass">
            {{ __('Find it — tracks, artists, playlists, services') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Full-text search across the public catalogue, with tags that follow the tracks that match. Only public content is ever indexed, and the page keeps answering even if the search server is down.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/search.png') }}"
            alt="The search page with track, artist and playlist results"
            :width="1240" :height="1000"
            test="features-shot-search"
        />
    </section>

    {{-- Publishing --}}
    <section class="space-y-4" data-test="features-section-upload">
        <x-section-heading icon="arrow-up-tray">
            {{ __('Upload once. Everything else is done for you.') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The upload form reads the file itself: the title follows the file name, the ID3 tags fill in what you left empty, an embedded cover becomes the artwork, and the waveform and the cover’s own colours are generated while you go on with your day. Set a release date and the track goes public on its own; choose a licence, close the comments, allow or refuse downloads — every switch is enforced on the server.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/upload.png') }}"
            alt="The upload form"
            :width="1440" :height="1200"
            test="features-shot-upload"
        />

        <x-features-shot
            src="{{ asset('images/features/library.png') }}"
            alt="The library: the account's own tracks"
            :width="1440" :height="1000"
            caption="{{ __('The library — your tracks, likes and playlists, including anything still processing.') }}"
            test="features-shot-library"
        />
    </section>

    {{-- The audience --}}
    <section class="space-y-4" data-test="features-section-audience">
        <x-section-heading icon="chart-bar">
            {{ __('Know your audience. Not their names.') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Every track carries a stats page: plays, listeners, likes, reposts and comments, plays per day, and the audience by country, by source and by referrer. It is aggregated by design — a country is resolved, an address is never stored, and there is no list of listeners anywhere in the app.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/track-stats.png') }}"
            alt="The audience statistics of a track"
            :width="1440" :height="1100"
            test="features-shot-stats"
        />
    </section>

    {{-- Community --}}
    <section class="space-y-4" data-test="features-section-community">
        <x-section-heading icon="users">
            {{ __('A community around the music') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Communities with membership, posts and votes — and a moderation team with its own log. Articles written about any track on the platform. An event calendar that notifies the followers. And a directory where artists offer their craft.') }}
        </p>

        <x-features-shot
            src="{{ asset('images/features/communities.png') }}"
            alt="The communities directory"
            :width="1240" :height="445"
            test="features-shot-communities"
        />

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/article.png') }}"
                alt="An article about a track"
                :width="1240" :height="1000"
                caption="{{ __('Writing about music — pinned to any public track.') }}"
                test="features-shot-article"
            />
            <div class="space-y-4">
                <x-features-shot
                    src="{{ asset('images/features/events.png') }}"
                    alt="The events tab of a profile"
                    :width="1240" :height="408"
                    caption="{{ __('The artist’s calendar.') }}"
                    test="features-shot-events"
                />
                <x-features-shot
                    src="{{ asset('images/features/services.png') }}"
                    alt="The services directory"
                    :width="1240" :height="337"
                    caption="{{ __('Services on offer.') }}"
                    test="features-shot-services"
                />
            </div>
        </div>
    </section>

    {{-- Messaging & notifications --}}
    <section class="space-y-4" data-test="features-section-messages">
        <x-section-heading icon="envelope">
            {{ __('Stay in the conversation') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Direct messages with read markers and a window to unsend, a bell that lights up the moment a like, a comment or a follow lands, and messages that arrive while you browse. Everything live — no refresh needed.') }}
        </p>

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/messages.png') }}"
                alt="A conversation in messages"
                :width="1440" :height="850"
                test="features-shot-messages"
            />
            <x-features-shot
                src="{{ asset('images/features/notifications.png') }}"
                alt="The notifications page"
                :width="1440" :height="900"
                test="features-shot-notifications"
            />
        </div>
    </section>

    {{-- The phone --}}
    <section class="space-y-4" data-test="features-section-mobile">
        <x-section-heading icon="device-phone-mobile">
            {{ __('Made for the phone in your pocket') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The whole platform adapts to a small screen, and the installable app puts Paxianism on your home screen as an icon — no store, nothing to update by hand, passkeys instead of passwords.') }}
        </p>

        <div class="grid grid-cols-2 items-start gap-4">
            <x-features-shot
                src="{{ asset('images/features/mobile-stream.png') }}"
                alt="The stream on a phone"
                :width="420" :height="900"
                test="features-shot-mobile-stream"
            />
            <x-features-shot
                src="{{ asset('images/features/mobile-track.png') }}"
                alt="A track page on a phone"
                :width="420" :height="900"
                test="features-shot-mobile-track"
            />
        </div>
    </section>

    {{-- For the administrators --}}
    <section class="space-y-4" data-test="features-section-admin">
        <x-section-heading icon="wrench">
            {{ __('Curation is a job — and it has tools') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('A policy-gated admin panel: accounts with per-account quotas, roles and permissions, persona moderation, and the two rooms that make the platform what it is — the front page and the trending row, both ordered by hand, by people.') }}
        </p>

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
            <x-features-shot
                src="{{ asset('images/features/admin.png') }}"
                alt="The admin overview"
                :width="1216" :height="850"
                test="features-shot-admin"
            />
            <x-features-shot
                src="{{ asset('images/features/admin-promoted.png') }}"
                alt="Curating the front page tracks"
                :width="1216" :height="900"
                caption="{{ __('Ordering the front page by hand.') }}"
                test="features-shot-admin-promoted"
            />
        </div>
    </section>

    {{-- The principles --}}
    <section class="space-y-4" data-test="features-principles">
        <x-section-heading icon="shield-check">
            {{ __('What sits under all of it') }}
        </x-section-heading>

        <ul class="space-y-2" data-test="features-principles-list">
            @foreach ([
                __('Every “may this account do this?” question is answered by a policy — there is no blanket bypass for anybody.'),
                __('Audio lives on a private disk and is authorised per request; bulk scraping is expensive, and revoking a track is instant.'),
                __('A human check can gate playback and the auth forms — a script has to earn its session like everybody else.'),
                __('A strict content-security-policy with no inline scripts, and a script-free build of Alpine underneath.'),
                __('Every list has its own address, every page is rendered on the server, and the sitemap lists public content only.'),
            ] as $principle)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $principle }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Join --}}
    <section
        class="space-y-4 rounded-lg border border-zinc-200 bg-zinc-50 p-6 sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
        data-test="features-join"
    >
        <x-section-heading icon="hand-raised">
            {{ __('Try it for yourself') }}
        </x-section-heading>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Everything on this page ships today. Create an account, upload a track, and see your music on a page of its own in minutes.') }}
        </p>

        <div class="flex flex-wrap gap-3 pt-1">
            @guest
                <a
                    href="{{ route('register') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="features-join-register"
                >
                    <flux:icon.user-plus class="size-4" />
                    {{ __('Join Paxianism') }}
                </a>

                <a
                    href="{{ route('login') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    data-test="features-join-login"
                >
                    <flux:icon.arrow-right-start-on-rectangle class="size-4" />
                    {{ __('Log in') }}
                </a>
            @endguest

            @auth
                <a
                    href="{{ route('tracks.upload') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="features-join-upload"
                >
                    <flux:icon.arrow-up-tray class="size-4" />
                    {{ __('Upload your music') }}
                </a>
            @endauth
        </div>
    </section>
</div>
