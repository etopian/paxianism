{{-- The admin panel layout.

     It is the in-app layout (`layouts/app.blade.php`) with the
     panel's navigation moved into a proper LEFT side panel.

     The side panel is Flux's own `<flux:sidebar>` -- the theme's
     built-in sidebar -- with `<flux:sidebar.nav>`,
     `<flux:sidebar.group>` and `<flux:sidebar.item>`. No
     hand-rolled markup.

     THE GRID GOTCHA (see AGENTS.md): Flux turns any element with a
     direct `flux:main` child into a CSS grid with the named areas
     "header / sidebar / main / aside". The BODY is that element
     here, so:

       - the app header (a plain `<header>`) lands in the "header"
         row -- it declares `[grid-area:header]` explicitly, which
         is why it is not squeezed into the sidebar column,
       - the `<flux:sidebar>` declares `[grid-area:sidebar]` and
         spans the two rows below the header,
       - the `<flux:main>` declares `[grid-area:main]`.

     Both the sidebar and the main content are therefore DIRECT
     children of the body -- they are rendered by the slot of
     `<x-layouts::app.header>`, which is where the body lives.

     `sticky` makes the panel follow the scroll (Flux measures its
     own offset and pins it below the header). The `!max-h-` class
     wins over the inline `max-height` Flux sets, so the panel stops
     above the fixed player bar at the bottom of the page.

     On small screens the panel becomes an off-canvas drawer
     (`collapsible="mobile"`); the toggle lives in the mobile bar
     above the content. --}}
<x-layouts::app.header :title="$title ?? null">
    <flux:sidebar
        sticky
        collapsible="mobile"
        data-test="admin-sidebar"
        class="!max-h-[calc(100dvh-3.5rem-var(--player-height,3rem)-0.5rem)] border-e border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900"
    >
        <flux:sidebar.header>
            <div class="flex items-center gap-2 ps-1">
                <flux:icon name="cog-6-tooth" class="size-5 text-zinc-500 dark:text-zinc-400" />
                <span class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">
                    {{ __('Admin') }}
                </span>
            </div>
        </flux:sidebar.header>

        <flux:sidebar.nav>
            <flux:sidebar.group :heading="__('Panel')" class="grid">
                <flux:sidebar.item
                    icon="squares-2x2"
                    :href="route('admin.dashboard')"
                    :current="request()->routeIs('admin.dashboard')"
                    wire:navigate
                    data-test="admin-nav-dashboard"
                >
                    {{ __('Overview') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="users"
                    :href="route('admin.users')"
                    :current="request()->routeIs('admin.users')"
                    wire:navigate
                    data-test="admin-nav-users"
                >
                    {{ __('Users') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="identification"
                    :href="route('admin.personas')"
                    :current="request()->routeIs('admin.personas')"
                    wire:navigate
                    data-test="admin-nav-personas"
                >
                    {{ __('Personas') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="shield-check"
                    :href="route('admin.roles')"
                    :current="request()->routeIs('admin.roles')"
                    wire:navigate
                    data-test="admin-nav-roles"
                >
                    {{ __('Roles') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="clock"
                    :href="route('admin.processing')"
                    :current="request()->routeIs('admin.processing')"
                    wire:navigate
                    data-test="admin-nav-processing"
                >
                    {{ __('Processing tracks') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="sparkles"
                    :href="route('admin.promoted')"
                    :current="request()->routeIs('admin.promoted')"
                    wire:navigate
                    data-test="admin-nav-promoted"
                >
                    {{ __('Front page tracks') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="fire"
                    :href="route('admin.trending')"
                    :current="request()->routeIs('admin.trending')"
                    wire:navigate
                    data-test="admin-nav-trending"
                >
                    {{ __('Trending albums') }}
                </flux:sidebar.item>
            </flux:sidebar.group>
        </flux:sidebar.nav>

        <flux:spacer />

        <flux:sidebar.nav>
            <flux:sidebar.group :heading="__('Elsewhere')" class="grid">
                <flux:sidebar.item
                    icon="arrow-left"
                    :href="route('home')"
                    wire:navigate
                    data-test="admin-nav-back"
                >
                    {{ __('Back to the app') }}
                </flux:sidebar.item>

                @can('create', \App\Models\Role::class)
                    {{-- The panel that ships with the Laratrust
                         package. It manages the same roles and
                         permissions, but with the package's own
                         interface -- and it is reserved for the
                         super admins. --}}
                    <flux:sidebar.item
                        icon="wrench"
                        :href="url('/admin/laratrust/roles-assignment')"
                        :current="request()->routeIs('laratrust.*')"
                        data-test="admin-nav-laratrust-panel"
                    >
                        {{ __('Laratrust panel') }}
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.group>
        </flux:sidebar.nav>
    </flux:sidebar>

    <flux:main class="pb-[calc(var(--player-height,3rem)+0.5rem)]">
        {{-- The drawer toggle. Only on small screens: from `lg` up
             the panel is always visible in the left column. --}}
        <div class="mb-4 flex items-center gap-2 lg:hidden" data-test="admin-mobile-bar">
            <flux:sidebar.toggle icon="bars-3" />

            <span class="text-sm font-medium text-zinc-600 dark:text-zinc-300">
                {{ __('Admin') }}
            </span>
        </div>

        {{ $slot }}
    </flux:main>
</x-layouts::app.header>
