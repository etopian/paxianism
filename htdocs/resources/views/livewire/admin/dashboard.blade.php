{{-- The admin overview page.

     A read-only summary: the counters at the top and the five most
     recent accounts underneath. Every number comes from the server
     (`App\Livewire\Admin\Dashboard`), so the page needs no extra
     round trip. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Admin') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('An overview of the accounts and the content of the platform.') }}
            </p>
        </div>
    </header>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8" data-test="admin-stats">
        @foreach ([
            'users' => __('Users'),
            'artists' => __('Artists'),
            'staff' => __('Staff'),
            'disabled' => __('Suspended'),
            'tracks' => __('Tracks'),
            'playlists' => __('Playlists'),
            'personas' => __('Personas'),
            'blocked' => __('Blocked'),
        ] as $key => $label)
            <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums" data-test="admin-stat-{{ $key }}">
                    {{ number_format($stats[$key]) }}
                </p>
            </div>
        @endforeach
    </div>

    <section class="space-y-3">
        <x-section-heading icon="users">{{ __('Newest accounts') }}</x-section-heading>

        @if ($recentUsers->isEmpty())
            <p class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                {{ __('There are no accounts yet.') }}
            </p>
        @else
            <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900" data-test="admin-recent-users">
                @foreach ($recentUsers as $user)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <flux:avatar :initials="$user->initials()" size="sm" />

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                            <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                {{ '@'.$user->username }} &middot; {{ $user->created_at?->diffForHumans() }}
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center justify-end gap-1">
                            @foreach ($user->roles as $role)
                                <span
                                    class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                    data-test="admin-role-badge"
                                >
                                    {{ $role->display_name ?? $role->name }}
                                </span>
                            @endforeach

                            @if ($user->isDisabled())
                                <span
                                    class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-300"
                                    data-test="admin-disabled-badge"
                                >
                                    {{ __('Suspended') }}
                                </span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div>
                <a
                    href="{{ route('admin.users') }}"
                    wire:navigate
                    class="text-sm font-medium underline"
                >
                    {{ __('Manage all the accounts') }}
                </a>
            </div>
        @endif
    </section>
</div>
