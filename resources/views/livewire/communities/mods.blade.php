{{-- Public mod list for a community. Stub
     for Phase 6 (full implementation
     includes search, pagination, role
     sort). --}}

<div class="mx-auto w-full max-w-2xl space-y-4" data-test="community-mods">
    <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-mods-title">
        Moderators of c/{{ $community->slug }}
    </h1>

    <ul class="space-y-2">
        @foreach ($mods as $mod)
            <li class="flex items-center justify-between rounded border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-mods-row">
                <a
                    href="{{ route('profile.show', ['user' => $mod->user->username]) }}"
                    class="hover:underline"
                >
                    @u{{ $mod->user->username }}
                </a>
                <span class="rounded bg-zinc-100 px-2 py-0.5 text-xs uppercase tracking-wide text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300">
                    {{ $mod->role }}
                </span>
            </li>
        @endforeach
    </ul>
</div>
