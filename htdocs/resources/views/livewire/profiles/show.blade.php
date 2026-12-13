{{-- SoundCloud-style profile page.
     Three regions stacked vertically:
       1. Hero -- either a banner-overlay hero (when
          the user has uploaded a banner image) or
          the original stacked header. In the banner
          case, the banner is the background, the
          avatar sits at the bottom-left, the name /
          location / stats are next to the avatar,
          and the action button is at the top-right.
          A dark gradient at the bottom keeps the
          white text readable on any banner colour.
       2. Tab bar (userInfoBar) -- All / Popular tracks / Tracks
          / Albums / Playlists / Reposts. Horizontally
          scrollable on mobile so the six tabs don't squish,
          wrapping on desktop. The active tab gets a bottom
          border + rose-500 colour.
       3. Tab content -- the per-tab data layer
          (ownTracks / popularTracks / repostedTracks /
          ownedPlaylists).

     The bio lives IN the hero (both of them), clamped to
     two lines YouTube-style, with a "...more" control
     that opens the About modal -- the full description
     plus the details that don't fit the header
     (location, join month, public counts). The old
     standalone bio block between the hero and the tabs
     is gone. --}}

<div
    class="mx-auto w-full max-w-[1240px] space-y-6"
    {{-- Live preview state for the avatar /
         banner cropper. The image-cropper
         Alpine component dispatches a
         `cropper:editAvatar:preview-ready` /
         `cropper:editBanner:preview-ready`
         window event the moment the user
         clicks "Use this crop" (and a
         `*-preview-cleared` event when they
         pick a new file or cancel). We mirror
         the latest preview URL into Alpine
         state here so the hero / no-banner
         header / edit-modal previews can
         switch to the freshly-cropped image
         in real time -- before the user has
         committed to "Save changes" and the
         file has landed on the public disk.
         Falling back to the saved
         `StorageUrl::public(...)` happens
         automatically when the property is
         empty (the `previewAvatarUrl` /
         `previewBannerUrl` defaults to `null`,
         and the `@if`-equivalent ternary in
         each `src` picks the right one). --}}
    x-data="cropperPreview({
        watchProperty: 'showEditProfileModal',
        closedEvent: 'profile-modal-closed',
    })"
>
    @if ($persona->isBlocked())
        {{-- Moderation notice. The page is only reachable for a
             blocked persona by its managers and a
             `moderate-content` holder -- this tells THEM why the
             persona is gone from the public site. --}}
        <div
            class="mb-4 rounded-lg border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200"
            data-test="persona-blocked-notice"
        >
            <p class="inline-flex items-center gap-2 font-medium">
                <flux:icon.no-symbol class="h-4 w-4" />
                {{ __('This persona is blocked by moderation.') }}
            </p>
            <p class="mt-1 text-rose-700 dark:text-rose-300">
                {{ __('Its public profile and its tracks are hidden from the site until the block is lifted. You are seeing this page because you manage the persona (or moderate the platform).') }}
            </p>
        </div>
    @endif
    {{-- Show the banner-overlay hero when
         there's a saved banner OR a fresh
         crop preview. The "no-banner" stacked
         header is the fallback when neither
         is true. `x-show` is the right tool
         here (not `@if`) because the preview
         URL is set by Alpine at runtime --
         after the user has clicked "Use this
         crop" but before they've committed
         to "Save changes" and the file has
         landed on the public disk. --}}
    <div
        x-show="@js((bool) $persona->banner_path) || previewBannerUrl"
        x-cloak
        class="relative -mx-4 overflow-hidden sm:mx-0 sm:rounded-lg"
        data-test="profile-banner-hero"
    >
        {{-- 1a. Banner-overlay hero. The container is
              a single `relative` block. The banner
              image is absolutely positioned to fill
              the whole container, and the header
              content sits on top of it with `relative
              z-10`. A `bg-gradient-to-t` at the
              bottom of the container anchors the
              text to the bottom and gives the white
              text enough contrast on a bright
              banner.

              On mobile the hero is h-32 (still tall
              enough to feel like a banner) and the
              avatar shrinks to h-20. On `sm:` and up
              it grows to h-48 with a h-32 avatar --
              closer to SoundCloud's 198x198 default.

              The action button (Edit / Follow) is
              pushed to the top-right of the hero so
              it doesn't crowd the avatar on mobile.
              A solid white background keeps the
              dark text readable on any banner. --}}
        <img
            {{-- Show the freshly-cropped
                 preview URL (set by Alpine
                 when the user clicks "Use
                 this crop") in preference
                 to the saved image. Falls
                 back to the cache-busted
                 saved URL when no preview
                 is active. --}}
            x-bind:src="previewBannerUrl || @js($persona->banner_path ? \App\Support\StorageUrl::public($persona->banner_path, $persona->bannerVersion()) : '')"
            alt=""
            aria-hidden="true"
            class="absolute inset-0 h-full w-full object-cover"
            data-test="profile-banner"
        />
        <div
            class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/20 to-transparent"
            aria-hidden="true"
        ></div>
        <header
            class="relative flex min-h-32 flex-wrap items-end gap-4 p-4 text-white sm:h-48 sm:gap-6 sm:p-6"
            data-test="profile-header"
        >
            <div
                class="shrink-0"
                data-test="profile-avatar"
            >
                @if ($persona->avatar_path)
                    <img
                        {{-- x-bind:src picks the
                             live preview when
                             the user has clicked
                             "Use this crop"
                             but hasn't saved
                             yet, otherwise the
                             cache-busted saved
                             URL. --}}
                        x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()))"
                        alt="{{ $persona->name }}'s avatar"
                        class="h-20 w-20 rounded-full object-cover shadow-lg ring-2 ring-white sm:h-32 sm:w-32"
                    />
                @else
                    {{-- No saved avatar but
                         the user might be
                         previewing a fresh
                         crop. Show the preview
                         if available. --}}
                    <img
                        x-show="previewAvatarUrl"
                        x-cloak
                        x-bind:src="previewAvatarUrl"
                        alt="{{ $persona->name }}'s avatar"
                        class="h-20 w-20 rounded-full object-cover shadow-lg ring-2 ring-white sm:h-32 sm:w-32"
                    />
                    <div
                        x-show="!previewAvatarUrl"
                        class="flex h-20 w-20 items-center justify-center rounded-full bg-rose-500 text-xl font-semibold text-white shadow-lg ring-2 ring-white sm:h-32 sm:w-32 sm:text-3xl"
                    >
                        {{ $persona->initials() }}
                    </div>
                @endif
            </div>

            <div class="min-w-0 flex-1 pb-1">
                <h1
                    class="truncate text-xl font-semibold drop-shadow sm:text-3xl"
                    data-test="profile-name"
                >
                    {{ $persona->name }}
                </h1>
                <span
                    class="mt-1 inline-flex items-center rounded-full bg-white/20 px-2 py-0.5 text-xs font-semibold uppercase tracking-wide text-white ring-1 ring-inset ring-white/30 backdrop-blur-sm"
                    data-test="profile-type-badge"
                >
                    {{ $persona->type?->label() }}
                </span>
                @if ($persona->location)
                    <p
                        class="mt-1 truncate text-sm opacity-90 sm:mt-2"
                        data-test="profile-location"
                    >
                        {{ $persona->location }}
                    </p>
                @endif

                {{-- Stats overlay the banner too --
                     a single row of three counters
                     next to the avatar. Same data
                     shape as the no-banner layout
                     so the existing tests for the
                     count values still find them. --}}
                <dl
                    class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:mt-3 sm:gap-x-6"
                    data-test="profile-stats"
                >
                    <div class="flex items-baseline gap-1.5">
                        <dt class="opacity-80">{{ __('Tracks') }}</dt>
                        <dd
                            class="font-semibold tabular-nums"
                            data-test="profile-tracks-count"
                        >{{ $persona->tracks_count }}</dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="opacity-80">{{ __('Followers') }}</dt>
                        <dd
                            class="font-semibold tabular-nums"
                            data-test="profile-followers-count"
                        >{{ $persona->followers_count }}</dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="opacity-80">{{ __('Following') }}</dt>
                        <dd
                            class="font-semibold tabular-nums"
                            data-test="profile-following-count"
                        >{{ $persona->following_count }}</dd>
                    </div>
                </dl>

                @if ($persona->bio)
                    {{-- YouTube-style short description: ONE plain
                         sentence (`Persona::bioExcerpt()` -- tags
                         stripped, markdown flattened), with the
                         "...more" control trailing the sentence
                         INLINE. The dispatch is the same
                         `modal-show` event `flux:modal.trigger`
                         sends; written directly so the trigger
                         wrapper (a `<div>`) does not break the
                         `<p>`'s inline flow. Rendered for BOTH
                         heroes -- they are always in the markup
                         and only one is visible at a time. --}}
                    <p
                        class="mt-2 max-w-2xl text-sm opacity-90 sm:mt-3"
                        data-test="profile-header-description"
                    >{{ $persona->bioExcerpt() }}
                        <button
                            type="button"
                            x-on:click="$dispatch('modal-show', { name: 'profile-about' })"
                            class="inline-flex items-center gap-0.5 whitespace-nowrap align-baseline font-semibold hover:opacity-100"
                            data-test="profile-header-more"
                        >
                            <flux:icon.chevron-down class="h-3 w-3" />
                            <span>{{ __('...more') }}</span>
                        </button>
                    </p>
                @endif
            </div>

            {{-- Action button (owner: Edit,
                 non-owner: Follow). On MOBILE
                 the group is its own row at the
                 bottom of the hero -- pinned
                 buttons overflowed the name and
                 stats once "Add event" and
                 "Write article" joined. From `sm:`
                 up it pins to the top-right of
                 the hero again. Solid white
                 background for contrast. For
                 owners we also show a "Write
                 article" button next to "Edit
                 profile" so the create flow is
                 discoverable without having to
                 manually type `/articles/new` in
                 the URL. --}}
            <div class="w-full basis-full flex flex-wrap items-center justify-end gap-2 sm:absolute sm:right-6 sm:top-6 sm:w-auto sm:basis-auto">
                @auth
                    @if ($isManager)
                        @if ($canManageContent)
                        <button
                            type="button"
                            wire:click="openEventModal"
                            class="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 text-sm font-medium text-zinc-900 shadow hover:bg-zinc-100"
                            data-test="profile-add-event-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" />
                                <path d="M16 2v4M8 2v4M3 10h18" />
                            </svg>
                            <span>{{ __('Add event') }}</span>
                        </button>
                        <a
                            href="{{ route('articles.create') }}"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-write-article-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span>{{ __('Write article') }}</span>
                        </a>
                        @endif
                        @if ($canEditProfile)
                        <button
                            type="button"
                            wire:click="openEditProfileModal"
                            class="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 text-sm font-medium text-zinc-900 shadow hover:bg-zinc-100"
                            data-test="profile-edit-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20h9" />
                                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
                            </svg>
                            <span>{{ __('Edit profile') }}</span>
                        </button>
                        @endif
                    @else
                        <button
                            type="button"
                            wire:click="toggleFollow"
                            class="inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium shadow {{ $this->isFollowing ? 'bg-white/20 text-white ring-1 ring-white/40 hover:bg-white/30' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                            data-test="profile-follow-button"
                        >
                            @if ($this->isFollowing)
                                <flux:icon.check class="h-4 w-4" />
                            @else
                                <flux:icon.plus class="h-4 w-4" />
                            @endif
                            <span>{{ $this->isFollowing ? __('Following') : __('Follow') }}</span>
                        </button>
                        <a
                            href="{{ route('messages.create', ['to' => $persona->owner()?->username]) }}"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 rounded-full bg-white/20 px-4 py-1.5 text-sm font-medium text-white shadow ring-1 ring-white/40 backdrop-blur hover:bg-white/30"
                            data-test="profile-message-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M8 10.5h8M8 14h5" />
                                <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z" />
                            </svg>
                            <span>{{ __('Message') }}</span>
                        </a>
                    @endif
                @endauth
            </div>

            {{-- The profile's own track search. Rendered for BOTH
                 heroes (they are always in the markup and only one
                 is visible at a time); on a phone it is its own
                 full-width row at the bottom of the hero, from `sm:`
                 up a fixed field pinned to the right edge. --}}
            <x-profile-track-search
                variant="banner"
                :search="trim($trackSearch)"
                :name="$persona->name"
            />
        </header>
    </div>

    {{-- 1b. No-banner hero. The original stacked
              layout: avatar on the left, name /
              username / location / bio / stats on
              the right, side by side on desktop and
              stacked on mobile. The action button
              goes next to the name (not the avatar)
              so the layout mirrors the banner case
              as closely as possible.

              Wrapped in x-show so it stays
              hidden when the user is previewing
              a fresh crop -- the banner-overlay
              hero takes over in that case. --}}
        <header
            x-show="!@js((bool) $persona->banner_path) && !previewBannerUrl"
            x-cloak
            class="flex flex-col items-center gap-4 sm:flex-row sm:items-start sm:gap-6"
            data-test="profile-header"
            data-stacked-hero="1"
        >
            <div
                class="shrink-0"
                data-test="profile-avatar"
            >
                @if ($persona->avatar_path)
                    <img
                        x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()))"
                        alt="{{ $persona->name }}'s avatar"
                        class="h-24 w-24 rounded-full object-cover shadow sm:h-48 sm:w-48"
                    />
                @else
                    {{-- No saved avatar, but the
                         user might be previewing
                         a fresh crop. Show the
                         preview if available,
                         otherwise fall back to
                         the initials placeholder. --}}
                    <img
                        x-show="previewAvatarUrl"
                        x-cloak
                        x-bind:src="previewAvatarUrl"
                        alt="{{ $persona->name }}'s avatar"
                        class="h-24 w-24 rounded-full object-cover shadow sm:h-48 sm:w-48"
                    />
                    <div
                        x-show="!previewAvatarUrl"
                        class="flex h-24 w-24 items-center justify-center rounded-full bg-rose-500 text-2xl font-semibold text-white shadow sm:h-48 sm:w-48 sm:text-4xl"
                    >
                        {{ $persona->initials() }}
                    </div>
                @endif
            </div>

            <div class="min-w-0 flex-1 text-center sm:text-left">
                <div class="flex flex-col items-center gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <h1
                            class="truncate text-2xl font-semibold text-zinc-900 sm:text-3xl dark:text-zinc-100"
                            data-test="profile-name"
                        >
                            {{ $persona->name }}
                        </h1>
                        <p
                            class="mt-0.5 text-sm text-zinc-500 sm:text-base dark:text-zinc-400"
                            data-test="profile-username"
                        >
                        </p>
                        @if ($persona->type === \App\Enums\PersonaType::Artist)
                            <span
                                class="mt-1 inline-flex w-fit items-center rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold uppercase tracking-wide text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                                data-test="profile-artist-badge"
                            >
                                {{ __('Artist') }}
                            </span>
                        @endif
                        @if ($persona->location)
                            <p
                                class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                                data-test="profile-location"
                            >
                                {{ $persona->location }}
                            </p>
                        @endif
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center justify-center gap-2 sm:justify-end">
                        @auth
                            @if ($isManager)
                                @if ($canManageContent)
                                <button
                                    type="button"
                                    wire:click="openEventModal"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-4 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                    data-test="profile-add-event-button"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="18" rx="2" />
                                        <path d="M16 2v4M8 2v4M3 10h18" />
                                    </svg>
                                    <span>{{ __('Add event') }}</span>
                                </button>
                                <a
                                    href="{{ route('articles.create') }}"
                                    wire:navigate
                                    class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                                    data-test="profile-write-article-button"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 5v14M5 12h14" />
                                    </svg>
                                    <span>{{ __('Write article') }}</span>
                                </a>
                                @endif
                                @if ($canEditProfile)
                                <button
                                    type="button"
                                    wire:click="openEditProfileModal"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-4 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                    data-test="profile-edit-button"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 20h9" />
                                        <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
                                    </svg>
                                    <span>{{ __('Edit profile') }}</span>
                                </button>
                                @endif
                            @else
                                <button
                                    type="button"
                                    wire:click="toggleFollow"
                                    class="inline-flex items-center gap-1.5 rounded-md px-4 py-1.5 text-sm font-medium {{ $this->isFollowing ? 'border border-zinc-200 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                                    data-test="profile-follow-button"
                                >
                                    @if ($this->isFollowing)
                                        <flux:icon.check class="h-4 w-4" />
                                    @else
                                        <flux:icon.plus class="h-4 w-4" />
                                    @endif
                                    <span>{{ $this->isFollowing ? __('Following') : __('Follow') }}</span>
                                </button>
                                <a
                                    href="{{ route('messages.create', ['to' => $persona->owner()?->username]) }}"
                                    wire:navigate
                                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-4 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                    data-test="profile-message-button"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M8 10.5h8M8 14h5" />
                                        <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z" />
                                    </svg>
                                    <span>{{ __('Message') }}</span>
                                </a>
                            @endif
                        @endauth
                    </div>
                </div>

                <dl
                    class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm sm:mt-6"
                    data-test="profile-stats"
                >
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
                        <dd
                            class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                            data-test="profile-tracks-count"
                        >{{ $persona->tracks_count }}</dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Followers') }}</dt>
                        <dd
                            class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                            data-test="profile-followers-count"
                        >{{ $persona->followers_count }}</dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Following') }}</dt>
                        <dd
                            class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                            data-test="profile-following-count"
                        >{{ $persona->following_count }}</dd>
                    </div>
                </dl>

                @if ($persona->bio)
                    {{-- Same one-sentence description for the
                         stacked hero -- zinc/rose palette instead
                         of the banner's white. --}}
                    <p
                        class="mt-4 max-w-2xl text-sm text-zinc-700 dark:text-zinc-200"
                        data-test="profile-header-description"
                    >{{ $persona->bioExcerpt() }}
                        <button
                            type="button"
                            x-on:click="$dispatch('modal-show', { name: 'profile-about' })"
                            class="inline-flex items-center gap-0.5 whitespace-nowrap align-baseline font-semibold text-rose-600 hover:underline dark:text-rose-400"
                            data-test="profile-header-more"
                        >
                            <flux:icon.chevron-down class="h-3 w-3" />
                            <span>{{ __('...more') }}</span>
                        </button>
                    </p>
                @endif
            </div>

            {{-- The search box, stacked-hero palette. Full width
                 below the hero rows on a phone; from `sm:` up a
                 fixed field pushed to the right edge by
                 `sm:ml-auto`. --}}
            <x-profile-track-search
                variant="stacked"
                :search="trim($trackSearch)"
                :name="$persona->name"
            />
        </header>

    {{-- The standalone bio block is GONE: the
         description now lives IN the header (clamped
         to two lines, YouTube-style) and the About
         modal below carries the full text. --}}

    {{-- 3. Tab bar. The list of tab defs comes from
         the component (`$tabs` view-data); the URL
         helper builds each link. The active tab gets
         `aria-current="page"` + a rose-500 bottom
         border, matching the SoundCloud visual
         contract.

         The `<nav>` is `overflow-x-auto` on mobile so
         the six tabs can scroll horizontally rather
         than squishing. On `sm:` and up the nav
         expands to fit the full row. `flex-shrink-0`
         on each link keeps the tab labels from
         truncating on narrow viewports. --}}
    @if (count($tabs) === 0)
        {{-- Every section is switched off: there is no tab bar
             and no content below it. --}}
        <p
            class="py-10 text-center text-sm text-zinc-500 dark:text-zinc-400"
            data-test="profile-no-sections"
        >
            {{ __('This profile does not show any sections.') }}
        </p>
    @endif

    <nav
        class="-mx-4 overflow-x-auto border-b border-zinc-200 sm:mx-0 dark:border-zinc-700 @if(count($tabs) === 0) hidden @endif"
        aria-label="{{ __('Profile sections') }}"
        data-test="profile-tabs"
    >
        <ul class="flex min-w-max items-center gap-1 px-4 sm:min-w-0 sm:px-0">
            @foreach ($tabs as $key => $def)
                @php
                    $href = $def['url'] === null
                        ? route('persona.show', ['persona' => $persona])
                        : route('persona.show', ['persona' => $persona, 'tab' => $def['url']]);
                    $isActive = $key === 'all'
                        ? $this->activeTab === null
                        : $this->activeTab === $def['slug'];
                @endphp
                <li class="shrink-0">
                    <a
                        href="{{ $href }}"
                        wire:navigate
                        rel="nofollow"
                        @class([
                            'inline-flex items-center border-b-2 px-3 py-2.5 text-sm font-medium transition',
                            'border-rose-500 text-rose-600 dark:text-rose-400' => $isActive,
                            'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-900 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-100' => ! $isActive,
                        ])
                        @if ($isActive) aria-current="page" @endif
                        data-test="profile-tab"
                        data-tab="{{ $key }}"
                    >
                        {{ __($def['label']) }}
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    {{-- 4. Tab content. The component's
         `tabContent` computed returns either a
         paginator (track-shaped tabs) or a Collection
         (playlists, albums, events). The render
         branches below narrow on the runtime type. --}}
    <section data-test="profile-tab-content" data-tab="{{ $this->activeTab ?? 'all' }}">
      @if (count($tabs) > 0)
        @if ($this->activeTab === 'albums')
            {{-- Albums. The user's releases: a fixed
                 tracklist with a cover and a release
                 date. An album is a playlist row with
                 the `is_album` flag, so it carries the
                 same tracks and the same visibility. --}}
            @php $albums = $this->tabContent; @endphp
            @if ($albums->isEmpty() && $canManageContent)
                {{-- An owner with no albums sees ONLY the create
                     button -- no "you haven't released anything"
                     text. Right-aligned, exactly where the "New
                     album" button of a filled list sits. --}}
                <div class="flex justify-end" data-test="profile-albums-empty">
                    <button
                        type="button"
                        wire:click="openPlaylistModal(true)"
                        class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                        data-test="profile-albums-empty-add"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span>{{ __('New album') }}</span>
                    </button>
                </div>
            @elseif ($albums->isEmpty())
                {{-- A visitor has no create button, so the tab says
                     (quietly) why the list is empty. --}}
                <div
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700"
                    data-test="profile-albums-empty"
                >
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('No public albums yet.') }}
                    </p>
                </div>
            @else
                {{-- The "New album" button sits right above the
                     list, so a manager never has to hunt for it. --}}
                @if ($canManageContent)
                    <div class="mb-3 flex justify-end">
                        <button
                            type="button"
                            wire:click="openPlaylistModal(true)"
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-albums-add-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span>{{ __('New album') }}</span>
                        </button>
                    </div>
                @endif

                <ul
                    class="space-y-2"
                    data-test="profile-albums"
                >
                    @foreach ($albums as $album)
                        <x-profile-playlist-row
                            :playlist="$album"
                            :url="route('albums.show', ['persona' => $album->persona->slug, 'playlist' => $album->slug])"
                            :edit-url="$canManageContent ? route('albums.edit', ['persona' => $album->persona->slug, 'playlist' => $album->slug]) : null"
                            noun="album"
                            test-prefix="profile-album"
                        />
                    @endforeach
                </ul>
            @endif
        @elseif ($this->activeTab === 'sets')
            {{-- Playlists. Plain collection, no
                 pagination -- users have a small
                 number of playlists and SoundCloud's
                 profile renders them all in one
                 column. Each card is a link to the
                 playlist show page. --}}
            @php $playlists = $this->tabContent; @endphp
            @if ($playlists->isEmpty() && $canManageContent)
                {{-- An owner with no playlists sees ONLY the create
                     button -- no "you haven't created anything"
                     text. Right-aligned, exactly where the "New
                     playlist" button of a filled list sits. --}}
                <div class="flex justify-end" data-test="profile-playlists-empty">
                    <button
                        type="button"
                        wire:click="openPlaylistModal"
                        class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                        data-test="profile-playlists-empty-add"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span>{{ __('New playlist') }}</span>
                    </button>
                </div>
            @elseif ($playlists->isEmpty())
                {{-- A visitor has no create button, so the tab says
                     (quietly) why the list is empty. --}}
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="profile-playlists-empty"
                >
                    {{ __('No public playlists yet.') }}
                </p>
            @else
                {{-- The "New playlist" button sits right above the
                     list, so a manager never has to hunt for it. --}}
                @if ($canManageContent)
                    <div class="mb-3 flex justify-end">
                        <button
                            type="button"
                            wire:click="openPlaylistModal"
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-playlists-add-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span>{{ __('New playlist') }}</span>
                        </button>
                    </div>
                @endif

                <ul
                    class="space-y-2"
                    data-test="profile-playlists"
                >
                    @foreach ($playlists as $playlist)
                        <x-profile-playlist-row
                            :playlist="$playlist"
                            :url="route('playlists.show', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug])"
                            :edit-url="$canManageContent ? route('playlists.edit', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug]) : null"
                            noun="playlist"
                            test-prefix="profile-playlist"
                        />
                    @endforeach
                </ul>
            @endif
        @elseif ($this->activeTab === 'articles')
            {{-- Articles. The list merges the user's
                 authored articles with the ones they
                 reposted; the component carries its own
                 filter pills (all / originals /
                 reposts) and its pagination. It is
                 mounted INSIDE the profile, so the
                 articles read as a tab of the profile
                 rather than a separate page. --}}
            <livewire:articles.index
                :persona="$persona"
                :show-header="false"
            />
        @elseif ($this->activeTab === 'services')
            {{-- Services. What this persona OFFERS:
                 mixing, mastering, session playing,
                 artwork. A manager also sees the
                 drafts and gets the "Add service"
                 button. Mounted INSIDE the profile,
                 like the articles tab.

                 When the URL names a SERVICE
                 (`/p/{slug}/services/{service}`),
                 this tab shows the service's read
                 view instead of the listing -- the
                 header and the tab bar above are
                 the profile's own, so the page
                 reads as a services-tab page with
                 one service open. --}}
            @if ($this->service !== null)
                @include('livewire.services.show', ['service' => $this->service])
            @else
                <livewire:services.persona-index
                    :persona="$persona"
                    :show-header="false"
                />
            @endif
        @elseif ($this->activeTab === 'events')
            {{-- Events. The artist's calendar: the
                 upcoming shows first, then the archive
                 of the ones that already happened. The
                 list is a plain collection -- an artist
                 announces a handful of dates, not
                 hundreds. --}}
            @php
                $events = $this->tabContent;
                $upcoming = $events->filter(fn ($event) => ! $event->isPast())->values();
                $past = $events->filter(fn ($event) => $event->isPast())->reverse()->values();
            @endphp
            @if ($events->isEmpty())
                <div
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700"
                    data-test="profile-events-empty"
                >
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $canManageContent ? __('No events yet.') : __('No events announced yet.') }}
                    </p>
                    @if ($canManageContent)
                        {{-- A real button, not a text link: the empty
                             state is the one place an owner who has
                             never announced a date looks first. --}}
                        <button
                            type="button"
                            wire:click="openEventModal"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-events-empty-add"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" />
                                <path d="M16 2v4M8 2v4M3 10h18" />
                            </svg>
                            <span>{{ __('Add event') }}</span>
                        </button>
                    @endif
                </div>
            @else
                {{-- The "Add event" button sits right above the
                     list, so a manager never has to hunt for it in
                     the hero. --}}
                @if ($canManageContent)
                    <div class="mb-3 flex justify-end">
                        <button
                            type="button"
                            wire:click="openEventModal"
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-events-add-button"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" />
                                <path d="M16 2v4M8 2v4M3 10h18" />
                            </svg>
                            <span>{{ __('Add event') }}</span>
                        </button>
                    </div>
                @endif

                @if ($upcoming->isNotEmpty())
                    <div class="space-y-2" data-test="profile-events-upcoming">
                        @foreach ($upcoming as $event)
                            <div
                                class="flex items-start justify-between gap-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700"
                                data-test="profile-event-row"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium" data-test="profile-event-title">{{ $event->title }}</p>
                                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="profile-event-date">
                                        {{ $event->startsAtLabel() }}
                                    </p>
                                    @if ($event->locationLabel() !== '')
                                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="profile-event-location">
                                            {{ $event->locationLabel() }}
                                        </p>
                                    @endif
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center justify-end gap-1">
                                    @if ($event->ticket_url)
                                        <a
                                            href="{{ $event->ticket_url }}"
                                            target="_blank"
                                            rel="noopener noreferrer nofollow"
                                            class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 px-3 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                            data-test="profile-event-tickets"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M2 9V7a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v2a3 3 0 0 0 0 6v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-2a3 3 0 0 0 0-6Z" />
                                            </svg>
                                            <span>{{ __('Tickets') }}</span>
                                        </a>
                                    @endif
                                    @foreach ($event->extraLinkRows() as $link)
                                        <x-event-link :label="$link['label']" :url="$link['url']" />
                                    @endforeach
                                    @if ($canManageContent)
                                        {{-- Edit. Manager-only: it opens the
                                             same modal, pre-filled with the
                                             event's current values. --}}
                                        <button
                                            type="button"
                                            wire:click="openEditEventModal({{ $event->id }})"
                                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                            aria-label="{{ __('Edit :title', ['title' => $event->title]) }}"
                                            title="{{ __('Edit') }}"
                                            data-test="profile-event-edit"
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.013 1.427a1.75 1.75 0 0 1 2.474 0l1.086 1.086a1.75 1.75 0 0 1 0 2.474l-8.61 8.61c-.21.21-.47.364-.756.445l-3.251.93a.75.75 0 0 1-.927-.928l.929-3.25c.081-.286.235-.547.445-.758l8.61-8.611Zm.176 4.236L2.677 14.17l-.92.331.331-.92 8.51-8.51-.41-.408Z"/></svg>
                                            <span>{{ __('Edit') }}</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($past->isNotEmpty())
                    <h3 class="mt-6 text-sm font-medium text-zinc-500 dark:text-zinc-400" data-test="profile-events-past-heading">
                        {{ __('Past events') }}
                    </h3>
                    <div class="mt-2 space-y-2" data-test="profile-events-past">
                        @foreach ($past as $event)
                            <div
                                class="flex items-start justify-between gap-3 rounded-md border border-zinc-200 p-3 opacity-70 dark:border-zinc-700"
                                data-test="profile-event-row"
                                data-past="1"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium" data-test="profile-event-title">{{ $event->title }}</p>
                                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="profile-event-date">
                                        {{ $event->startsAtLabel() }}
                                    </p>
                                    @if ($event->locationLabel() !== '')
                                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" data-test="profile-event-location">
                                            {{ $event->locationLabel() }}
                                        </p>
                                    @endif
                                    @if ($event->extraLinkRows() !== [])
                                        <div class="mt-2 flex flex-wrap items-center gap-1">
                                            @foreach ($event->extraLinkRows() as $link)
                                                <x-event-link :label="$link['label']" :url="$link['url']" />
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                @if ($canManageContent)
                                    <button
                                        type="button"
                                        wire:click="openEditEventModal({{ $event->id }})"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
                                        aria-label="{{ __('Edit :title', ['title' => $event->title]) }}"
                                        title="{{ __('Edit') }}"
                                        data-test="profile-event-edit"
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11.013 1.427a1.75 1.75 0 0 1 2.474 0l1.086 1.086a1.75 1.75 0 0 1 0 2.474l-8.61 8.61c-.21.21-.47.364-.756.445l-3.251.93a.75.75 0 0 1-.927-.928l.929-3.25c.081-.286.235-.547.445-.758l8.61-8.611Zm.176 4.236L2.677 14.17l-.92.331.331-.92 8.51-8.51-.41-.408Z"/></svg>
                                        <span>{{ __('Edit') }}</span>
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        @elseif ($this->activeTab === 'reposts')
            {{-- Reposts. The paginator items are Repost
                 models; pass `$repost->track` to the
                 SoundCloud card (the card expects a
                 Track, not a Repost). The tab is empty
                 if the user has never reposted anything
                 (or all of their reposts point at
                 private tracks they can't see). --}}
            @php $paginator = $this->tabContent; @endphp
            @if ($paginator->isEmpty())
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="profile-reposts-empty"
                >
                    {{ __('No reposts yet.') }}
                </p>
            @else
                <div
                    class="space-y-2"
                    data-test="profile-reposts"
                >
                    @foreach ($paginator as $repost)
                        {{-- The track can be missing (it was deleted, or
                             it is still being processed and the
                             `processed` scope hides it). The query
                             already filters those out, but the card
                             reads `$track->id` -- so skip the row
                             instead of crashing the whole tab. --}}
                        @if ($repost->track)
                            <x-track-card-soundcloud :track="$repost->track" :show-uploader="true" />
                        @endif
                    @endforeach
                </div>
                <div class="mt-4">
                    {{ $paginator->links() }}
                </div>
            @endif
        @else
            {{-- Default ("All" / "Popular tracks" /
                 "Tracks"). The component returns a
                 track-shaped paginator for all
                 three. The track cards use the
                 SoundCloud-style layout (`<x-track-card-soundcloud>`)
                 with `show-uploader="false"` because
                 the user is already on the profile
                 page -- rendering the uploader name
                 would be redundant and would crowd
                 the title row. --}}
            @php $paginator = $this->tabContent; @endphp
            @if ($paginator->isEmpty() && trim($trackSearch) !== '')
                {{-- A search that matches nothing says so -- for
                     the owner too. The button-only empty state is
                     for a list that is genuinely empty; "Upload
                     track" alone under a box that found nothing
                     would read as if the upload button were the
                     search's answer. --}}
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="profile-tracks-search-empty"
                >
                    {{ __('No tracks match ":term".', ['term' => trim($trackSearch)]) }}
                </p>
            @elseif ($paginator->isEmpty())
                @if ($canManageContent)
                    {{-- An owner with no tracks sees ONLY the upload
                         button -- no "you haven't uploaded anything"
                         text. Right-aligned, exactly where the button
                         of a filled list sits. --}}
                    <div class="flex justify-end" data-test="profile-tracks-empty">
                        <a
                            href="{{ route('tracks.upload') }}"
                            wire:navigate
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="profile-tracks-empty-add"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span>{{ __('Upload track') }}</span>
                        </a>
                    </div>
                @else
                    <p
                        class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                        data-test="profile-tracks-empty"
                    >
                        {{ __('No public tracks yet.') }}
                    </p>
                @endif
            @else
                <div
                    class="space-y-2"
                    data-test="profile-tracks-grid"
                >
                    @foreach ($paginator as $track)
                        <x-track-card-soundcloud :track="$track" :show-uploader="false" />
                    @endforeach
                </div>
                <div class="mt-4">
                    {{ $paginator->links() }}
                </div>
            @endif
        @endif
      @endif
    </section>

    {{-- Edit profile modal. Manager-only -- the
         `@if ($canEditProfile)` guard means the modal
         doesn't even mount for non-owners, so the
         Flux modal markup doesn't leak into the
         public profile view. The form is the same
         shape as the settings-page profile form
         (display name + link + type + bio + location +
         avatar + banner) and is dispatched to the same
         `UpdatePersona` action. `wire:submit.prevent="saveProfileEdit"`
         runs the validation rules declared on the
         component (`profileEditRules()`) and either
         flashes a success state (the modal closes,
         the header re-renders with the new values)
         or surfaces a validation error in the
         per-field `<flux:error>` slots. --}}
    @if ($canEditProfile)
        <flux:modal
            wire:model="showEditProfileModal"
            focusable
            class="max-w-2xl"
            data-test="profile-edit-modal"
        >
            <form wire:submit.prevent="saveProfileEdit" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Edit profile') }}</flux:heading>
                    <flux:subheading>{{ __('Update the public identity: name, link, bio, location, profile image, and banner.') }}</flux:subheading>
                </div>

                <flux:field>
                    <flux:label>{{ __('Display name') }}</flux:label>
                    <flux:input
                        wire:model="editName"
                        required
                        maxlength="255"
                        data-test="profile-edit-name"
                    />
                    <flux:error name="editName" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Profile link') }}</flux:label>
                    <flux:input
                        wire:model="editSlug"
                        required
                        maxlength="120"
                        data-test="profile-edit-slug"
                    />
                    <flux:description>{{ __('The /p/ address of this identity. Lowercase letters, numbers and dashes.') }}</flux:description>
                    <flux:error name="editSlug" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Type') }}</flux:label>
                    <flux:select
                        wire:model="editType"
                        data-test="profile-edit-type"
                    >
                        @foreach (\App\Enums\PersonaType::cases() as $typeOption)
                            <option value="{{ $typeOption->value }}">{{ $typeOption->label() }}</option>
                        @endforeach
                    </flux:select>
                    <flux:error name="editType" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Bio') }}</flux:label>
                    <flux:textarea
                        wire:model="editBio"
                        maxlength="2000"
                        data-test="profile-edit-bio"
                    />
                    <flux:description>{{ __('Optional. Up to 2000 characters.') }}</flux:description>
                    <flux:error name="editBio" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Location') }}</flux:label>
                    <flux:input
                        wire:model="editLocation"
                        maxlength="120"
                        :placeholder="__('e.g. Brooklyn, NY')"
                        data-test="profile-edit-location"
                    />
                    <flux:description>{{ __('Optional. Up to 120 characters.') }}</flux:description>
                    <flux:error name="editLocation" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Profile image') }}</flux:label>
                    @if ($persona->avatar_path)
                        <div class="mb-2 flex items-center gap-3" data-test="profile-edit-current-avatar">
                            <img
                                x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($persona->avatar_path, $persona->avatarVersion()))"
                                alt="{{ $persona->name }}"
                                class="h-16 w-16 shrink-0 rounded-full object-cover"
                            />
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                <span x-show="!previewAvatarUrl">{{ __('Replaces the current profile image.') }}</span>
                                <span x-show="previewAvatarUrl" x-cloak class="font-medium text-rose-600 dark:text-rose-400">{{ __('This is what your new profile image will look like. Click "Save changes" to apply.') }}</span>
                            </span>
                        </div>
                    @endif
                    {{-- Avatar cropper. The hidden
                         file input is NOT bound to
                         wire:model -- the cropper
                         reads it manually and uploads
                         the cropped Blob via
                         $wire.upload. The matching
                         `editAvatar` Livewire property
                         receives the temp file path
                         after the user clicks "Use
                         this crop". --}}
                    <x-image-cropper
                        property="editAvatar"
                        :viewportWidth="(int) config('media.avatar.viewport_width')"
                        :viewportHeight="(int) config('media.avatar.viewport_height')"
                        :boundaryWidth="(int) config('media.avatar.boundary_width')"
                        :boundaryHeight="(int) config('media.avatar.boundary_height')"
                        :outputSize="(int) config('media.avatar.output_size')"
                        :outputQuality="(float) config('media.avatar.output_quality') / 100"
                        :label="__('Profile image')"
                    />
                    <flux:description>
                        {{ __('Square crop. JPEG or PNG, up to :size. The image is centered and resized to :w×:h on upload.', [
                            'size' => \App\Support\HumanFileSize::forHumans((int) config('media.avatar.max_bytes')),
                            'w' => config('media.avatar.output_width'),
                            'h' => config('media.avatar.output_height'),
                        ]) }}
                    </flux:description>
                    <flux:error name="editAvatar" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Banner image') }}</flux:label>
                    @if ($persona->banner_path)
                        <div class="mb-2 flex items-center gap-3" data-test="profile-edit-current-banner">
                            <img
                                x-bind:src="previewBannerUrl || @js($persona->banner_path ? \App\Support\StorageUrl::public($persona->banner_path, $persona->bannerVersion()) : '')"
                                alt="{{ $persona->name }}'s banner"
                                class="h-12 w-full max-w-xs shrink-0 rounded object-cover"
                            />
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    wire:model="removeBanner"
                                    class="rounded"
                                    data-test="profile-edit-remove-banner"
                                />
                                <span>{{ __('Remove current banner') }}</span>
                            </label>
                        </div>
                    @endif
                    {{-- Banner cropper. Same pattern
                         as the avatar cropper but with
                         a 6:1 aspect ratio to match
                         the hero shape. --}}
                    <x-image-cropper
                        property="editBanner"
                        :viewportWidth="(int) config('media.banner.viewport_width')"
                        :viewportHeight="(int) config('media.banner.viewport_height')"
                        :boundaryWidth="(int) config('media.banner.boundary_width')"
                        :boundaryHeight="(int) config('media.banner.boundary_height')"
                        :outputSize="(int) config('media.banner.output_size')"
                        :outputQuality="(float) config('media.banner.output_quality') / 100"
                        :label="__('Banner image')"
                    />
                    <flux:description>
                        {{ __('6:1 crop. JPEG or PNG, up to :size. The image is centered and resized to :w×:h on upload.', [
                            'size' => \App\Support\HumanFileSize::forHumans((int) config('media.banner.max_bytes')),
                            'w' => config('media.banner.output_width'),
                            'h' => config('media.banner.output_height'),
                        ]) }}
                    </flux:description>
                    <flux:error name="editBanner" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:button icon="x-mark"
                        variant="filled"
                        type="button"
                        wire:click="closeEditProfileModal"
                        data-test="profile-edit-cancel"
                    >
                        {{ __('Cancel') }}
                    </flux:button>
                    <flux:button icon="check"
                        variant="primary"
                        type="submit"
                        data-test="profile-edit-save"
                        wire:loading.attr="disabled"
                        wire:target="saveProfileEdit"
                    >
                        <span wire:loading.remove wire:target="saveProfileEdit">{{ __('Save changes') }}</span>
                        <span wire:loading wire:target="saveProfileEdit">{{ __('Saving…') }}</span>
                    </flux:button>
                </div>
            </form>
        </flux:modal>

        {{-- Create a playlist or an album. The profile's
             "Playlists" and "Albums" tabs create their rows
             here -- no separate page, no redirect. The row is
             written by the `CreatePlaylist` action; the release
             date only exists for an album. --}}
        {{-- The create modal. It is the SHARED playlist editor
             modal (`<x-playlist-editor-modal>`) -- the same modal
             the playlist's own page opens to edit it -- so the
             two can never drift apart: the same three tabs
             (Basic info / Tracks / Metadata), the same cover
             cropper, the same privacy radios and the same
             release date field an album has.

             The owner picks the tracks in the "Tracks" tab
             (search, add, drag to reorder) and they go into the
             playlist in that order when it is saved. --}}
        <x-playlist-editor-modal
            :noun="$creatingAlbum ? 'album' : 'playlist'"
            :heading="$creatingAlbum ? __('New album') : __('New playlist')"
            :isAlbum="$creatingAlbum"
            :existing="false"
            modalModel="showPlaylistModal"
            modalName="create-playlist"
            saveMethod="savePlaylist"
            cancelMethod="closePlaylistModal"
            :saveLabel="$creatingAlbum ? __('Create album') : __('Create playlist')"
            :permalink="$this->playlistPermalinkPreview()"
            permalinkPreview
            :permalinkBase="'/p/'.$persona->slug.($creatingAlbum ? '/album' : '/playlist')"
            :permalinkNote="__('This is the permalink the :noun will get. The slug may get a suffix when it is already taken.', ['noun' => $creatingAlbum ? 'album' : 'playlist'])"
            :copyPermalink="false"
            :editOrder="$this->playlistPickedTracks->pluck('id')->values()->all()"
            testPrefix="profile-playlist"
            :metadata="[
                ['key' => 'tracks', 'label' => __('Tracks'), 'value' => $this->playlistPickedTracks->count()],
                ['key' => 'visibility', 'label' => __('Visibility'), 'value' => $playlistIsPublic ? __('Public') : __('Private')],
            ] + ($creatingAlbum ? [['key' => 'release', 'label' => __('Release date'), 'value' => $playlistReleaseDate !== '' ? $playlistReleaseDate : '—']] : [])"
        >
            <x-slot:tracks>
                <div
                    class="space-y-4"
                    x-data="playlistPicker({
                        order: @js($this->playlistPickedTracks->pluck('id')->values()->all()),
                    })"
                    x-on:playlist-order-saved.window="order = $event.detail.order"
                >
                    {{-- The search. Only PUBLIC tracks can go into
                         a playlist. The picker is the SHARED
                         component (`<x-playlist-track-picker>`), so
                         the album page's edit modal offers the same
                         search with the same look. --}}
                    <x-playlist-track-picker
                        :search="$playlistTrackSearch"
                        search-property="playlistTrackSearch"
                        :results="$this->playlistTrackResults"
                        add-method="addPlaylistTrack"
                        test-prefix="profile-playlist-track"
                    />

                    {{-- The picked tracks. The list is written by the
                         server -- the drag & drop sends the whole
                         new order back and the server re-renders
                         it. --}}
                    @if ($this->playlistPickedTracks->isNotEmpty())
                        <div class="space-y-1.5">
                            <p class="text-sm font-medium">{{ __('In this :noun', ['noun' => $creatingAlbum ? 'album' : 'playlist']) }}</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ __('Drag a track to reorder it.') }}
                            </p>

                            <ul
                                class="divide-y divide-zinc-100 rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
                                data-test="profile-playlist-track-list"
                            >
                                @foreach ($this->playlistPickedTracks as $picked)
                                    <li
                                        draggable="true"
                                        x-on:dragstart="dragging = {{ $picked->id }}"
                                        x-on:dragend="dragging = null"
                                        x-on:dragover.prevent
                                        x-on:drop.prevent="drop({{ $picked->id }})"
                                        x-bind:class="dragging === {{ $picked->id }} ? 'opacity-40' : ''"
                                        class="flex cursor-grab items-center gap-3 bg-white px-3 py-2 active:cursor-grabbing dark:bg-zinc-900"
                                        data-test="profile-playlist-track-item"
                                    >
                                        <span class="text-zinc-300 dark:text-zinc-600" aria-hidden="true">
                                            <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor"><path d="M2 4.5a.75.75 0 0 1 .75-.75h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 4.5Zm0 3.5a.75.75 0 0 1 .75-.75h10.5a.75.75 0 0 1 0 1.5H2.75A.75.75 0 0 1 2 8Zm.75 2.75a.75.75 0 0 0 0 1.5H2.75a.75.75 0 0 0 0-1.5Z"/></svg>
                                        </span>

                                        <span class="w-5 shrink-0 text-right text-xs tabular-nums text-zinc-400">
                                            {{ $loop->iteration }}
                                        </span>

                                        @if ($picked->cover_url)
                                            <img
                                                src="{{ $picked->cover_url }}"
                                                alt=""
                                                class="h-8 w-8 shrink-0 rounded object-cover"
                                            >
                                        @endif

                                        <div class="min-w-0 flex-1 truncate text-sm">
                                            <span class="font-medium">{{ $picked->title }}</span>
                                            <span class="px-1 text-zinc-300 dark:text-zinc-600" aria-hidden="true">·</span>
                                            <span class="text-zinc-500 dark:text-zinc-400">{{ $picked->displayArtist() }}</span>
                                        </div>

                                        <button
                                            type="button"
                                            wire:click="removePlaylistTrack({{ $picked->id }})"
                                            class="shrink-0 rounded p-1 text-zinc-400 transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40 dark:hover:text-rose-400"
                                            aria-label="{{ __('Remove track from :noun', ['noun' => $creatingAlbum ? 'album' : 'playlist']) }}"
                                            title="{{ __('Remove from :noun', ['noun' => $creatingAlbum ? 'album' : 'playlist']) }}"
                                            data-test="profile-playlist-track-remove"
                                        >
                                            <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M6.94 8l-4.47 4.47 1.06 1.06L8 9.06l4.47 4.47 1.06-1.06L9.06 8l4.47-4.47-1.06-1.06L8 6.94 3.53 2.47 2.47 3.53 6.94 8z"/></svg>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <p class="text-sm text-zinc-500 dark:text-zinc-400" data-test="profile-playlist-track-empty">
                            {{ __('No tracks yet. Search above to add the first one.') }}
                        </p>
                    @endif
                </div>
            </x-slot:tracks>
        </x-playlist-editor-modal>

        {{-- Add event. An artist announces their
             dates from their own profile. The row is
             written by the `CreateEvent` action; the
             dates are `datetime-local` values, so they
             arrive as "Y-m-d\TH:i".

             `scroll="body"` is what keeps the FORM from
             scrolling inside the panel: the panel grows
             with its content and the full-screen overlay
             behind it scrolls instead. Without it the
             native <dialog> caps itself at the height of
             the viewport and the fields scroll INSIDE
             the modal. --}}
        <flux:modal
            wire:model="showEventModal"
            focusable
            scroll="body"
            class="max-w-2xl"
            data-test="profile-event-modal"
        >
            <form wire:submit.prevent="saveEvent" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $editingEventId ? __('Edit event') : __('Add event') }}</flux:heading>
                    <flux:subheading>
                        {{ $editingEventId
                            ? __('Change the details of this event.')
                            : __('Announce a show, a gig or a release party.') }}
                    </flux:subheading>
                </div>

                <flux:field>
                    <flux:label>{{ __('Event name') }} <span class="text-rose-500">*</span></flux:label>
                    <flux:input
                        wire:model="eventTitle"
                        required
                        maxlength="255"
                        :placeholder="__('e.g. Midnight Drive Tour')"
                        data-test="profile-event-title-input"
                    />
                    <flux:error name="eventTitle" />
                </flux:field>

                {{-- `items-start` keeps the two fields aligned:
                     a Flux field is a grid, so a stretched cell
                     would push the shorter field's label down. --}}
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>{{ __('Starts') }} <span class="text-rose-500">*</span></flux:label>
                        <flux:input
                            type="datetime-local"
                            wire:model="eventStartsAt"
                            required
                            data-test="profile-event-starts-at"
                        />
                        <flux:error name="eventStartsAt" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Ends') }}</flux:label>
                        <flux:input
                            type="datetime-local"
                            wire:model="eventEndsAt"
                            data-test="profile-event-ends-at"
                        />
                        <flux:error name="eventEndsAt" />
                        <flux:description>{{ __('Optional. Leave empty if the event has no fixed end.') }}</flux:description>
                    </flux:field>
                </div>

                <div class="grid items-start gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>{{ __('Venue') }}</flux:label>
                        <flux:input
                            wire:model="eventVenue"
                            maxlength="255"
                            :placeholder="__('e.g. Koko')"
                            data-test="profile-event-venue"
                        />
                        <flux:error name="eventVenue" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('City') }}</flux:label>
                        <flux:input
                            wire:model="eventCity"
                            maxlength="120"
                            :placeholder="__('e.g. London')"
                            data-test="profile-event-city"
                        />
                        <flux:error name="eventCity" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Country') }}</flux:label>
                        <flux:input
                            wire:model="eventCountry"
                            maxlength="120"
                            :placeholder="__('e.g. United Kingdom')"
                            data-test="profile-event-country"
                        />
                        <flux:error name="eventCountry" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label>{{ __('Tickets') }}</flux:label>
                    <flux:input
                        wire:model="eventTicketUrl"
                        type="url"
                        maxlength="2048"
                        :placeholder="__('https://')"
                        data-test="profile-event-ticket-url"
                    />
                    <flux:error name="eventTicketUrl" />
                    <flux:description>{{ __('Optional. Where the tickets are sold.') }}</flux:description>
                </flux:field>

                {{-- The extra links. An event often has more than
                     one address (the venue's page, the band's
                     page, a video of the last one), so the artist
                     adds a row with the "+" button. --}}
                <flux:field>
                    <flux:label>{{ __('Links') }}</flux:label>
                    <flux:description>{{ __('Optional. Other places: the venue, the band, a video.') }}</flux:description>

                    <div class="space-y-2" data-test="profile-event-links">
                        @foreach ($this->eventLinks as $index => $link)
                            <div class="flex items-start gap-2" data-test="profile-event-link-row">
                                <flux:input
                                    wire:model="eventLinks.{{ $index }}.label"
                                    maxlength="60"
                                    :placeholder="__('Label')"
                                    class="w-1/3"
                                    data-test="profile-event-link-label"
                                />
                                <flux:input
                                    wire:model="eventLinks.{{ $index }}.url"
                                    type="url"
                                    maxlength="2048"
                                    :placeholder="__('https://')"
                                    class="flex-1"
                                    data-test="profile-event-link-url"
                                />
                                <flux:button
                                    type="button"
                                    variant="ghost"
                                    icon="trash"
                                    :aria-label="__('Remove the link')"
                                    title="{{ __('Remove the link') }}"
                                    wire:click="removeEventLink({{ $index }})"
                                    data-test="profile-event-link-remove"
                                />
                            </div>

                            <flux:error name="eventLinks.{{ $index }}.label" />
                            <flux:error name="eventLinks.{{ $index }}.url" />
                        @endforeach
                    </div>

                    <div>
                        <flux:button
                            type="button"
                            variant="ghost"
                            icon="plus"
                            wire:click="addEventLink"
                            data-test="profile-event-link-add"
                        >
                            {{ __('Add a link') }}
                        </flux:button>
                    </div>
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Details') }}</flux:label>
                    <flux:textarea
                        wire:model="eventDescription"
                        rows="3"
                        maxlength="2000"
                        :placeholder="__('The lineup, the door time, the support acts…')"
                        data-test="profile-event-description"
                    />
                    <flux:error name="eventDescription" />
                </flux:field>

                <label class="inline-flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        wire:model="eventIsPublic"
                        class="rounded"
                        data-test="profile-event-is-public"
                    />
                    <span>{{ __('Show this event on my profile') }}</span>
                </label>

                <div class="flex justify-end gap-2">
                    <flux:button icon="x-mark"
                        variant="filled"
                        type="button"
                        wire:click="closeEventModal"
                        data-test="profile-event-cancel"
                    >
                        {{ __('Cancel') }}
                    </flux:button>
                    <flux:button icon="check"
                        variant="primary"
                        type="submit"
                        data-test="profile-event-save"
                        wire:loading.attr="disabled"
                        wire:target="saveEvent"
                    >
                        <span wire:loading.remove wire:target="saveEvent">
                            {{ $editingEventId ? __('Save changes') : __('Announce event') }}
                        </span>
                        <span wire:loading wire:target="saveEvent">
                            {{ $editingEventId ? __('Saving…') : __('Announcing…') }}
                        </span>
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    {{-- The About modal. The "...more" control in either
         hero opens it (both are `flux:modal.trigger`s for
         the same name). YouTube-style: the FULL description
         plus the details the header has no room for --
         the location, the join month and the public
         counts. Rendered ONCE, outside the heroes; it
         opens over the page no matter which hero is
         visible. Only the counts that are non-zero show
         (a zero tells the visitor nothing). --}}
    <flux:modal name="profile-about" class="max-w-lg">
        <div class="space-y-5" data-test="profile-about-modal">
            <flux:heading size="lg">
                {{ __('About :name', ['name' => $persona->name]) }}
            </flux:heading>

            @if ($persona->bio)
                {{-- The FULL markdown document, in the prose
                     styling the article editor's preview uses
                     (`prose` + `dark:prose-invert`). --}}
                <div
                    class="prose prose-sm prose-zinc max-w-none dark:prose-invert"
                    data-test="profile-about-bio"
                >{!! $persona->bioHtml() !!}</div>
            @endif

            <dl class="space-y-2.5 text-sm" data-test="profile-about-details">
                @if ($persona->location)
                    <div class="flex items-baseline justify-between gap-4" data-test="profile-about-location">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Location') }}</dt>
                        <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ $persona->location }}</dd>
                    </div>
                @endif
                <div class="flex items-baseline justify-between gap-4" data-test="profile-about-joined">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Joined') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ $persona->created_at->translatedFormat('F Y') }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4" data-test="profile-about-tracks">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
                    <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $persona->tracks_count }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4" data-test="profile-about-followers">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Followers') }}</dt>
                    <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $persona->followers_count }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-4" data-test="profile-about-following">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Following') }}</dt>
                    <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $persona->following_count }}</dd>
                </div>
                @if (($aboutCounts['albums'] ?? 0) > 0)
                    <div class="flex items-baseline justify-between gap-4" data-test="profile-about-albums">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Albums') }}</dt>
                        <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $aboutCounts['albums'] }}</dd>
                    </div>
                @endif
                @if (($aboutCounts['playlists'] ?? 0) > 0)
                    <div class="flex items-baseline justify-between gap-4" data-test="profile-about-playlists">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Playlists') }}</dt>
                        <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $aboutCounts['playlists'] }}</dd>
                    </div>
                @endif
                @if (($aboutCounts['services'] ?? 0) > 0)
                    <div class="flex items-baseline justify-between gap-4" data-test="profile-about-services">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Services') }}</dt>
                        <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $aboutCounts['services'] }}</dd>
                    </div>
                @endif
                @if (($aboutCounts['events'] ?? 0) > 0)
                    <div class="flex items-baseline justify-between gap-4" data-test="profile-about-events">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Upcoming events') }}</dt>
                        <dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $aboutCounts['events'] }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </flux:modal>
</div>
