{{-- The sentence a notification renders as.

     Shared by the notifications page and the header's
     notification dropdown, so the same notification always reads
     the same way in both places.

     Two kinds of actor appear here:

       - a PERSONA (likes, comments, reposts, follows, community
         activity): links to its public page at /p/{slug};
       - an ACCOUNT (messages, moderation): rendered as plain
         text, because accounts have no public page -- who stands
         behind a persona is never exposed, not even here.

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
    // Notifications stored before the persona migration carry no
    // `actor_slug` (they had `actor_username`). The actor renders
    // as plain text for those -- never a broken /p/ link, and
    // never an account-name link (accounts are not public).
    $actorSlug = $data['actor_slug'] ?? null;
    // The date of an announced event (the notification carries the
    // ISO stamp, so it survives a timezone change).
    $eventStartsAt = ! empty($data['event_starts_at'])
        ? \Illuminate\Support\Carbon::parse($data['event_starts_at'])
        : null;
@endphp

@switch($data['type'] ?? '')
    @case('track_liked')
        <p>
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
            {{ __('liked your track') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @break
    @case('persona_followed')
        <p>
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
            {{ __('started following you') }}
        </p>
        @break
    @case('persona_invited')
        <p>
            {{ __('You are invited to manage') }}
            <a href="/p/{{ $data['persona_slug'] }}" wire:navigate class="font-medium hover:underline">{{ $data['persona_name'] }}</a>
            @if (! empty($data['inviter_name']))
                {{ __('by :name', ['name' => $data['inviter_name']]) }}
            @endif
        </p>
        <p class="mt-1">
            <a
                href="{{ route('personas.index') }}"
                wire:navigate
                class="font-medium hover:underline"
            >{{ __('Review the invitation') }}</a>
        </p>
        @break
    @case('track_commented')
        <p>
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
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
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
            {{ __('reposted') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @break
    @case('track_related')
        <p>
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
            {{ __('related') }}
            <a
                href="/p/{{ $data['host_persona_slug'] }}/track/{{ $data['host_track_slug'] }}"
                wire:navigate
                class="font-medium hover:underline"
            >{{ $data['host_track_title'] }}</a>
            {{ __('to your track') }}
            @if ($trackUrl !== null)
                <a href="{{ $trackUrl }}" wire:navigate class="font-medium hover:underline">{{ $data['track_title'] }}</a>
            @else
                <span class="font-medium text-zinc-500 line-through">{{ $data['track_title'] }}</span>
            @endif
        </p>
        @break
    @case('event_announced')
        <p>
            @if ($actorSlug !== null)
                <a href="/p/{{ $actorSlug }}" wire:navigate class="font-medium hover:underline">{{ $data['actor_name'] }}</a>
            @else
                <span class="font-medium">{{ $data['actor_name'] }}</span>
            @endif
            {{ __('announced the event') }}
            <span class="font-medium">{{ $data['event_title'] }}</span>
        </p>
        @if ($eventStartsAt !== null)
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">
                {{ $eventStartsAt->translatedFormat('D, j M Y \a\t H:i') }}
            </p>
        @endif
        @if ($actorSlug !== null)
            <p class="mt-1">
                <a
                    href="/p/{{ $actorSlug }}/events"
                    wire:navigate
                    class="font-medium hover:underline"
                    data-test="notification-event-link"
                >{{ __('See the events') }}</a>
            </p>
        @endif
        @break
    @case('community_post_commented')
        <p>
            <a href="/p/{{ $data['commenter_slug'] }}" wire:navigate class="font-medium hover:underline">{{ $data['commenter_name'] }}</a>
            {{ __('commented on your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['comment_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">&ldquo;{{ $data['comment_excerpt'] }}&rdquo;</p>
        @endif
        @break
    @case('community_post_voted')
        <p>
            <a href="/p/{{ $data['voter_slug'] }}" wire:navigate class="font-medium hover:underline">{{ $data['voter_name'] }}</a>
            {{ __('upvoted your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @break
    @case('community_comment_replied')
        <p>
            <a href="/p/{{ $data['replier_slug'] }}" wire:navigate class="font-medium hover:underline">{{ $data['replier_name'] }}</a>
            {{ __('replied to your comment in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['reply_excerpt']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">&ldquo;{{ $data['reply_excerpt'] }}&rdquo;</p>
        @endif
        @break
    @case('community_comment_voted')
        <p>
            <a href="/p/{{ $data['voter_slug'] }}" wire:navigate class="font-medium hover:underline">{{ $data['voter_name'] }}</a>
            {{ __('upvoted your comment in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @break
    @case('community_post_removed')
        {{-- The remover is a moderator ACCOUNT: plain text, no
             link -- accounts have no public page. --}}
        <p>
            <span class="font-medium">{{ $data['remover_username'] }}</span>
            {{ __('removed your post in') }}
            <a href="{{ route('community_posts.show', ['community' => $data['community_slug'] ?? '', 'post' => $data['post_id'] ?? 0]) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
        </p>
        @if (! empty($data['reason']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">Reason: &ldquo;{{ $data['reason'] }}&rdquo;</p>
        @endif
        @break
    @case('community_banned')
        {{-- The banner is a moderator ACCOUNT: plain text. --}}
        <p>
            {{ __('You were banned from') }}
            <a href="{{ route('communities.show', ['community' => $data['community_slug'] ?? '']) }}" wire:navigate class="font-medium hover:underline">c/{{ $data['community_slug'] ?? '?' }}</a>
            @if (! empty($data['banner_username']))
                {{ __('by :name', ['name' => $data['banner_username']]) }}
            @endif
        </p>
        @if (! empty($data['reason']))
            <p class="mt-1 text-zinc-600 dark:text-zinc-400">Reason: &ldquo;{{ $data['reason'] }}&rdquo;</p>
        @endif
        @break
    @case('message_received')
        {{-- Messaging is account-level: the sender is a person,
             not a persona, and accounts are not linked. --}}
        <p>
            <span class="font-medium">{{ $data['actor_name'] }}</span>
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
