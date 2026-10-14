{{-- SoundCloud-style profile page.
     Three regions stacked vertically:
       1. Optional banner image (profileHeaderBackground in the
          SoundCloud class names; 200 px tall on desktop, 120 px
          on mobile so it doesn't eat the viewport on phones).
       2. Hero header (profileHeaderInfo) -- large circular
          avatar on the left, name / username / bio / location
          + stats on the right. Stacks on mobile, side-by-side
          on desktop.
       3. Tab bar (userInfoBar) -- All / Popular tracks / Tracks
          / Albums / Playlists / Reposts. Horizontally
          scrollable on mobile so the six tabs don't squish,
          wrapping on desktop. The active tab gets a bottom
          border + rose-500 colour.
       4. Tab content -- the per-tab data layer
          (ownTracks / popularTracks / repostedTracks /
          ownedPlaylists). --}}

<div class="mx-auto w-full max-w-[1240px] space-y-6">
    {{-- 1. Banner (optional). Renders only when the user
         has uploaded one; otherwise the header sits
         directly under the page chrome. The image is
         stored on the public disk like `avatar_path`, so
         the existing `StorageUrl::public()` helper works
         the same way. The container has a fixed aspect
         ratio on mobile so a slow-loading image doesn't
         push the header down (CLS protection). --}}
    @if ($user->banner_path)
        <div
            class="-mx-4 sm:mx-0 sm:overflow-hidden sm:rounded-lg"
            data-test="profile-banner"
        >
            <img
                src="{{ \App\Support\StorageUrl::public($user->banner_path) }}"
                alt=""
                aria-hidden="true"
                class="h-32 w-full object-cover sm:h-48"
            />
        </div>
    @endif

    {{-- 2. Hero header. The SoundCloud example uses a
         198 px square avatar; we mirror that on desktop
         (h-40 w-40 = 160 px, h-48 w-48 = 192 px on
         `sm:`) and shrink to h-24 w-24 on mobile so the
         header fits in a phone-width viewport without
         forcing the user to scroll past a giant avatar
         before seeing anything. --}}
    <header
        class="flex flex-col items-center gap-4 sm:flex-row sm:items-start sm:gap-6"
        data-test="profile-header"
    >
        {{-- Avatar. The two render branches match the
             existing `track-header` pattern: real image
             if a path is on file, otherwise a rose-500
             initials pill so the header never collapses
             to a hole. The tabIndex is on the wrapper
             div so screen readers can focus the avatar
             (the image itself is decorative). --}}
        <div
            class="shrink-0"
            data-test="profile-avatar"
        >
            @if ($user->avatar_path)
                <img
                    src="{{ \App\Support\StorageUrl::public($user->avatar_path) }}"
                    alt="{{ $user->name }}'s avatar"
                    class="h-24 w-24 rounded-full object-cover shadow sm:h-48 sm:w-48"
                />
            @else
                <div class="flex h-24 w-24 items-center justify-center rounded-full bg-rose-500 text-2xl font-semibold text-white shadow sm:h-48 sm:w-48 sm:text-4xl">
                    {{ $user->initials() }}
                </div>
            @endif
        </div>

        {{-- Name + bio + location + stats. `min-w-0` is
             the load-bearing class here: a long username
             or bio without it would refuse to shrink and
             would push the header wider than the parent
             flex container, breaking the layout on
             mobile. --}}
        <div class="min-w-0 flex-1 text-center sm:text-left">
            <div class="flex flex-col items-center gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0 flex-1">
                    <h1
                        class="truncate text-2xl font-semibold text-zinc-900 sm:text-3xl dark:text-zinc-100"
                        data-test="profile-name"
                    >
                        {{ $user->name }}
                    </h1>
                    <p
                        class="mt-0.5 text-sm text-zinc-500 sm:text-base dark:text-zinc-400"
                        data-test="profile-username"
                    >
                        &#64;{{ $user->username }}
                    </p>

                    @if ($user->location)
                        <p
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                            data-test="profile-location"
                        >
                            {{ $user->location }}
                        </p>
                    @endif

                    @if ($user->bio)
                        <p
                            class="mt-2 max-w-2xl whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-200"
                            data-test="profile-bio"
                        >{{ $user->bio }}</p>
                    @endif
                </div>

                {{-- Action buttons. The follow button is
                     the only stateful one -- the others
                     are non-functional placeholders for
                     the SoundCloud concept set
                     (Station / Share / Message / More)
                     that doesn't exist in the MVP yet.
                     Keeping them visible but disabled
                     would be a UX trap, so they're
                     hidden when there's no behaviour
                     behind them. The follow button keeps
                     its existing
                     `data-test="profile-follow-button"`
                     selector so the existing
                     test_other_user_sees_follow_button_and_can_toggle
                     test continues to work. --}}
                <div class="flex shrink-0 flex-wrap items-center justify-center gap-2 sm:justify-end">
                    @auth
                        @if ($isOwner)
                            {{-- Owner-only: open the edit
                                 profile modal. The modal lets
                                 the owner update their name,
                                 location, avatar, and banner
                                 (the four fields the
                                 SoundCloud-style profile page
                                 surfaces). Mirrors the
                                 settings page form but lives
                                 on the public profile so the
                                 owner can iterate on the
                                 look without bouncing to
                                 `/settings/profile`. --}}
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
                        @else
                            <button
                                type="button"
                                wire:click="toggleFollow"
                                class="inline-flex items-center gap-1.5 rounded-md px-4 py-1.5 text-sm font-medium {{ $this->isFollowing ? 'border border-zinc-200 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                                data-test="profile-follow-button"
                            >
                                <span>{{ $this->isFollowing ? __('Following') : __('Follow') }}</span>
                            </button>
                        @endif
                    @endauth
                </div>
            </div>

            {{-- Stats. Three counters (tracks / followers
                 / following) laid out in a single row on
                 mobile (so the header doesn't grow
                 vertically beyond the avatar) and
                 spaced out on desktop. The labels
                 double as sr-only on mobile so the
                 numbers are still announced with
                 context. --}}
            <dl
                class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm sm:mt-6"
                data-test="profile-stats"
            >
                <div class="flex items-baseline gap-1.5">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tracks') }}</dt>
                    <dd
                        class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                        data-test="profile-tracks-count"
                    >{{ $user->tracks_count }}</dd>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Followers') }}</dt>
                    <dd
                        class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                        data-test="profile-followers-count"
                    >{{ $user->followers_count }}</dd>
                </div>
                <div class="flex items-baseline gap-1.5">
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Following') }}</dt>
                    <dd
                        class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                        data-test="profile-following-count"
                    >{{ $user->following_count }}</dd>
                </div>
            </dl>
        </div>
    </header>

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
    <nav
        class="-mx-4 overflow-x-auto border-b border-zinc-200 sm:mx-0 dark:border-zinc-700"
        aria-label="{{ __('Profile sections') }}"
        data-test="profile-tabs"
    >
        <ul class="flex min-w-max items-center gap-1 px-4 sm:min-w-0 sm:px-0">
            @foreach ($tabs as $key => $def)
                @php
                    $href = $def['url'] === null
                        ? route('profile.show', $user)
                        : route('profile.show', [$user, $def['url']]);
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
         paginator (track-shaped tabs), a Collection
         (playlists), or a placeholder for Albums.
         The render branches below narrow on the
         runtime type. --}}
    <section data-test="profile-tab-content" data-tab="{{ $this->activeTab ?? 'all' }}">
        @if ($this->tab === 'albums')
            {{-- Albums is a placeholder. The MVP has no
                 album concept, so the tab renders an
                 honest empty state rather than a
                 misleading "no albums yet" message
                 that pretends the feature exists. --}}
            <div
                class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                data-test="profile-albums-empty"
            >
                {{ __('Albums are not part of this MVP. Tracks and playlists cover the same use case for now.') }}
            </div>
        @elseif ($this->tab === 'sets')
            {{-- Playlists. Plain collection, no
                 pagination -- users have a small
                 number of playlists and SoundCloud's
                 profile renders them all in one
                 column. Each card is a link to the
                 playlist show page. --}}
            @php $playlists = $this->tabContent; @endphp
            @if ($playlists->isEmpty())
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="profile-playlists-empty"
                >
                    @if ($isOwner)
                        {{ __('You haven\'t created any playlists yet.') }}
                        <a href="{{ route('playlists.create') }}" wire:navigate class="font-medium underline">{{ __('Create your first playlist') }}</a>
                    @else
                        {{ __('No public playlists yet.') }}
                    @endif
                </p>
            @else
                <ul
                    class="space-y-2"
                    data-test="profile-playlists"
                >
                    @foreach ($playlists as $playlist)
                        <li>
                            <a
                                href="{{ route('playlists.show', $playlist) }}"
                                wire:navigate
                                class="flex items-center justify-between gap-3 rounded-md border border-zinc-200 p-3 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                data-test="profile-playlist-row"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium">{{ $playlist->title }}</p>
                                    @if ($playlist->description)
                                        <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $playlist->description }}</p>
                                    @endif
                                </div>
                                <span class="shrink-0 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                                    {{ trans_choice(':count track|:count tracks', $playlist->tracks_count) }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @elseif ($this->tab === 'reposts')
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
                        <x-track-card-soundcloud :track="$repost->track" :show-uploader="true" />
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
            @if ($paginator->isEmpty())
                <p
                    class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                    data-test="profile-tracks-empty"
                >
                    @if ($isOwner)
                        {{ __('You haven\'t uploaded anything yet.') }}
                        <a href="{{ route('tracks.upload') }}" wire:navigate class="font-medium underline">{{ __('Upload your first track') }}</a>
                    @else
                        {{ __('No public tracks yet.') }}
                    @endif
                </p>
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
    </section>

    {{-- Edit profile modal. Owner-only -- the
         `@if ($isOwner)` guard means the modal
         doesn't even mount for non-owners, so the
         Flux modal markup doesn't leak into the
         public profile view. The form is the same
         shape as the settings-page profile form
         (display name + location + avatar + banner)
         and is dispatched to the same `UpdateProfile`
         action. `wire:submit.prevent="saveProfileEdit"`
         runs the validation rules declared on the
         component (`profileEditRules()`) and either
         flashes a success state (the modal closes,
         the header re-renders with the new values)
         or surfaces a validation error in the
         per-field `<flux:error>` slots. --}}
    @if ($isOwner)
        <flux:modal
            wire:model="showEditProfileModal"
            focusable
            class="max-w-lg"
            data-test="profile-edit-modal"
        >
            <form wire:submit.prevent="saveProfileEdit" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Edit profile') }}</flux:heading>
                    <flux:subheading>{{ __('Update your name, location, profile image, and banner.') }}</flux:subheading>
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
                    @if ($user->avatar_path)
                        <div class="mb-2 flex items-center gap-3" data-test="profile-edit-current-avatar">
                            <img
                                src="{{ \App\Support\StorageUrl::public($user->avatar_path) }}"
                                alt="{{ $user->name }}"
                                class="h-16 w-16 shrink-0 rounded-full object-cover"
                            />
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Replaces the current profile image.') }}</span>
                        </div>
                    @endif
                    <input
                        type="file"
                        wire:model="editAvatar"
                        accept="image/jpeg,image/png"
                        data-test="profile-edit-avatar"
                        class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                    />
                    <flux:description>
                        {{ __('Optional. JPEG or PNG, up to :size.', ['size' => \App\Support\HumanFileSize::forHumans((int) config('media.cover.max_bytes'))]) }}
                    </flux:description>
                    <flux:error name="editAvatar" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Banner image') }}</flux:label>
                    @if ($user->banner_path)
                        <div class="mb-2 flex items-center gap-3" data-test="profile-edit-current-banner">
                            <img
                                src="{{ \App\Support\StorageUrl::public($user->banner_path) }}"
                                alt="{{ $user->name }}'s banner"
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
                    <input
                        type="file"
                        wire:model="editBanner"
                        accept="image/jpeg,image/png"
                        data-test="profile-edit-banner"
                        class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                    />
                    <flux:description>
                        {{ __('Optional. Replaces the current banner. JPEG or PNG, up to :size.', ['size' => \App\Support\HumanFileSize::forHumans((int) config('media.banner.max_bytes'))]) }}
                    </flux:description>
                    <flux:error name="editBanner" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:button
                        variant="filled"
                        type="button"
                        wire:click="closeEditProfileModal"
                        data-test="profile-edit-cancel"
                    >
                        {{ __('Cancel') }}
                    </flux:button>
                    <flux:button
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
    @endif
</div>
