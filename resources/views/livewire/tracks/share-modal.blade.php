{{-- Modal: share a track.

     Mounted at the bottom of `layouts/app/header.blade.php` and
     `layouts/landing.blade.php` as a top-level
     `<livewire:tracks.share-modal />`, so the "Share" button on
     the track page AND the one on any track card can open it from
     anywhere.

     The opener dispatches a `show-track-share` window event with
     the track id; the Alpine listener below calls `openShare()`
     on this component.

     It is an Alpine listener and NOT a Livewire `#[On]`
     listener on purpose: Livewire v4 only catches events that
     carry Livewire's own marker, so a plain
     `window.dispatchEvent(new CustomEvent(...))` would never
     reach a `#[On]` handler.

     The `x-on` sits on the `<flux:modal>` element itself (the
     wrapper), because the modal's CONTENT is only rendered once a
     track is loaded -- a listener inside the content would not be
     attached yet when the first event arrives.

     The modal has TWO tabs:
       - "Share"  -- the link, the copy button and the per-network
                     share targets,
       - "Embed"  -- the ready-to-paste iframe snippet for the
                     embeddable player, a live preview of it and
                     the instructions for using it.

     The copy-link button and the native share sheet are pure
     client-side (clipboard / `navigator.share`); the link, the
     network targets and the embed snippet are built server side
     so they always point at the track's current URL. --}}

<flux:modal
    wire:model="open"
    focusable
    class="max-w-xl"
    x-on:show-track-share.window="$wire.openShare($event.detail.id)"
    data-test="share-modal"
>
    @if ($shareUrl !== null)
        <div
            class="space-y-5"
            x-data="{
                tab: 'share',
                url: @js($shareUrl),
                embedCode: @js($embedCode),
                copied: false,
                failed: false,
                embedCopied: false,
                nativeShare: typeof navigator !== 'undefined' && typeof navigator.share === 'function',
                async copy(text, flag) {
                    let ok = false;

                    try {
                        await navigator.clipboard.writeText(text);
                        ok = true;
                    } catch (e) {
                        // Fallback for browsers without the async
                        // clipboard API (or a non-secure context).
                        const field = document.createElement('textarea');
                        field.value = text;
                        field.setAttribute('readonly', '');
                        field.style.position = 'absolute';
                        field.style.left = '-9999px';
                        document.body.appendChild(field);
                        field.select();
                        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                        document.body.removeChild(field);
                    }

                    // Only claim success when the clipboard really took
                    // the text -- otherwise tell the user to copy it by
                    // hand (the field next to the button is selectable).
                    if (flag === 'embed') {
                        this.embedCopied = ok;
                    } else {
                        this.copied = ok;
                        this.failed = ! ok;
                    }

                    setTimeout(() => { this.copied = false; this.failed = false; this.embedCopied = false; }, 2000);
                },
                async share() {
                    if (! this.nativeShare) return;
                    try {
                        await navigator.share({
                            title: @js($trackTitle),
                            text: @js($trackArtist !== null ? $trackTitle.' — '.$trackArtist : $trackTitle),
                            url: this.url,
                        });
                    } catch (e) { /* the user dismissed the sheet */ }
                },
            }"
        >
            <div>
                <flux:heading size="lg">{{ __('Share track') }}</flux:heading>
                <flux:subheading>{{ __('Send this track to someone.') }}</flux:subheading>
            </div>

            {{-- The tabs --}}
            <div class="flex gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" data-test="share-modal-tabs">
                <button
                    type="button"
                    role="tab"
                    x-on:click="tab = 'share'"
                    x-bind:aria-selected="tab === 'share' ? 'true' : 'false'"
                    x-bind:class="tab === 'share' ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-100'"
                    class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition"
                    data-test="share-modal-tab-share"
                >
                    <flux:icon.share class="h-4 w-4" />
                    {{ __('Share') }}
                </button>
                @if ($embedUrl !== null)
                    {{-- The "Display embed code" switch from the upload
                         form decides whether the embed snippet is
                         handed out at all. --}}
                    <button
                        type="button"
                        role="tab"
                        x-on:click="tab = 'embed'"
                        x-bind:aria-selected="tab === 'embed' ? 'true' : 'false'"
                        x-bind:class="tab === 'embed' ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-300'"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition"
                        data-test="share-modal-tab-embed"
                    >
                        <flux:icon.code-bracket-square class="h-4 w-4" />
                        {{ __('Embed') }}
                    </button>
                @endif
            </div>

            {{-- ---------------------------------------------- --}}
            {{-- TAB: SHARE                                     --}}
            {{-- ---------------------------------------------- --}}
            <div x-show="tab === 'share'" class="space-y-5" data-test="share-modal-panel-share">
                {{-- Track preview --}}
                <div class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800">
                    @if ($coverUrl !== null)
                        <img
                            src="{{ $coverUrl }}"
                            alt="{{ $trackTitle ?? '' }}"
                            class="h-12 w-12 shrink-0 rounded object-cover"
                        />
                    @else
                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-zinc-200 dark:bg-zinc-700">
                            <flux:icon.musical-note class="h-5 w-5 text-zinc-500 dark:text-zinc-400" />
                        </div>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium" data-test="share-modal-track-title">
                            {{ $trackTitle ?? __('Untitled track') }}
                        </p>
                        @if ($trackArtist !== null)
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $trackArtist }}
                            </p>
                        @endif
                    </div>
                </div>

                {{-- The link + copy button --}}
                <div class="space-y-2">
                    <label for="share-modal-url" class="text-sm font-medium">
                        {{ __('Link') }}
                    </label>
                    <div class="flex items-center gap-2">
                        <input
                            id="share-modal-url"
                            type="text"
                            readonly
                            value="{{ $shareUrl }}"
                            onclick="this.select()"
                            class="min-w-0 flex-1 rounded-md border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-700 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            data-test="share-modal-url"
                        />
                        <flux:button
                            type="button"
                            variant="filled"
                            x-on:click="copy(url, 'link')"
                            data-test="share-modal-copy"
                        >
                            <flux:icon.clipboard class="h-4 w-4" />
                            <span x-show="! copied && ! failed">{{ __('Copy link') }}</span>
                            <span x-show="copied" x-cloak>{{ __('Copied!') }}</span>
                            <span x-show="failed" x-cloak>{{ __('Copy failed') }}</span>
                        </flux:button>
                    </div>
                </div>

                {{-- The native share sheet. Only shown on platforms
                     that actually have it (mobile browsers). --}}
                <div x-show="nativeShare" x-cloak>
                    <flux:button
                        type="button"
                        variant="outline"
                        class="w-full"
                        x-on:click="share()"
                        data-test="share-modal-native"
                    >
                        <flux:icon.share class="h-4 w-4" />
                        {{ __('Share via device') }}
                    </flux:button>
                </div>

                @if (count($targets) > 0)
                    <div class="space-y-2">
                        <p class="text-sm font-medium">{{ __('Share to') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($targets as $target)
                                <a
                                    href="{{ $target['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-2 rounded-md border border-zinc-200 px-3 py-2 text-sm font-medium text-zinc-700 transition hover:bg-zinc-50 hover:text-zinc-900 focus:outline-none focus:ring-2 focus:ring-rose-500 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                                    data-test="share-modal-target-{{ $target['key'] }}"
                                >
                                    <x-share-icon :name="$target['key']" />
                                    {{-- The X glyph IS the word, so the label is
                                         only there for screen readers. --}}
                                    <span @class(['sr-only' => $target['key'] === 'x'])>{{ $target['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- ---------------------------------------------- --}}
            {{-- TAB: EMBED                                     --}}
            {{-- ---------------------------------------------- --}}
            @if ($embedUrl !== null)
            <div x-show="tab === 'embed'" class="space-y-5" x-cloak data-test="share-modal-panel-embed">
                <div class="space-y-2">
                    <p class="text-sm font-medium">{{ __('Embed this track') }}</p>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ __('Paste this snippet into any website to embed the player.') }}
                    </p>

                    <textarea
                        readonly
                        rows="4"
                        onclick="this.select()"
                        class="w-full resize-none rounded-md border border-zinc-200 bg-zinc-50 p-3 font-mono text-xs text-zinc-700 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        data-test="share-modal-embed-code"
                    >{{ $embedCode }}</textarea>

                    <div class="flex items-center gap-2">
                        <flux:button
                            type="button"
                            variant="filled"
                            x-on:click="copy(embedCode, 'embed')"
                            data-test="share-modal-embed-copy"
                        >
                            <flux:icon.clipboard class="h-4 w-4" />
                            <span x-show="! embedCopied">{{ __('Copy embed code') }}</span>
                            <span x-show="embedCopied" x-cloak>{{ __('Copied!') }}</span>
                        </flux:button>
                    </div>
                </div>

                {{-- A live preview, so the user can see the embed
                     working before they paste it anywhere. --}}
                <div class="space-y-2">
                    <p class="text-sm font-medium">{{ __('Preview') }}</p>
                    <iframe
                        src="{{ $embedUrl }}"
                        class="h-40 w-full rounded-lg border border-zinc-200 bg-zinc-900 dark:border-zinc-700"
                        loading="lazy"
                        title="{{ $trackTitle ?? '' }}"
                        data-test="share-modal-embed-preview"
                    ></iframe>
                </div>

                {{-- The instructions --}}
                <div class="space-y-2 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800" data-test="share-modal-embed-instructions">
                    <p class="text-sm font-medium">{{ __('How to embed it') }}</p>
                    <ol class="list-decimal space-y-1 pl-4 text-sm text-zinc-600 dark:text-zinc-300">
                        <li>{{ __('Copy the embed code above.') }}</li>
                        <li>{{ __('Paste it into the HTML of your page, or into the "embed" / "custom HTML" block of your CMS.') }}</li>
                        <li>{{ __('Resize it by changing the width and height in the snippet (the default is 100% wide and 160px tall).') }}</li>
                        <li>{{ __('If the frame stays empty, the site you pasted it into blocks embedded frames -- ask its owner to allow it.') }}</li>
                    </ol>
                </div>
            </div>
            @endif

            <div class="flex justify-end">
                <flux:button icon="x-mark"
                    type="button"
                    variant="ghost"
                    x-on:click="$wire.close()"
                    data-test="share-modal-close"
                >{{ __('Close') }}</flux:button>
            </div>
        </div>
    @endif
</flux:modal>
