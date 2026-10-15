<div>
    <div class="mx-auto w-full max-w-[1240px]">
        <flux:heading size="xl">{{ __('Upload a track') }}</flux:heading>
        <flux:subheading>{{ __('Audio file plus optional cover image. Files are processed in the background; you will be taken to your track page immediately.') }}</flux:subheading>

        <form wire:submit="save" class="mt-6 mb-20 space-y-6 rounded-lg border border-zinc-200 p-6 dark:border-zinc-700">
            <flux:field>
                <flux:label>{{ __('Audio file') }}</flux:label>
                <input
                    type="file"
                    wire:model="audio"
                    accept="audio/mpeg,audio/mp4,audio/ogg,audio/wav,audio/x-wav,audio/webm,audio/flac"
                    class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:bg-white dark:file:text-zinc-900 dark:hover:file:bg-zinc-200"
                />
                <flux:error name="audio" />
                <flux:description>
                    {{ __('Max') }} {{ \App\Support\HumanFileSize::forHumans((int) config('media.audio.max_bytes')) }}.
                    {{ __('Accepted formats') }}: mp3, m4a, ogg, wav, webm, flac.
                    @if ((int) ini_get('upload_max_filesize') < ((int) config('media.audio.max_bytes') / 1024 / 1024))
                        <span class="mt-1 block rounded-md border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200" data-test="php-ini-warning">
                            {{ __('PHP') }} <code class="font-mono">upload_max_filesize</code> = {{ ini_get('upload_max_filesize') }}.
                            {{ __('Bump it (and') }} <code class="font-mono">post_max_size</code>{{ __(') in php.ini to allow larger audio files.') }}
                        </span>
                    @endif
                </flux:description>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Cover image (optional)') }}</flux:label>
                <input
                    type="file"
                    wire:model="cover"
                    accept="image/jpeg,image/png"
                    class="block w-full text-sm text-zinc-900 file:mr-4 file:rounded-md file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-zinc-800 dark:text-zinc-100 dark:file:text-white dark:hover:file:bg-zinc-200"
                />
                <flux:error name="cover" />
                <flux:description>
                    {{ __('Max') }} {{ \App\Support\HumanFileSize::forHumans((int) config('media.cover.max_bytes')) }}.
                    {{ __('JPEG or PNG.') }}
                </flux:description>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Title') }}</flux:label>
                <flux:input wire:model="title" required maxlength="255" />
                <flux:error name="title" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Description') }}</flux:label>
                <flux:textarea wire:model="description" rows="3" maxlength="5000" />
                <flux:error name="description" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Tags') }}</flux:label>
                <flux:input wire:model="tags" placeholder="lofi, chill, instrumental" maxlength="255" />
                <flux:description>{{ __('Comma-separated. Duplicates and whitespace are stripped.') }}</flux:description>
                <flux:error name="tags" />
            </flux:field>

            <flux:field>
                <flux:checkbox wire:model="isPublic" :checked="$isPublic" />
                <flux:label>{{ __('Public') }}</flux:label>
                <flux:description>{{ __('Unlisted and private tracks are post-MVP features.') }}</flux:description>
            </flux:field>

            <div class="flex items-center justify-end gap-3">
                <flux:button variant="ghost" :href="route('home')" wire:navigate>{{ __('Cancel') }}</flux:button>
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled">
                    <span wire:loading.remove>{{ __('Upload') }}</span>
                    <span wire:loading>{{ __('Uploading…') }}</span>
                </flux:button>
            </div>
        </form>
    </div>
</div>