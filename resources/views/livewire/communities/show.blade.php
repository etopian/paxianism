{{-- Community feed page. Mounted at
     `/c/{community:slug}`. Renders the list
     of posts (sortable via the URL `?sort=`
     query string), the community header, and
     the right-hand sidebar (description,
     mods, mod tools for moderators).

     The layout is a 2-column grid: posts on
     the left (col-span-3), sidebar on the
     right (col-span-1). On mobile the
     sidebar stacks below the feed. The
     header spans the full width at the top.

     Pinned posts always sort to the top of
     the feed regardless of the chosen sort.
     The pin badge is rendered on the post
     card. --}}

<div
    class="mx-auto w-full max-w-6xl space-y-6"
    data-test="community-show"
    data-community-slug="{{ $community->slug }}"
    x-data="{
        previewAvatarUrl: null,
        previewBannerUrl: null,
        init() {
            window.addEventListener('cropper:editAvatar:preview-ready', (e) => {
                this.previewAvatarUrl = e.detail.previewUrl;
            });
            window.addEventListener('cropper:editAvatar:preview-cleared', () => {
                this.previewAvatarUrl = null;
            });
            window.addEventListener('cropper:editBanner:preview-ready', (e) => {
                this.previewBannerUrl = e.detail.previewUrl;
            });
            window.addEventListener('cropper:editBanner:preview-cleared', () => {
                this.previewBannerUrl = null;
            });
            if (this.$wire && typeof this.$wire.$watch === 'function') {
                this.$wire.$watch('showEditCommunityModal', (isOpen) => {
                    if (isOpen) {
                        return;
                    }
                    this.previewAvatarUrl = null;
                    this.previewBannerUrl = null;
                    window.dispatchEvent(new CustomEvent('community-modal-closed'));
                });
            }
        },
    }"
>
    {{-- Banner-overlay hero (only when there's
         a saved banner OR a fresh crop preview).
         The no-banner stacked header is the
         fallback. Each branch is a sibling with
         its own x-show so they don't end up
         nested inside a parent whose x-show would
         hide the wrong one. --}}
    @if ($community->banner_path)
        <div
            class="relative -mx-4 overflow-hidden sm:mx-0 sm:rounded-lg"
            data-test="community-banner-hero"
            x-show="@js((bool) $community->banner_path) || previewBannerUrl"
        >
            <img
                x-bind:src="previewBannerUrl || @js(\App\Support\StorageUrl::public($community->banner_path, $community->bannerVersion()))"
                alt=""
                aria-hidden="true"
                class="absolute inset-0 h-full w-full object-cover"
                data-test="community-banner"
            />
            <div
                class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/20 to-transparent"
                aria-hidden="true"
            ></div>
            <header
                class="relative flex h-32 items-end gap-4 p-4 text-white sm:h-48 sm:gap-6 sm:p-6"
                data-test="community-header"
            >
                <div class="shrink-0" data-test="community-avatar">
                    @if ($community->avatar_path)
                        <img
                            x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($community->avatar_path, $community->avatarVersion()))"
                            alt="{{ $community->name }}'s avatar"
                            class="h-20 w-20 rounded-full object-cover shadow-lg ring-2 ring-white sm:h-32 sm:w-32"
                        />
                    @else
                        <img
                            x-show="previewAvatarUrl"
                            x-cloak
                            x-bind:src="previewAvatarUrl"
                            alt="{{ $community->name }}'s avatar"
                            class="h-20 w-20 rounded-full object-cover shadow-lg ring-2 ring-white sm:h-32 sm:w-32"
                        />
                        <div
                            x-show="!previewAvatarUrl"
                            class="flex h-20 w-20 items-center justify-center rounded-full bg-rose-500 text-xl font-semibold text-white shadow-lg ring-2 ring-white sm:h-32 sm:w-32 sm:text-3xl"
                        >
                            {{ strtoupper(mb_substr($community->name, 0, 1)) }}
                        </div>
                    @endif
                </div>

                <div class="min-w-0 flex-1 pb-1">
                    <h1
                        class="truncate text-xl font-semibold drop-shadow sm:text-3xl"
                        data-test="community-header-name"
                    >
                        {{ $community->name }}
                    </h1>
                    <p
                        class="mt-0.5 truncate text-sm opacity-90 sm:text-base"
                        data-test="community-header-slug"
                    >
                        c/{{ $community->slug }}
                    </p>

                    <dl
                        class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm sm:mt-3 sm:gap-x-6"
                        data-test="community-header-stats"
                    >
                        <div class="flex items-baseline gap-1.5">
                            <dt class="opacity-80">{{ __('Subscribers') }}</dt>
                            <dd
                                class="font-semibold tabular-nums"
                                data-test="community-header-subscribers"
                            >{{ number_format($community->subscribers_count) }}</dd>
                        </div>
                        <div class="flex items-baseline gap-1.5">
                            <dt class="opacity-80">{{ __('Posts') }}</dt>
                            <dd
                                class="font-semibold tabular-nums"
                                data-test="community-header-posts-count"
                            >{{ number_format($community->posts()->count()) }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="absolute right-4 top-4 flex items-center gap-2 sm:right-6 sm:top-6">
                    @auth
                        @if ($community->userIsOwner(auth()->user()))
                            <span class="rounded-full bg-amber-500/90 px-3 py-1 text-xs font-semibold text-white shadow" data-test="community-header-owner-badge">
                                Owner
                            </span>
                        @endif
                        @if ($isAdmin)
                            <button
                                type="button"
                                wire:click="openEditCommunityModal"
                                class="inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-1.5 text-sm font-medium text-zinc-900 shadow hover:bg-zinc-100"
                                data-test="community-header-edit-button"
                            >
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 20h9" />
                                    <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
                                </svg>
                                <span>{{ __('Edit community') }}</span>
                            </button>
                        @else
                            <button
                                type="button"
                                wire:click="toggleSubscription"
                                class="inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium shadow {{ $viewerMembership ? 'bg-white/20 text-white ring-1 ring-white/40 hover:bg-white/30' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                                data-test="community-header-subscribe"
                            >
                                @if ($viewerMembership)
                                    <flux:icon.check class="h-4 w-4" />
                                @else
                                    <flux:icon.plus class="h-4 w-4" />
                                @endif
                                <span>{{ $viewerMembership ? __('Joined') : __('Join') }}</span>
                            </button>
                        @endif
                    @else
                        <a
                            href="{{ route('login') }}"
                            class="inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-4 py-1.5 text-sm font-medium text-white shadow hover:bg-rose-600"
                            data-test="community-header-login-prompt"
                        >
                            <span>{{ __('Sign in to join') }}</span>
                        </a>
                    @endauth
                </div>
            </header>
        </div>
    @else
        <header
            class="flex flex-col items-center gap-4 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800 sm:flex-row sm:items-start sm:gap-6"
            data-test="community-header"
        >
            <div class="shrink-0" data-test="community-avatar">
                @if ($community->avatar_path)
                    <img
                        x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($community->avatar_path, $community->avatarVersion()))"
                        alt="{{ $community->name }}'s avatar"
                        class="h-24 w-24 rounded-full object-cover shadow sm:h-32 sm:w-32"
                    />
                @else
                    <img
                        x-show="previewAvatarUrl"
                        x-cloak
                        x-bind:src="previewAvatarUrl"
                        alt="{{ $community->name }}'s avatar"
                        class="h-24 w-24 rounded-full object-cover shadow sm:h-32 sm:w-32"
                    />
                    <div
                        x-show="!previewAvatarUrl"
                        class="flex h-24 w-24 items-center justify-center rounded-full bg-rose-500 text-2xl font-semibold text-white shadow sm:h-32 sm:w-32 sm:text-3xl"
                    >
                        {{ strtoupper(mb_substr($community->name, 0, 1)) }}
                    </div>
                @endif
            </div>

            <div class="min-w-0 flex-1 text-center sm:text-left">
                <div class="flex flex-col items-center gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 flex-1">
                        <h1
                            class="truncate text-2xl font-semibold text-zinc-900 sm:text-3xl dark:text-zinc-100"
                            data-test="community-header-name"
                        >
                            {{ $community->name }}
                        </h1>
                        <p
                            class="mt-0.5 text-sm text-zinc-500 sm:text-base dark:text-zinc-400"
                            data-test="community-header-slug"
                        >
                            c/{{ $community->slug }}
                        </p>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center justify-center gap-2 sm:justify-end">
                        @auth
                            @if ($community->userIsOwner(auth()->user()))
                                <span class="rounded-md bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-test="community-header-owner-badge">
                                    Owner
                                </span>
                            @endif
                            @if ($isAdmin)
                                <button
                                    type="button"
                                    wire:click="openEditCommunityModal"
                                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-4 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                    data-test="community-header-edit-button"
                                >
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 20h9" />
                                        <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
                                    </svg>
                                    <span>{{ __('Edit community') }}</span>
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="toggleSubscription"
                                    class="inline-flex items-center gap-1.5 rounded-md px-4 py-1.5 text-sm font-medium {{ $viewerMembership ? 'border border-zinc-200 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800' : 'bg-rose-500 text-white hover:bg-rose-600' }}"
                                    data-test="community-header-subscribe"
                                >
                                    @if ($viewerMembership)
                                        <flux:icon.check class="h-4 w-4" />
                                    @else
                                        <flux:icon.plus class="h-4 w-4" />
                                    @endif
                                    <span>{{ $viewerMembership ? __('Joined') : __('Join') }}</span>
                                </button>
                            @endif
                        @else
                            <a
                                href="{{ route('login') }}"
                                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-1.5 text-sm font-medium text-white hover:bg-rose-600"
                                data-test="community-header-login-prompt"
                            >
                                <span>{{ __('Sign in to join') }}</span>
                            </a>
                        @endauth
                    </div>
                </div>

                <dl
                    class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm sm:mt-6"
                    data-test="community-header-stats"
                >
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Subscribers') }}</dt>
                        <dd
                            class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                            data-test="community-header-subscribers"
                        >{{ number_format($community->subscribers_count) }}</dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Posts') }}</dt>
                        <dd
                            class="font-semibold tabular-nums text-zinc-900 dark:text-zinc-100"
                            data-test="community-header-posts-count"
                        >{{ number_format($community->posts()->count()) }}</dd>
                    </div>
                </dl>
            </div>
        </header>
    @endif

    {{-- Description (only when present). Pulled
         out of the hero so a long description
         doesn't push the banner content down.
         Sits between the hero and the feed in
         its own compact paragraph. --}}
    @if ($community->description)
        <p
            class="max-w-2xl whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-200"
            data-test="community-header-description"
        >{{ $community->description }}</p>
    @endif

    @if ($viewerIsBanned)
        <div class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-200" data-test="community-header-banned-banner">
            You are banned from this community. You can still view it, but you cannot post, comment, or vote.
        </div>
    @endif

    {{-- Edit community modal (owner / admin / moderator). --}}
    @if ($isAdmin)
        <flux:modal
            wire:model="showEditCommunityModal"
            focusable
            class="max-w-2xl"
            data-test="community-edit-modal"
        >
            <form wire:submit.prevent="saveCommunityEdit" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Edit community appearance') }}</flux:heading>
                    <flux:subheading>{{ __('Update the community profile image and banner.') }}</flux:subheading>
                </div>

                <flux:field>
                    <flux:label>{{ __('Profile image') }}</flux:label>
                    @if ($community->avatar_path)
                        <div class="mb-2 flex items-center gap-3" data-test="community-edit-current-avatar">
                            <img
                                x-bind:src="previewAvatarUrl || @js(\App\Support\StorageUrl::public($community->avatar_path, $community->avatarVersion()))"
                                alt="{{ $community->name }}"
                                class="h-16 w-16 shrink-0 rounded-full object-cover"
                            />
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                <span x-show="!previewAvatarUrl">{{ __('Replaces the current profile image.') }}</span>
                                <span x-show="previewAvatarUrl" x-cloak class="font-medium text-rose-600 dark:text-rose-400">{{ __('This is what your new profile image will look like. Click "Save changes" to apply.') }}</span>
                            </span>
                        </div>
                    @endif
                    <x-image-cropper
                        property="editAvatar"
                        :viewportWidth="(int) config('media.community_avatar.viewport_width')"
                        :viewportHeight="(int) config('media.community_avatar.viewport_height')"
                        :boundaryWidth="(int) config('media.community_avatar.boundary_width')"
                        :boundaryHeight="(int) config('media.community_avatar.boundary_height')"
                        :outputSize="(int) config('media.community_avatar.output_size')"
                        :outputQuality="(float) config('media.community_avatar.output_quality') / 100"
                        :label="__('Profile image')"
                    />
                    <flux:description>
                        {{ __('Square crop. JPEG or PNG, up to :size. The image is centered and resized to :w×:h on upload.', [
                            'size' => \App\Support\HumanFileSize::forHumans((int) config('media.community_avatar.max_bytes')),
                            'w' => config('media.community_avatar.output_width'),
                            'h' => config('media.community_avatar.output_height'),
                        ]) }}
                    </flux:description>
                    <flux:error name="editAvatar" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Banner image') }}</flux:label>
                    @if ($community->banner_path)
                        <div class="mb-2 flex items-center gap-3" data-test="community-edit-current-banner">
                            <img
                                x-bind:src="previewBannerUrl || @js(\App\Support\StorageUrl::public($community->banner_path, $community->bannerVersion()))"
                                alt="{{ $community->name }}'s banner"
                                class="h-12 w-full max-w-xs shrink-0 rounded object-cover"
                            />
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    wire:model="removeBanner"
                                    class="rounded"
                                    data-test="community-edit-remove-banner"
                                />
                                <span>{{ __('Remove current banner') }}</span>
                            </label>
                        </div>
                    @endif
                    <x-image-cropper
                        property="editBanner"
                        :viewportWidth="(int) config('media.community_banner.viewport_width')"
                        :viewportHeight="(int) config('media.community_banner.viewport_height')"
                        :boundaryWidth="(int) config('media.community_banner.boundary_width')"
                        :boundaryHeight="(int) config('media.community_banner.boundary_height')"
                        :outputSize="(int) config('media.community_banner.output_size')"
                        :outputQuality="(float) config('media.community_banner.output_quality') / 100"
                        :label="__('Banner image')"
                    />
                    <flux:description>
                        {{ __('6:1 crop. JPEG or PNG, up to :size. The image is centered and resized to :w×:h on upload.', [
                            'size' => \App\Support\HumanFileSize::forHumans((int) config('media.community_banner.max_bytes')),
                            'w' => config('media.community_banner.output_width'),
                            'h' => config('media.community_banner.output_height'),
                        ]) }}
                    </flux:description>
                    <flux:error name="editBanner" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:button icon="x-mark"
                        variant="filled"
                        type="button"
                        wire:click="closeEditCommunityModal"
                        data-test="community-edit-cancel"
                    >
                        {{ __('Cancel') }}
                    </flux:button>
                    <flux:button icon="check"
                        variant="primary"
                        type="submit"
                        data-test="community-edit-save"
                        wire:loading.attr="disabled"
                        wire:target="saveCommunityEdit"
                    >
                        <span wire:loading.remove wire:target="saveCommunityEdit">{{ __('Save changes') }}</span>
                        <span wire:loading wire:target="saveCommunityEdit">{{ __('Saving…') }}</span>
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <main class="space-y-4 lg:col-span-3" data-test="community-feed">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-1 text-sm" data-test="community-sort-tabs">
                    @foreach (['hot' => 'Hot', 'new' => 'New', 'top' => 'Top', 'controversial' => 'Controversial'] as $key => $label)
                        <a
                            href="{{ route('communities.show', ['community' => $community->slug, 'sort' => $key]) }}"
                            @class([
                                'rounded-md px-3 py-1',
                                'bg-rose-500 text-white' => $view === 'posts' && $sort === $key,
                                'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700' => ! ($view === 'posts' && $sort === $key),
                            ])
                            data-test="community-sort-tab"
                            data-sort="{{ $key }}"
                        >
                            {{ $label }}
                        </a>
                    @endforeach
                    {{-- Top Tracks tab: a DIFFERENT
                         surface (not a sort of the
                         post feed). Toggling it
                         switches the main column
                         from posts to the top-liked
                         tracks that have been
                         shared in this community.
                         The "Top" post-sort tab is
                         not affected -- they're
                         two separate URLs and two
                         separate active states. --}}
                    <a
                        href="{{ route('communities.show', ['community' => $community->slug, 'view' => 'tracks']) }}"
                        @class([
                            'ml-1 rounded-md px-3 py-1',
                            'bg-rose-500 text-white' => $view === 'tracks',
                            'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700' => $view !== 'tracks',
                        ])
                        data-test="community-sort-tab"
                        data-view="tracks"
                    >
                        {{ __('Top Tracks') }}
                    </a>
                </div>

                @auth
                    @if ($community->userCan(auth()->user(), \App\Enums\CommunityPermission::Post) && ! $viewerIsBanned)
                        <a
                            href="{{ route('communities.submit', ['community' => $community->slug]) }}"
                            class="rounded-md bg-rose-500 px-3 py-1 text-sm font-semibold text-white hover:bg-rose-600"
                            data-test="community-submit-link"
                        >
                            + Create post
                        </a>
                    @endif
                @endauth
            </div>

            @if ($view === 'tracks')
                {{-- Top Tracks surface: the
                     most-liked tracks that
                     have been pinned to a
                     post in this community.
                     No pagination -- the cap
                     is 20 (see Show::topTracks)
                     which is plenty for a
                     quick leaderboard. The
                     list uses the SoundCloud
                     track card so the layout
                     matches the rest of the
                     site's listing pages
                     (stream, profile, library). --}}
                @if ($topTracks->isEmpty())
                    <div
                        class="rounded-lg border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700"
                        data-test="community-top-tracks-empty"
                    >
                        <p class="text-zinc-600 dark:text-zinc-400">
                            {{ __('No tracks have been shared in this community yet.') }}
                            @auth
                                @if ($community->userCan(auth()->user(), \App\Enums\CommunityPermission::Post))
                                    <a href="{{ route('communities.submit', ['community' => $community->slug]) }}" class="text-rose-500 hover:text-rose-600">
                                        {{ __('Share the first one.') }}
                                    </a>
                                @endif
                            @endauth
                        </p>
                    </div>
                @else
                    <div class="space-y-3" data-test="community-top-tracks">
                        @foreach ($topTracks as $track)
                            <x-track-card-soundcloud :track="$track" />
                        @endforeach
                    </div>
                @endif
            @elseif ($posts->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700" data-test="community-feed-empty">
                    <p class="text-zinc-600 dark:text-zinc-400">
                        No posts yet.
                        @auth
                            @if ($community->userCan(auth()->user(), \App\Enums\CommunityPermission::Post))
                                <a href="{{ route('communities.submit', ['community' => $community->slug]) }}" class="text-rose-500 hover:text-rose-600">Be the first to post</a>.
                            @endif
                        @endauth
                    </p>
                </div>
            @else
                <div class="space-y-3" data-test="community-post-list">
                    @foreach ($posts as $post)
                        <x-community-post :post="$post" :community="$community" />
                    @endforeach
                </div>

                <div class="mt-4">
                    {{ $posts->links() }}
                </div>
            @endif
        </main>

        <aside class="space-y-4 lg:col-span-1" data-test="community-sidebar">
            <div
                class="rounded-lg border border-sky-200/80 bg-gradient-to-br from-sky-50 via-white to-zinc-50 p-4 shadow-sm dark:border-sky-900/60 dark:from-sky-950/40 dark:via-zinc-800 dark:to-zinc-900"
                data-test="community-sidebar-about"
            >
                <h2 class="flex items-center gap-1.5 text-sm font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-300">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 16v-4" />
                        <path d="M12 8h.01" />
                    </svg>
                    <span>About</span>
                </h2>
                @if ($community->description)
                    <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $community->description }}</p>
                @else
                    <p class="mt-2 text-sm italic text-zinc-500 dark:text-zinc-400">No description.</p>
                @endif
                <dl class="mt-3 space-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                    <div class="flex justify-between">
                        <dt>Created</dt>
                        <dd>{{ $community->created_at?->diffForHumans() }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Subscribers</dt>
                        <dd>{{ number_format($community->subscribers_count) }}</dd>
                    </div>
                </dl>
            </div>

            <div
                class="rounded-lg border border-violet-200/80 bg-gradient-to-br from-violet-50 via-white to-zinc-50 p-4 shadow-sm dark:border-violet-900/60 dark:from-violet-950/40 dark:via-zinc-800 dark:to-zinc-900"
                data-test="community-sidebar-mods"
            >
                <h2 class="flex items-center gap-1.5 text-sm font-semibold uppercase tracking-wide text-violet-700 dark:text-violet-300">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                        <circle cx="9" cy="7" r="4" />
                        <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                        <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                    </svg>
                    <span>Moderators</span>
                </h2>
                <div class="mt-2 text-sm">
                    <a
                        href="{{ route('profile.show', ['user' => $community->owner->username]) }}"
                        class="text-zinc-700 hover:underline dark:text-zinc-200"
                    >
                        @u{{ $community->owner->username }}
                    </a>
                    <a
                        href="{{ route('communities.mods', ['community' => $community->slug]) }}"
                        class="ml-2 text-xs text-rose-500 hover:text-rose-600"
                    >
                        View all
                    </a>
                </div>
            </div>

            @if ($viewerIsMod)
                <div
                    class="rounded-lg border border-amber-300/80 bg-gradient-to-br from-amber-100 via-amber-50 to-orange-50 p-4 shadow-sm dark:border-amber-700/60 dark:from-amber-900/40 dark:via-amber-900/30 dark:to-orange-900/30"
                    data-test="community-sidebar-mod-tools"
                >
                    <h2 class="flex items-center gap-1.5 text-sm font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-200">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                        </svg>
                        <span>Mod tools</span>
                    </h2>
                    <ul class="mt-3 space-y-1.5 text-sm">
                        <li>
                            <a
                                href="{{ route('communities.modlog', ['community' => $community->slug]) }}"
                                class="flex items-center gap-2 rounded-md bg-white/40 px-2 py-1.5 text-amber-800 transition hover:bg-white/80 hover:text-amber-900 dark:bg-amber-950/30 dark:text-amber-200 dark:hover:bg-amber-950/60 dark:hover:text-amber-100"
                            >
                                <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <path d="M14 2v6h6" />
                                    <path d="M16 13H8" />
                                    <path d="M16 17H8" />
                                    <path d="M10 9H8" />
                                </svg>
                                <span class="font-medium">Mod log</span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('communities.banned', ['community' => $community->slug]) }}"
                                class="flex items-center gap-2 rounded-md bg-white/40 px-2 py-1.5 text-amber-800 transition hover:bg-white/80 hover:text-amber-900 dark:bg-amber-950/30 dark:text-amber-200 dark:hover:bg-amber-950/60 dark:hover:text-amber-100"
                            >
                                <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10" />
                                    <path d="m4.93 4.93 14.14 14.14" />
                                </svg>
                                <span class="font-medium">Banned users</span>
                            </a>
                        </li>
                        @if ($community->userIsAdmin(auth()->user()))
                            <li>
                                <a
                                    href="{{ route('communities.settings', ['community' => $community->slug]) }}"
                                    class="flex items-center gap-2 rounded-md bg-white/40 px-2 py-1.5 text-amber-800 transition hover:bg-white/80 hover:text-amber-900 dark:bg-amber-950/30 dark:text-amber-200 dark:hover:bg-amber-950/60 dark:hover:text-amber-100"
                                >
                                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <span class="font-medium">Settings</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</div>
