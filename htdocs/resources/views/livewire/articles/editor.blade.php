{{-- Article editor. Long-form markdown
     editor for creating and editing an
     Article.

     Layout: a single-column form on
     mobile, a two-column split (form
     left, preview right) on
     `lg:`. The "Body" / "Preview" tab
     pair (above the markdown field)
     swaps the form for the preview on
     mobile / narrow viewports where
     the side-by-side layout doesn't
     fit. --}}

<div class="mx-auto w-full max-w-[1100px] space-y-6" data-test="article-editor">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="article-editor-title">
            {{ $article ? 'Edit article' : 'New article' }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            Write in markdown. The article can be text-only, image-only, or a mix of both.
        </p>
    </header>

    <form
        wire:submit="save"
        class="space-y-4"
        x-data="{ activeTab: 'write' }"
        data-test="article-editor-form"
    >
        <div class="space-y-2">
            <label for="article-title" class="block text-sm font-medium">Title</label>
            <input
                id="article-title"
                type="text"
                wire:model="title"
                maxlength="255"
                required
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="article-editor-title-input"
            />
            @error('title')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="article-editor-title-error">{{ $message }}</p>
            @enderror
        </div>

        {{-- The PINNED TRACK. An article can be written about ANY
             track on the site -- the pinned track is a reference,
             not a possession -- so the picker offers the whole
             catalogue and it is searchable. --}}
        <div class="space-y-2" data-test="article-editor-track-picker">
            <label for="article-track-search" class="block text-sm font-medium">
                {{ __('Pinned track (optional)') }}
            </label>

            @if ($this->pinnedTrack !== null)
                {{-- The pinned track --}}
                <div
                    class="flex items-center gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-2 dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="article-editor-track-pinned"
                >
                    @if ($this->pinnedTrack->cover_image_path)
                        <img
                            src="{{ $this->pinnedTrack->coverThumbUrl() }}"
                            alt=""
                            class="h-10 w-10 shrink-0 rounded object-cover"
                        />
                    @else
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-500 dark:bg-zinc-700">
                            <flux:icon.musical-note class="h-4 w-4" />
                        </span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100" data-test="article-editor-track-pinned-title">
                            {{ $this->pinnedTrack->title }}
                        </p>
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $this->pinnedTrack->persona->name }}
                        </p>
                    </div>
                    <flux:button
                        type="button"
                        icon="x-mark"
                        size="sm"
                        variant="ghost"
                        class="shrink-0 whitespace-nowrap"
                        wire:click="clearTrack"
                        wire:loading.attr="disabled"
                        wire:target="clearTrack"
                        data-test="article-editor-track-clear"
                    >
                        {{ __('Remove') }}
                    </flux:button>
                </div>
            @else
                {{-- The search + the results --}}
                <input
                    id="article-track-search"
                    type="search"
                    wire:model.live.debounce.300ms="trackSearch"
                    placeholder="{{ __('Search the tracks') }}"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-700 placeholder-zinc-400 focus:border-rose-500 focus:ring-rose-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                    data-test="article-editor-track-search"
                />

                @if (count($this->trackResults) > 0)
                    <ul
                        class="max-h-48 divide-y divide-zinc-100 overflow-y-auto rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700"
                        data-test="article-editor-track-results"
                    >
                        @foreach ($this->trackResults as $track)
                            <li>
                                <button
                                    type="button"
                                    wire:click="pinTrack({{ (int) $track->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="pinTrack"
                                    class="flex w-full items-center gap-3 px-3 py-2 text-left transition hover:bg-zinc-50 dark:hover:bg-zinc-800"
                                    data-test="article-editor-track-option"
                                >
                                    @if ($track->cover_image_path)
                                        <img
                                            src="{{ $track->coverThumbUrl() }}"
                                            alt=""
                                            class="h-8 w-8 shrink-0 rounded object-cover"
                                        />
                                    @else
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-zinc-200 text-zinc-500 dark:bg-zinc-700">
                                            <flux:icon.musical-note class="h-3.5 w-3.5" />
                                        </span>
                                    @endif
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                            {{ $track->title }}
                                        </span>
                                        <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                                            {{ $track->persona->name }}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p
                        class="rounded-md border border-dashed border-zinc-200 p-3 text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                        data-test="article-editor-track-empty"
                    >
                        {{ __('No track matches your search.') }}
                    </p>
                @endif
            @endif

            @error('trackId')
                <p class="text-sm text-rose-600 dark:text-rose-400" data-test="article-editor-track-error">{{ $message }}</p>
            @enderror
        </div>

        <div
            class="space-y-2"
            x-data="articleEditor()"
        >
            <div class="flex items-center justify-between border-b border-zinc-200 dark:border-zinc-700" role="tablist">
                <div class="flex">
                    <button
                        type="button"
                        role="tab"
                        x-on:click="activeTab = 'write'"
                        x-bind:aria-selected="activeTab === 'write' ? 'true' : 'false'"
                        data-test="article-editor-tab-write"
                        class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2 text-sm font-medium transition"
                        x-bind:class="activeTab === 'write'
                            ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                            : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                    >
                        <flux:icon.pencil-square class="h-4 w-4" />
                        {{ __('Write') }}
                    </button>
                    <button
                        type="button"
                        role="tab"
                        x-on:click="activeTab = 'preview'"
                        x-bind:aria-selected="activeTab === 'preview' ? 'true' : 'false'"
                        data-test="article-editor-tab-preview"
                        class="-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2 text-sm font-medium transition"
                        x-bind:class="activeTab === 'preview'
                            ? 'border-rose-500 text-rose-600 dark:text-rose-400'
                            : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'"
                    >
                        <flux:icon.eye class="h-4 w-4" />
                        {{ __('Preview') }}
                    </button>
                </div>

                {{-- Image upload: a small button
                     that opens a file picker. The
                     picked file is uploaded via
                     Livewire's WithFileUploads,
                     stored on the public disk and
                     inserted into the markdown at the
                     cursor position.

                     It used to be wired to `coverImage`,
                     so picking a file silently replaced
                     the article's cover and inserted
                     NOTHING into the body -- the button
                     did nothing the user could see. --}}
                <label
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    data-test="article-editor-insert-image"
                >
                    <input
                        type="file"
                        accept="image/jpeg,image/png"
                        class="hidden"
                        data-test="article-editor-image-input"
                        x-on:change="onImagePick($event)"
                        x-bind:disabled="uploadingImage"
                    />
                    <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <path d="M2 4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4Zm10.5 4.5L9 11l-2.5-3-3 4h9l-2-3.5Z"/>
                    </svg>
                    <span x-text="uploadingImage ? 'Uploading\u2026' : 'Insert image'">Insert image</span>
                </label>
            </div>

            {{-- The upload errors: the server-side ones come
                 from the error bag, the client-side ones from
                 the Alpine scope. --}}
            <p
                x-show="imageError"
                x-cloak
                class="text-xs text-rose-600 dark:text-rose-400"
                x-text="imageError"
                data-test="article-editor-image-client-error"
            ></p>
            @error('bodyImage')
                <p class="text-xs text-rose-600 dark:text-rose-400" data-test="article-editor-image-error">{{ $message }}</p>
            @enderror

            {{-- Write pane --}}
            <div
                role="tabpanel"
                x-show="activeTab === 'write'"
                class="space-y-2"
                data-test="article-editor-write-pane"
            >
                <textarea
                    id="article-body"
                    x-ref="body"
                    wire:model="bodyMarkdown"
                    rows="20"
                    maxlength="50000"
                    placeholder="Write in markdown. Use ![alt](url) to embed images."
                    x-on:input="rememberCaret()"
                    x-on:click="rememberCaret()"
                    x-on:keyup="rememberCaret()"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="article-editor-body"
                ></textarea>
                @error('bodyMarkdown')
                    <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            {{-- Preview pane. Renders the
                 markdown via the same
                 `MarkdownRenderer`
                 used on save. The renderer
                 is injected via the
                 `preview` computed property
                 so we don't have to roundtrip
                 through the server. --}}
            <div
                role="tabpanel"
                x-show="activeTab === 'preview'"
                x-cloak
                class="min-h-[300px] rounded-md border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900"
                data-test="article-editor-preview-pane"
            >
                <div
                    class="prose prose-zinc max-w-none dark:prose-invert"
                    data-test="article-editor-preview"
                >
                    {!! app(\App\Support\MarkdownRenderer::class)->render($bodyMarkdown) !!}
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="isPublic" class="rounded" data-test="article-editor-is-public" />
                <span>Public</span>
            </label>
        </div>

        <div class="flex justify-end gap-2">
            <a
                href="{{ url()->previous() }}"
                wire:navigate
                class="inline-flex items-center rounded-md border border-zinc-200 bg-zinc-50 px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700"
                data-test="article-editor-cancel"
            >
                Cancel
            </a>
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-medium text-white hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2"
                wire:loading.attr="disabled"
                wire:target="save"
                data-test="article-editor-save"
            >
                <flux:icon.check class="h-4 w-4" wire:loading.remove wire:target="save" />
                <span wire:loading.remove wire:target="save">Save</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </div>
    </form>
</div>
