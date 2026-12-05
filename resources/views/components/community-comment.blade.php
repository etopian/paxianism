{{-- Single community comment. Used in the
     post page's comment thread. Recursive:
     the `replies` relation is iterated
     and each reply is rendered as a
     nested <x-community-comment>.

     Props:
       - $comment   -- the CommunityComment
                       model (with `replies`
                       preloaded by the
                       caller)
       - $post      -- the parent post
       - $community -- the parent community
                       (passed in so we
                       don't refetch) --}}

@props([
    'comment',
    'post',
    'community',
])

@php
    /** @var \App\Models\CommunityComment $comment */
    /** @var \App\Models\CommunityPost $post */
    /** @var \App\Models\Community $community */
@endphp

<article
    class="rounded-md border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800"
    data-test="community-comment"
    data-comment-id="{{ $comment->id }}"
    data-depth="{{ $comment->depth }}"
>
    <div class="flex gap-2">
        <div class="flex flex-col items-center gap-1 text-xs" data-test="community-comment-vote-controls">
            @auth
                <button
                    type="button"
                    wire:click="voteComment({{ $comment->id }}, 1)"
                    @class([
                        'rounded p-0.5 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                        'text-rose-500' => $comment->personaVote(\App\Support\ActingPersona::current()) === 1,
                        'text-zinc-400' => $comment->personaVote(\App\Support\ActingPersona::current()) !== 1,
                    ])
                    aria-label="Upvote comment"
                    data-test="community-comment-upvote"
                ><flux:icon.arrow-up class="h-4 w-4" /></button>
            @endauth

            <span class="font-semibold" data-test="community-comment-score">{{ $comment->score }}</span>

            @auth
                <button
                    type="button"
                    wire:click="voteComment({{ $comment->id }}, -1)"
                    @class([
                        'rounded p-0.5 hover:bg-zinc-100 dark:hover:bg-zinc-700',
                        'text-blue-500' => $comment->personaVote(\App\Support\ActingPersona::current()) === -1,
                        'text-zinc-400' => $comment->personaVote(\App\Support\ActingPersona::current()) !== -1,
                    ])
                    aria-label="Downvote comment"
                    data-test="community-comment-downvote"
                ><flux:icon.arrow-down class="h-4 w-4" /></button>
            @endauth
        </div>

        <div class="min-w-0 flex-1 space-y-2">
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                <a
                    href="{{ route('persona.show', ['persona' => $comment->persona->slug]) }}"
                    class="hover:underline"
                >{{ $comment->persona->name }}</a>
                &middot;
                {{ $comment->created_at->diffForHumans() }}
            </div>

            @if ($comment->isRemoved())
                <p class="text-sm italic text-zinc-500" data-test="community-comment-removed">[removed]</p>
            @else
                <p class="whitespace-pre-wrap text-sm" data-test="community-comment-body">{{ $comment->body }}</p>
            @endif

            <div class="flex items-center gap-3 text-xs">
                @auth
                    @if (! $community->userIsBanned(auth()->user()) && $community->allowComments() && ! $post->is_locked && $comment->depth < $community->commentMaxDepth())
                        <button
                            type="button"
                            wire:click="startReply({{ $comment->id }})"
                            class="inline-flex items-center gap-1 text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-200"
                            data-test="community-comment-reply"
                        >
                            <flux:icon.chat-bubble-left class="h-3.5 w-3.5" />
                            {{ __('Reply') }}
                        </button>
                    @endif
                @endauth
            </div>

            @if (($replyToCommentId ?? null) === $comment->id)
                <form wire:submit="postReply({{ $comment->id }})" class="mt-2 space-y-2" data-test="community-comment-reply-form">
                    <textarea
                        wire:model="replyBody"
                        rows="2"
                        maxlength="2000"
                        class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                        placeholder="Write a reply..."
                    ></textarea>
                    @error('replyBody')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            wire:click="cancelReply"
                            class="inline-flex items-center gap-1 text-xs text-zinc-500 hover:text-zinc-700"
                        >
                            <flux:icon.x-mark class="h-3.5 w-3.5" />
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1 rounded-md bg-rose-500 px-3 py-1 text-xs font-semibold text-white hover:bg-rose-600"
                            data-test="community-comment-reply-submit"
                        >
                            <flux:icon.paper-airplane class="h-3.5 w-3.5" />
                            {{ __('Reply') }}
                        </button>
                    </div>
                </form>
            @endif

            @if ($comment->replies->isNotEmpty())
                <div class="mt-2 space-y-2 border-l-2 border-zinc-200 pl-3 dark:border-zinc-700" data-test="community-comment-replies">
                    @foreach ($comment->replies as $reply)
                        <x-community-comment :comment="$reply" :post="$post" :community="$community" />
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</article>
