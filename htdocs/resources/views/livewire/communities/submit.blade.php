{{-- Community post submission form. Mounted
     at `/c/{community:slug}/submit`. Auth-
     only.

     The form has a kind picker, title field,
     body / URL / caption depending on kind,
     and optional flair / pinned track /
     pinned article fields. The kind radio
     buttons are conditionally rendered based
     on the community's `allow_*_posts`
     settings. --}}

<div class="mx-auto w-full max-w-2xl space-y-6" data-test="community-submit">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-submit-title">
            Create a post in c/{{ $community->slug }}
        </h1>
    </header>

    <form wire:submit="save" class="space-y-4" data-test="community-submit-form">
        <fieldset class="space-y-2">
            <legend class="block text-sm font-medium">Post kind</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($allowedKinds as $kindOption)
                    <label class="inline-flex items-center gap-2 rounded border border-zinc-200 bg-white px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                        <input
                            type="radio"
                            wire:model.live="kind"
                            value="{{ $kindOption->value }}"
                            data-test="community-submit-kind-{{ $kindOption->value }}"
                        >
                        {{ $kindOption->label() }}
                    </label>
                @endforeach
            </div>
            @error('kind')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </fieldset>

        <div class="space-y-2">
            <label for="post-title" class="block text-sm font-medium">Title <span class="text-zinc-400">(optional)</span></label>
            <input
                id="post-title"
                type="text"
                wire:model="title"
                maxlength="300"
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="community-submit-title-input"
            >
            @error('title')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        @if ($kind === 'text')
            <div class="space-y-2">
                <label for="post-body" class="block text-sm font-medium">Body <span class="text-red-500">*</span></label>
                <textarea
                    id="post-body"
                    wire:model="body"
                    rows="10"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base font-mono text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="community-submit-body-input"
                ></textarea>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Markdown is supported.</p>
                @error('body')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @elseif ($kind === 'link')
            <div class="space-y-2">
                <label for="post-link" class="block text-sm font-medium">URL <span class="text-red-500">*</span></label>
                <input
                    id="post-link"
                    type="url"
                    wire:model="linkUrl"
                    maxlength="2000"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    placeholder="https://example.com/article"
                    data-test="community-submit-link-input"
                >
                @error('linkUrl')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @elseif ($kind === 'image')
            {{-- Image upload field. Livewire's
                 WithFileUploads moves the file
                 to a temp location on the
                 client request; the actual
                 `storeAs()` to the public disk
                 happens in Submit::save(). The
                 field shows a preview area when
                 a file is selected so the user
                 can confirm they picked the
                 right one before submitting. --}}
            <div class="space-y-2">
                <label for="post-image" class="block text-sm font-medium">Image <span class="text-red-500">*</span></label>
                <input
                    id="post-image"
                    type="file"
                    wire:model="image"
                    accept="image/jpeg,image/png"
                    class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                    data-test="community-submit-image-input"
                >
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    JPEG or PNG, up to 10 MB.
                </p>
                <div
                    wire:loading
                    wire:target="image"
                    class="text-xs text-zinc-500 dark:text-zinc-400"
                >Uploading…</div>
                @if ($image)
                    <div class="mt-2" data-test="community-submit-image-preview">
                        <img
                            src="{{ $image->temporaryUrl() }}"
                            alt="Image preview"
                            class="max-h-64 rounded-md border border-zinc-200 dark:border-zinc-700"
                        >
                    </div>
                @endif
                @error('image')
                    <p class="text-sm text-red-600" data-test="community-submit-image-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label for="post-caption" class="block text-sm font-medium">Caption <span class="text-zinc-400">(optional)</span></label>
                <textarea
                    id="post-caption"
                    wire:model="body"
                    rows="4"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="community-submit-caption-input"
                ></textarea>
                @error('body')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if ($community->allowPostFlair())
            <div class="space-y-2">
                <label for="post-flair" class="block text-sm font-medium">Flair <span class="text-zinc-400">(optional)</span></label>
                <input
                    id="post-flair"
                    type="text"
                    wire:model="flair"
                    maxlength="64"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    placeholder="e.g. Announcement, Question"
                    data-test="community-submit-flair-input"
                >
            </div>
        @endif

        <div class="flex items-center gap-3">
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-600"
                data-test="community-submit-submit"
            >
                <flux:icon.paper-airplane class="h-4 w-4" />
                {{ __('Post') }}
            </button>
            <a
                href="{{ route('communities.show', ['community' => $community->slug]) }}"
                class="text-sm text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
            >
                Cancel
            </a>
        </div>
    </form>
</div>
