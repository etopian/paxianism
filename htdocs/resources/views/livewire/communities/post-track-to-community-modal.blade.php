{{-- Modal: "Post this track to a community".
     Mounted at the bottom of `layouts/app/header.blade.php`
     and `layouts/landing.blade.php` as a top-level
     `<livewire:communities.post-track-to-community-modal />`
     so the three-dot menu on any track card can open
     it.

     The header of the modal previews the track
     (cover + title + uploader) so the user
     always knows what they're about to share.
     The form below has a community selector,
     an optional title, an optional body
     (a comment about the track), and an
     optional flair (only shown when the
     selected community has post flair on).

     The flair input and the submit button
     are gated on the selected community's
     `allow_post_flair` setting via the
     `getMyCommunitiesProperty()` collection
     and the per-option attribute.

     Submit calls `submit()` on the
     component, which forwards to
     `App\Livewire\Communities\Actions\PostTrackToCommunity::execute()`.
     On success the modal closes itself and
     dispatches a `post-track-to-community-completed`
     window event with the new post's id
     and the community slug. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-xl"
    x-on:post-track-to-community.window="$wire.openForTrack($event.detail.trackId, $event.detail.trackTitle, $event.detail.trackUploaderSlug, $event.detail.trackCoverPath)"
    data-test="post-track-to-community-modal"
>
    @if ($trackId)
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Post this track to a community') }}</flux:heading>
                <flux:subheading>{{ __('Share it with one of the communities you have joined.') }}</flux:subheading>
            </div>

            {{-- Track preview header --}}
            <div class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800" data-test="post-track-to-community-modal-track-preview">
                @if ($trackCoverPath)
                    <img
                        src="{{ \App\Support\StorageUrl::public($trackCoverPath) }}"
                        alt="{{ $trackTitle ?? '' }}"
                        class="h-12 w-12 shrink-0 rounded object-cover"
                    />
                @else
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-zinc-200 dark:bg-zinc-700">
                        <flux:icon.musical-note class="h-5 w-5 text-zinc-500 dark:text-zinc-400" />
                    </div>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" data-test="post-track-to-community-modal-track-title">
                        {{ $trackTitle ?? 'Untitled track' }}
                    </p>
                    @if ($trackUploaderSlug)
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('by') }}
                            <a
                                href="/p/{{ $trackUploaderSlug }}"
                                class="hover:underline"
                            >{{ $trackUploaderSlug }}</a>
                        </p>
                    @endif
                </div>
            </div>

            @if ($myCommunities->isEmpty())
                <p class="text-sm text-zinc-600 dark:text-zinc-300" data-test="post-track-to-community-modal-no-communities">
                    {{ __('You are not a member of any community yet.') }}
                    <a
                        href="{{ route('communities.discover') }}"
                        class="text-rose-500 hover:underline"
                        wire:navigate
                    >{{ __('Browse communities') }}</a>
                    {{ __('to find one to join.') }}
                </p>
            @else
                <form wire:submit="submit" class="space-y-4">
                    <flux:field>
                        <flux:label>{{ __('Community') }}</flux:label>
                        <flux:select
                            wire:model="selectedCommunityId"
                            data-test="post-track-to-community-modal-community-select"
                        >
                            <option value="">{{ __('Select a community…') }}</option>
                            @foreach ($myCommunities as $community)
                                <option value="{{ $community->id }}">
                                    c/{{ $community->slug }} — {{ $community->name }}
                                </option>
                            @endforeach
                        </flux:select>
                        <flux:error name="selectedCommunityId" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Title (optional)') }}</flux:label>
                        <flux:input
                            wire:model="title"
                            maxlength="300"
                            :placeholder="__('e.g. New drop — feedback welcome')"
                            data-test="post-track-to-community-modal-title"
                        />
                        <flux:error name="title" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Add a comment (optional)') }}</flux:label>
                        <flux:textarea
                            wire:model="body"
                            rows="4"
                            maxlength="50000"
                            :placeholder="__('Tell the community why you are sharing this track…')"
                            data-test="post-track-to-community-modal-body"
                        />
                        <flux:error name="body" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Flair (optional)') }}</flux:label>
                        <flux:input
                            wire:model="flair"
                            maxlength="64"
                            :placeholder="__('e.g. Feedback, Collab, Free for profit')"
                            data-test="post-track-to-community-modal-flair"
                        />
                        <flux:description>{{ __('Only shown if the community allows post flair.') }}</flux:description>
                        <flux:error name="flair" />
                    </flux:field>

                    <div class="flex items-center justify-end gap-2">
                        <flux:button icon="x-mark"
                            type="button"
                            variant="ghost"
                            x-on:click="$wire.open = false"
                            data-test="post-track-to-community-modal-cancel"
                        >{{ __('Cancel') }}</flux:button>
                        <flux:button icon="paper-airplane"
                            type="submit"
                            variant="primary"
                            data-test="post-track-to-community-modal-submit"
                        >{{ __('Post to community') }}</flux:button>
                    </div>
                </form>
            @endif
        </div>
    @endif
</flux:modal>
