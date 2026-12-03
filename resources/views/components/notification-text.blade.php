{{-- The sentence a notification renders as.

     Shared by the notifications page and the header's
     notification dropdown, so the same notification always reads
     the same way in both places.

     The track URL is resolved from the LIVE track (see
     `App\Support\TrackUrl`), so a renamed owner or a deleted
     track never produces a broken link -- a deleted track is
     rendered as plain, struck-through text instead. --}}
@props([
    'notification',
    // The URL of the referenced track, resolved by the caller
    // (`$this->trackUrl(...)`). It is passed in rather than
    // looked up here so the caller keeps ONE cache for the whole
    // list -- the notifications page renders 25 of these.
    'trackUrl',
])

@php
    $data = $notification->data;
@endphp

@switch($data['type'] ?? '')
    @case('track_liked')
        <p>
            <a href="/u/{{ $data['actor_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            {{ __('liked your track') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @break
    @case('user_followed')
        <p>
            <a href="/u/{{ $data['actor_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            {{ __('started following you') }}
        </p>
        @break
    @case('track_commented')
        <p>
            <a href="/u/{{ $data['actor_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            {{ __('commented on') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @if (! empty($data['comment_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">"{{ $data['comment_excerpt'] }}"</p>
        @endif
        @break
    @case('track_reposted')
        <p>
            <a href="/u/{{ $data['actor_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            {{ __('reposted') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @break
    @case('community_post_commented')
        <p>
            <a href="/u/{{ $data['commenter_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['commenter_username'] }}</a>
            {{ __('commented on your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['comment_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">&ldquo;{{ $data['comment_excerpt'] }}&rdquo;</p>
        @endif
        @break
    @case('community_post_voted')
        <p>
            <a href="/u/{{ $data['voter_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['voter_username'] }}</a>
            {{ __('upvoted your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @break
    @case('community_comment_replied')
        <p>
            <a href="/u/{{ $data['replier_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['replier_username'] }}</a>
            {{ __('replied to your comment in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['reply_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">&ldquo;{{ $data['reply_excerpt'] }}&rdquo;</p>
        @endif
        @break
    @case('community_comment_voted')
        <p>
            <a href="/u/{{ $data['voter_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['voter_username'] }}</a>
            {{ __('upvoted your comment in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @break
    @case('community_post_removed')
        <p>
            <a href="/u/{{ $data['remover_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['remover_username'] }}</a>
            {{ __('removed your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['reason']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">Reason: &ldquo;{{ $data['reason'] }}&rdquo;</p>
        @endif
        @break
    @case('community_banned')
        <p>
            {{ __('You were banned from') }}
            <a href="{{ route('communities.show', ['community' => $data['community_slug'] ?? '']) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
            {{ __('by') }}
            <a href="/u/{{ $data['banner_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['banner_username'] }}</a>
        </p>
        @if (! empty($data['reason']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">Reason: &ldquo;{{ $data['reason'] }}&rdquo;</p>
        @endif
        @break
    @case('message_received')
        <p>
            <a href="/u/{{ $data['actor_username'] }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            {{ __('sent you a message') }}
        </p>
        @if (! empty($data['body_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">"{{ $data['body_excerpt'] }}"</p>
        @endif
        <p class="mt-1">
            <a
                href="{{ route('messages.show', ['thread' => (int) ($data['thread_id'] ?? 0)]) }}"
                wire:navigate
                class="font-medium hover:underline"
                data-test="notification-message-link"
            >{{ __('Open conversation') }}</a>
        </p>
        @break
    @default
        <p>{{ __('Notification') }}</p>
@endswitch
