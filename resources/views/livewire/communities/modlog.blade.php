{{-- Mod log. Stub for Phase 6. --}}

<div class="mx-auto w-full max-w-3xl space-y-4" data-test="community-modlog">
    <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-modlog-title">
        Mod log &mdash; c/{{ $community->slug }}
    </h1>

    @if ($entries->isEmpty())
        <div class="rounded border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700" data-test="community-modlog-empty">
            No mod actions yet.
        </div>
    @else
        <ul class="space-y-2">
            @foreach ($entries as $entry)
                <li class="rounded border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-modlog-row">
                    <div class="text-sm">
                        <strong>{{ $entry->action->label() }}</strong>
                        by
                        <a
                            href="{{ route('profile.show', ['user' => $entry->actor->username]) }}"
                            class="hover:underline"
                        >@u{{ $entry->actor->username }}</a>
                        <span class="text-xs text-zinc-500">&middot; {{ $entry->created_at->diffForHumans() }}</span>
                    </div>
                    @if ($entry->reason)
                        <p class="mt-1 text-xs text-zinc-500">&ldquo;{{ $entry->reason }}&rdquo;</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
