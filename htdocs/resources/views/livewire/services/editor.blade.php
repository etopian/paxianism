{{-- The service editor. The body is a
     TIPTAP rich-text editor: the
     `serviceEditor` Alpine scope
     (resources/js/service-editor.js)
     mounts Tiptap on the `x-ref="editor"`
     host, floats the `x-ref="toolbar"`
     pill over the selection (the bubble
     menu) and keeps the document synced
     into the Livewire `bodyHtml`
     property (deferred -- it travels
     with the save).

     The host carries `wire:ignore` so
     the Livewire morph never touches the
     editor DOM after it is initialized
     (a re-render -- e.g. a validation
     error -- would otherwise wipe the
     document the visitor is typing). --}}

{{-- The editor fills the whole width too, so the
     document looks the way it will look on the
     page, and it sits in the SAME panel as the
     read view (the zinc surface with a
     hairline border) -- the form and the page
     read as one thing. --}}
<div
    class="w-full space-y-6 rounded-xl border border-zinc-200 bg-zinc-50 p-5 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
    data-test="service-editor"
>
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="service-editor-title">
            {{ $service === null ? __('New service') : __('Edit service') }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ __('Describe a service you offer — mixing, mastering, session playing, artwork. It shows up on your profile and in the services directory.') }}
        </p>
    </header>

    <form wire:submit="save" class="space-y-4" data-test="service-editor-form">
        <div class="space-y-2">
            <label for="service-title" class="block text-sm font-medium">{{ __('Title') }}</label>
            <input
                id="service-title"
                type="text"
                wire:model="title"
                maxlength="255"
                required
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="service-editor-title-input"
            />
            @error('title')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="service-editor-title-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2">
            <label for="service-summary" class="block text-sm font-medium">{{ __('Summary') }}</label>
            <textarea
                id="service-summary"
                wire:model="summary"
                rows="2"
                maxlength="500"
                placeholder="{{ __('A one-line pitch for the listing cards and the search results.') }}"
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="service-editor-summary-input"
            ></textarea>
            @error('summary')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="service-editor-summary-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="service-location-input" class="mb-1.5 block text-sm font-medium">
                {{ __('Location') }}
                <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ __('optional') }})</span>
            </label>
            <div class="relative">
                <flux:icon.map-pin class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" />
                <input
                    id="service-location-input"
                    type="text"
                    wire:model="location"
                    maxlength="100"
                    placeholder="{{ __('Remote, Berlin, studio in Lisbon…') }}"
                    class="block w-full rounded-md border border-zinc-200 bg-white py-2 pl-9 pr-3 text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="service-editor-location-input"
                />
            </div>
            @error('location')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="service-editor-location-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2" x-data="serviceEditor">
            <label for="service-body-host" class="block text-sm font-medium">{{ __('Description') }}</label>
            {{-- The editor and its floating toolbar live in ONE
                 `wire:ignore` wrapper: Tiptap mounts into the host,
                 and the bubble-menu plugin MOVES the toolbar element
                 into the editor's DOM (`view.dom.parentElement`) when
                 it shows it. Any Livewire re-render would otherwise
                 add a fresh copy of both at their original spots --
                 the wrapper makes the morph skip the whole subtree.
                 (Alpine keeps working inside it: the toolbar's
                 `:class` / `@click` bindings are morph-independent.) --}}
            <div wire:ignore>
                <div
                    x-ref="editor"
                    id="service-body-host"
                    class="service-editor-host min-h-[280px] rounded-md border border-zinc-200 bg-white text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100"
                    data-test="service-editor-body"
                ></div>

                {{-- The FLOATING TOOLBAR. Tiptap's bubble menu positions
                 this pill over the current selection (the plugin owns
                 its `visibility` / `left` / `top`; it starts hidden so
                 it never flashes and, being `absolute`, never takes
                 layout space). The buttons call the bundled
                 `serviceEditor` scope -- the CSP-safe Alpine build
                 cannot parse anything richer than a call, so the
                 active state lives in scope methods too. Every
                 icon-only button carries a `title` tooltip. --}}
                <div
                    x-ref="toolbar"
                    style="visibility: hidden"
                    class="absolute z-50 flex max-w-[95vw] flex-wrap items-center gap-0.5 rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="service-editor-toolbar"
                >
                <button type="button" @click="setHeading(0)" title="{{ __('Text') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeText }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-text">
                    <flux:icon.document-text class="h-4 w-4" />
                </button>
                <button type="button" @click="setHeading(2)" title="{{ __('Heading 2') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeH2 }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-h2">
                    <flux:icon.h2 class="h-4 w-4" />
                </button>
                <button type="button" @click="setHeading(3)" title="{{ __('Heading 3') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeH3 }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-h3">
                    <flux:icon.h3 class="h-4 w-4" />
                </button>

                <span class="mx-0.5 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>

                <button type="button" @click="toggleBold()" title="{{ __('Bold') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeBold }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-bold">
                    <flux:icon.bold class="h-4 w-4" />
                </button>
                <button type="button" @click="toggleItalic()" title="{{ __('Italic') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeItalic }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-italic">
                    <flux:icon.italic class="h-4 w-4" />
                </button>
                <button type="button" @click="toggleUnderline()" title="{{ __('Underline') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeUnderline }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-underline">
                    <flux:icon.underline class="h-4 w-4" />
                </button>
                <button type="button" @click="toggleStrike()" title="{{ __('Strikethrough') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeStrike }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-strike">
                    <flux:icon.strikethrough class="h-4 w-4" />
                </button>

                <span class="mx-0.5 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>

                <button type="button" @click="setLink()" title="{{ __('Link') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeLink }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-link">
                    <flux:icon.link class="h-4 w-4" />
                </button>
                <button type="button" @click="openMediaManager()" title="{{ __('Image') }}" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-image">
                    <flux:icon.photo class="h-4 w-4" />
                </button>

                <span class="mx-0.5 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>

                <button type="button" @click="toggleBlockquote()" title="{{ __('Quote') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeQuote }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-quote">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" class="h-4 w-4"><path d="M4.5 5.5c-1.1 0-2 .9-2 2v4c0 1.1.9 2 2 2h2.2c.1 1.5-.7 2.6-2.2 3.3-.4.2-.5.7-.3 1 .2.4.7.5 1 .3 2.4-1.1 3.6-3 3.6-5.6v-5c0-1.1-.9-2-2-2h-2.3zm8 0c-1.1 0-2 .9-2 2v4c0 1.1.9 2 2 2h2.2c.1 1.5-.7 2.6-2.2 3.3-.4.2-.5.7-.3 1 .2.4.7.5 1 .3 2.4-1.1 3.6-3 3.6-5.6v-5c0-1.1-.9-2-2-2h-2.3z" /></svg>
                </button>
                <button type="button" @click="toggleCodeBlock()" title="{{ __('Code block') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeCode }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-code">
                    <flux:icon.code-bracket class="h-4 w-4" />
                </button>

                <span class="mx-0.5 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>

                <button type="button" @click="toggleOrderedList()" title="{{ __('Numbered list') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeOl }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-ol">
                    <flux:icon.numbered-list class="h-4 w-4" />
                </button>
                <button type="button" @click="toggleBulletList()" title="{{ __('Bullet list') }}" :class="{ 'bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400': activeUl }" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-ul">
                    <flux:icon.list-bullet class="h-4 w-4" />
                </button>

                <span class="mx-0.5 h-5 w-px bg-zinc-200 dark:bg-zinc-700"></span>

                <button type="button" @click="clearFormatting()" title="{{ __('Clear formatting') }}" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700" data-test="service-editor-clear">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" class="h-4 w-4"><path d="M4 16h6" stroke-linecap="round" /><text x="7" y="13" fill="currentColor" stroke="none" font-size="11" font-family="ui-sans-serif, system-ui" font-weight="600">A</text><path d="M5.5 5l9 8" stroke-linecap="round" /></svg>
                </button>
                </div>
            </div>
            @error('bodyHtml')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="service-editor-body-error">{{ $message }}</p>
            @enderror

            {{-- The MEDIA MANAGER. The toolbar's image button opens it
                 ($wire.set('showMedia') from the Alpine scope), so it
                 lives INSIDE the editor's Alpine scope -- the same
                 instance that holds the Tiptap reference. The grid is
                 the ACTING PERSONA's media library
                 (spatie/laravel-medialibrary); a pick is inserted at
                 the selection the editor kept. --}}
            <flux:modal wire:model="showMedia" class="w-full max-w-2xl" data-test="service-media-modal">
                <div class="space-y-4">
                    <div>
                        <flux:heading size="lg">{{ __('Media library') }}</flux:heading>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('Upload an image or pick one you already have. It is inserted where the cursor was.') }}
                        </p>
                    </div>

                    {{-- The upload field. `wire:model` uploads the
                         file through Livewire and the server adds
                         it to the persona's library
                         (`updatedMediaFile()`); the grid re-renders
                         with the new row. The label is the
                         dropzone. --}}
                    <label
                        class="flex cursor-pointer flex-col items-center gap-1.5 rounded-lg border border-dashed border-zinc-300 bg-zinc-50 px-4 py-6 text-center transition hover:border-rose-300 hover:bg-rose-50/50 dark:border-zinc-600 dark:bg-zinc-800/50 dark:hover:border-rose-800 dark:hover:bg-rose-950/30"
                        data-test="service-media-dropzone"
                    >
                        <flux:icon.arrow-up-tray class="h-5 w-5 text-zinc-400" />
                        <span class="text-sm font-medium">{{ __('Upload an image') }}</span>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('JPEG, PNG or WebP — it lands in this persona’s media library, ready to reuse.') }}
                        </span>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            wire:model="mediaFile"
                            class="sr-only"
                            data-test="service-media-upload-input"
                        />
                    </label>

                    <p class="text-xs text-zinc-500 dark:text-zinc-400" wire:loading wire:target="mediaFile" x-cloak data-test="service-media-uploading">
                        {{ __('Uploading…') }}
                    </p>

                    @error('mediaFile')
                        <p class="text-sm text-rose-600 dark:text-rose-400" data-test="service-media-error">{{ $message }}</p>
                    @enderror

                    {{-- The library grid. A row is a SELECT button
                         (the pick) with a small DELETE button on
                         top of the thumb -- two separate controls,
                         so a delete never doubles as a pick. The
                         selection highlight is Alpine state (a
                         single assignment + an object literal --
                         both CSP-parseable). --}}
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" data-test="service-media-grid">
                        @forelse ($this->mediaItems as $item)
                            <div class="relative" data-test="service-media-item">
                                <button
                                    type="button"
                                    @click="selectedMedia = {{ $item['id'] }}"
                                    class="group block w-full overflow-hidden rounded-md border border-zinc-200 transition focus-visible:ring-2 focus-visible:ring-rose-500 dark:border-zinc-700"
                                    :class="{ 'ring-2 ring-rose-500 border-rose-500': selectedMedia === {{ $item['id'] }} }"
                                    :aria-pressed="selectedMedia === {{ $item['id'] }} ? 'true' : 'false'"
                                    data-test="service-media-pick"
                                >
                                    <img
                                        src="{{ $item['url'] }}"
                                        alt="{{ $item['name'] }}"
                                        class="aspect-square w-full bg-zinc-100 object-cover dark:bg-zinc-800"
                                    />
                                    <span class="block truncate px-1.5 py-1 text-left text-xs text-zinc-500 dark:text-zinc-400" title="{{ $item['name'] }}">
                                        {{ $item['size'] }}
                                    </span>
                                </button>
                                <button
                                    type="button"
                                    wire:click="deleteMedia({{ $item['id'] }})"
                                    wire:confirm="{{ __('Remove this image from the media library? Pages that already use it will lose it.') }}"
                                    class="absolute right-1 top-1 rounded-md bg-black/60 p-1 text-white transition hover:bg-rose-600 focus-visible:ring-2 focus-visible:ring-rose-500"
                                    title="{{ __('Remove from library') }}"
                                    data-test="service-media-delete"
                                >
                                    <flux:icon.trash class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        @empty
                            <p class="col-span-full py-6 text-center text-sm text-zinc-500 dark:text-zinc-400" data-test="service-media-empty">
                                {{ __('No images yet. Upload the first one above.') }}
                            </p>
                        @endforelse
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('The library belongs to the persona you are acting as.') }}
                        </p>
                        <div class="flex items-center gap-2">
                            <flux:button
                                variant="ghost"
                                x-on:click="$wire.set('showMedia', false)"
                                data-test="service-media-close"
                            >
                                <flux:icon.x-mark class="h-4 w-4" />
                                {{ __('Close') }}
                            </flux:button>
                            {{-- x-bind (NOT the Blaze `:attr` -- on a
                                 flux component that would compile to
                                 PHP): Alpine toggles the disabled
                                 state from the selection. --}}
                            <flux:button
                                variant="primary"
                                @click="insertSelected()"
                                x-bind:disabled="selectedMedia === null"
                                data-test="service-media-insert"
                            >
                                <flux:icon.arrow-down-tray class="h-4 w-4" />
                                {{ __('Insert') }}
                            </flux:button>
                        </div>
                    </div>
                </div>
            </flux:modal>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="isPublic" class="rounded" data-test="service-editor-is-public" />
                <span>{{ __('Public') }}</span>
            </label>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('A private service is a draft: only you and the other managers can see it.') }}
            </p>
        </div>

        <div class="flex justify-end gap-2">
            <a
                href="{{ url()->previous() }}"
                wire:navigate
                class="inline-flex items-center rounded-md border border-zinc-200 bg-zinc-50 px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                data-test="service-editor-cancel"
            >
                {{ __('Cancel') }}
            </a>
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-medium text-white hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2"
                wire:loading.attr="disabled"
                wire:target="save"
                data-test="service-editor-save"
            >
                <flux:icon.check class="h-4 w-4" wire:loading.remove wire:target="save" />
                <span wire:loading.remove wire:target="save">{{ __('Save service') }}</span>
                <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
            </button>
        </div>
    </form>
</div>
