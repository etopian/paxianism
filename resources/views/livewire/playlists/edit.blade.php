@php
    // An album is a release, a playlist is a curation. The page
    // is the same one -- only the wording and the release date
    // differ.
    $noun = $isAlbum ? __('album') : __('playlist');
@endphp
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold">
            @if ($playlist)
                {{ __('Edit :noun', ['noun' => $noun]) }}
            @else
                {{ __('New :noun', ['noun' => $noun]) }}
            @endif
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            @if ($isAlbum)
                {{ __('Update the album details. Add and remove tracks from the album page.') }}
            @else
                {{ __('Update the playlist details. Add and remove tracks from the playlist page.') }}
            @endif
        </p>
    </header>

    <form wire:submit="save" class="space-y-6 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:field>
            <flux:label>{{ __('Title') }}</flux:label>
            <flux:input wire:model="title" required maxlength="255" data-test="playlist-edit-title" />
            <flux:error name="title" />
        </flux:field>

        <flux:field>
            <flux:label>{{ __('Description') }}</flux:label>
            <flux:textarea wire:model="description" rows="3" maxlength="2000" />
            <flux:error name="description" />
        </flux:field>

        @if ($isAlbum)
            {{-- The release date. An album has one; a playlist
                 does not. --}}
            <flux:field>
                <flux:label>{{ __('Release date') }}</flux:label>
                <flux:input type="date" wire:model="releaseDate" data-test="album-edit-release-date" />
                <flux:error name="releaseDate" />
                <flux:description>{{ __('When the album came out.') }}</flux:description>
            </flux:field>
        @endif

        <flux:field>
            <flux:checkbox wire:model="isPublic" :checked="$isPublic" />
            <flux:label>{{ __('Public') }}</flux:label>
            <flux:description>{{ __('Anyone with the link can view public :noun.', ['noun' => $noun]) }}</flux:description>
        </flux:field>

        <div class="flex items-center justify-end gap-3">
            @if ($playlist)
                <a
                    href="{{ route($isAlbum ? 'albums.show' : 'playlists.show', ['persona' => $playlist->persona->slug, 'playlist' => $playlist->slug]) }}"
                    wire:navigate
                    class="rounded-md px-3 py-1.5 text-sm text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                >{{ __('Back to :noun', ['noun' => $noun]) }}</a>
            @else
                <a
                    href="{{ route('library.playlists') }}"
                    wire:navigate
                    class="rounded-md px-3 py-1.5 text-sm text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800"
                >{{ __('Cancel') }}</a>
            @endif

            <flux:button icon="check" variant="primary" type="submit" data-test="playlist-save">
                @if ($playlist)
                    {{ __('Save changes') }}
                @else
                    {{ __('Create :noun', ['noun' => $noun]) }}
                @endif
            </flux:button>
        </div>
    </form>
</div>
