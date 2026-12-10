{{-- The STREAM -- the feed of the latest public tracks
     (`/stream`).

     The list itself is the shared `<x-track-feed>` component (the
     front page uses it too). The mission hero lives on the FRONT
     PAGE now: it is written for the visitor who has not signed in
     yet. --}}

<div>
    <x-track-feed
        :tracks="$tracks"
        :heading="__('Latest tracks')"
        :empty="__('No tracks yet. Be the first to upload.')"
        prefix="stream"
    />
</div>
