{{-- The header's "More" popup.

     This is the view of `App\Livewire\Header\OverflowMenu` -- it
     is a Livewire component so a persona switch (a Livewire action
     on the personas page) re-renders the popup in place: the
     "View :persona" entry would otherwise keep naming the
     PREVIOUS persona until the next full page load.

     The root element is the `<flux:dropdown>` itself, so the menu
     items stay DIRECT children of `<flux:menu>` -- the menu aligns
     the icons of the items that have none with a direct-child
     selector, and a wrapper element would break it.

     Two groups:

       * Navigation -- the `overflow` items from
         `App\Navigation\MainMenu` (currently Dashboard and the
         Library pages). This is the same spec the bar renders, so
         adding a destination is a one-line change in MainMenu.
       * Account -- My personas, Settings, Log out.
         These depend on the signed-in user, so they are written
         out here rather than in the shared spec. "My profile"
         opens the persona list: a public identity is a PERSONA,
         and the account may hold several.

     Notifications are NOT here: they have their own bell in the
     bar (`x-app-header`), with a live unread count and a
     dropdown of the most recent notifications.

     The trigger is the avatar, which is the conventional place for
     "you plus everything else you can reach".

     Note: this replaces the old `x-desktop-user-menu` component,
     which only carried the account half and was rendered from the
     in-app header only. --}}
<flux:dropdown position="bottom" align="end">
    {{-- The audio storage quota of the account. It is a status
         row, not a destination, so it is a plain block in the
         menu (no link, no button). The numbers come from
         `App\Support\StorageQuota` -- the same service the
         upload guard uses. --}}
    @php
        $quota = new \App\Support\StorageQuota;
        $storageUsed = $quota->usedSeconds(auth()->user());
        $storageLimit = $quota->limitSeconds(auth()->user());
        $storagePercent = $storageLimit > 0
            ? min(100, (int) round($storageUsed / $storageLimit * 100))
            : 0;

        // A hairline so the meter is visible even when the account
        // has barely used anything.
        $storageBarWidth = $storageUsed > 0 ? max(2, $storagePercent) : 0;

        // The persona the account is ACTING as right now. Its
        // picture IS the top-right avatar (a persona owns the
        // public identity -- its avatar, its name, its page), and
        // its name labels the "View :persona" entry below.
        $actingPersona = auth()->user()->activePersona();
    @endphp

    <button
        type="button"
        class="flex items-center gap-1 rounded-full p-0.5 hover:bg-zinc-100 dark:hover:bg-zinc-800"
        aria-label="{{ __('Account menu') }}"
        data-test="header-overflow-trigger"
    >
        @if ($actingPersona?->avatar_path)
            {{-- The acting persona's profile picture, cache-busted
                 so a fresh upload shows up without a hard reload.
                 The accessible name stays on the BUTTON
                 (aria-label="Account menu"); the image is
                 decorative. --}}
            <flux:avatar
                :src="\App\Support\StorageUrl::public($actingPersona->avatar_path, $actingPersona->avatarVersion())"
                :alt="$actingPersona->name"
                size="sm"
                circle
            />
        @else
            <flux:avatar :initials="auth()->user()->initials()" size="sm" />
        @endif
        <flux:icon.chevron-down class="h-3.5 w-3.5 text-zinc-500 dark:text-zinc-400" />
    </button>

    <flux:menu>
        <flux:menu.item
            :href="route('personas.index')"
            icon="user"
            wire:navigate
            :aria-current="request()->routeIs('personas.*') ? 'page' : null"
            data-test="overflow-profile"
        >
            {{ __('My personas') }}
        </flux:menu.item>

        @if ($actingPersona !== null)
            <flux:menu.item
                :href="route('persona.show', ['persona' => $actingPersona])"
                icon="megaphone"
                wire:navigate
                :aria-current="request()->routeIs('persona.show') && request()->route('persona')?->slug === $actingPersona->slug ? 'page' : null"
                data-test="overflow-persona-page"
            >
                {{ __('View :persona', ['persona' => $actingPersona->name]) }}
            </flux:menu.item>
        @endif

        <flux:menu.separator />

        {{-- The overflow destinations from the shared spec. --}}
        @foreach (\App\Navigation\MainMenu::overflowItems() as $item)
            @continue(! \App\Navigation\MainMenu::isVisibleTo($item, true))
            @if (! empty($item['children']))
                {{-- A group (Library). The heading names it and the
                     children are the pages it contains. --}}
                <flux:menu.heading data-test="overflow-{{ $item['key'] }}-heading">{{ __($item['label']) }}</flux:menu.heading>
                @foreach ($item['children'] as $child)
                    <flux:menu.item
                        icon="{{ $child['icon'] }}"
                        :href="route($child['route'])"
                        :current="request()->routeIs($child['route'])"
                        :aria-current="request()->routeIs($child['route']) ? 'page' : null"
                        wire:navigate
                        data-test="overflow-{{ $child['key'] }}"
                    >
                        {{ __($child['label']) }}
                    </flux:menu.item>
                @endforeach
            @else
                <flux:menu.item
                    icon="{{ $item['icon'] }}"
                    :href="route($item['route'])"
                    :current="\App\Navigation\MainMenu::isCurrent($item)"
                    :aria-current="\App\Navigation\MainMenu::isCurrent($item) ? 'page' : null"
                    wire:navigate
                    data-test="overflow-{{ $item['key'] }}"
                >
                    {{ __($item['label']) }}
                </flux:menu.item>
            @endif
        @endforeach

        <flux:menu.separator />

        {{-- How much of the account's audio allowance is in use.
             A user who is close to the limit should be able to
             see it before an upload is refused. --}}
        <div class="px-3 py-2" data-test="overflow-storage">
            <div class="flex items-center justify-between gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon.musical-note class="size-3.5" />
                    {{ __('Audio storage') }}
                </span>
                <span class="tabular-nums" data-test="overflow-storage-usage">
                    @if ($storageLimit > 0)
                        {{ $quota->durationLabel($storageUsed) }} / {{ $quota->durationLabel($storageLimit) }}
                    @else
                        {{ $quota->durationLabel($storageUsed) }} / {{ __('Unlimited') }}
                    @endif
                </span>
            </div>

            @if ($storageLimit > 0)
                <div class="mt-1.5 h-1 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                    <div
                        class="h-full rounded-full {{ $storagePercent >= 90 ? 'bg-rose-600' : 'bg-rose-500' }}"
                        style="width: {{ $storageBarWidth }}%"
                        data-test="overflow-storage-bar"
                    ></div>
                </div>
            @endif
        </div>

        {{-- The uploads that are still being processed. A track
             whose waveform is not ready is hidden from every feed,
             so this is where the owner finds theirs. --}}
        <flux:menu.item
            icon="clock"
            :href="route('library.processing')"
            :current="request()->routeIs('library.processing')"
            :aria-current="request()->routeIs('library.processing') ? 'page' : null"
            wire:navigate
            data-test="overflow-processing"
        >
            {{ __('Processing') }}
        </flux:menu.item>

        {{-- The admin panel. Only for the accounts that hold the
             `view-admin` permission -- see
             `App\Enums\UserPermission` and the `view-admin` gate in
             `App\Providers\AppServiceProvider`. --}}
        @can('view-admin')
            <flux:menu.item
                icon="cog-6-tooth"
                :href="route('admin.dashboard')"
                :current="request()->routeIs('admin.*')"
                :aria-current="request()->routeIs('admin.*') ? 'page' : null"
                wire:navigate
                data-test="overflow-admin"
            >
                {{ __('Admin') }}
            </flux:menu.item>
        @endcan

        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate data-test="overflow-settings">
            {{ __('Settings') }}
        </flux:menu.item>

        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item
                as="button"
                type="submit"
                icon="arrow-right-start-on-rectangle"
                class="w-full cursor-pointer"
                data-test="logout-button"
            >
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
