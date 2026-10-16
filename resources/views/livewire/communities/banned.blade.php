{{-- Banned user list. Stub for Phase 6. --}}

<div class="mx-auto w-full max-w-3xl space-y-4" data-test="community-banned">
    <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-banned-title">
        Banned users &mdash; c/{{ $community->slug }}
    </h1>

    @if ($bans->isEmpty())
        <div class="rounded border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700" data-test="community-banned-empty">
            No active bans.
        </div>
    @else
        <ul class="space-y-2">
            @foreach ($bans as $ban)
                <li class="rounded border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-banned-row">
                    <div class="flex items-center justify-between gap-2">
                        <a
                            href="{{ route('profile.show', ['user' => $ban->user->username]) }}"
                            class="hover:underline"
                        >@u{{ $ban->user->username }}</a>
                        <span class="text-xs text-zinc-500">
                            banned by
                            <a
                                href="{{ route('profile.show', ['user' => $ban->banner->username]) }}"
                                class="hover:underline"
                            >@u{{ $ban->banner->username }}</a>
                            {{ $ban->created_at->diffForHumans() }}
                            @if ($ban->expires_at)
                                &middot; expires {{ $ban->expires_at->diffForHumans() }}
                            @else
                                &middot; permanent
                            @endif
                        </span>
                    </div>
                    @if ($ban->reason)
                        <p class="mt-1 text-xs text-zinc-500">&ldquo;{{ $ban->reason }}&rdquo;</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
