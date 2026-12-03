<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Track;
use App\Models\User;
use App\Support\StorageUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Renders the standalone, embeddable player for a track.
 *
 * The page is deliberately self-contained: no layout, no Vite
 * assets, no Livewire, no Alpine. It is loaded inside an iframe
 * on somebody else's website, so it must not depend on the host
 * page's session, must stay small, and must keep working even
 * when the app's built assets are unavailable.
 *
 * The URL is `/embed/{user:username}/{track:slug}` -- the owner's
 * username is a prefix of the track slug, so an embed link
 * identifies its track unambiguously. A slug that does not belong
 * to the given user is a 404.
 *
 * Visibility mirrors the audio stream endpoint:
 *  - public tracks: anyone may embed them,
 *  - private tracks: only the owner (who gets a preview they
 *    can test with); everybody else gets a 404 so the existence
 *    of the track is not leaked.
 *
 * The response must be framable by third-party sites. The
 * `AllowEmbedding` middleware (applied to the route) removes
 * `X-Frame-Options` and sets a permissive
 * `Content-Security-Policy: frame-ancestors ...`. A webserver
 * that adds its own `X-Frame-Options` AFTER PHP has run would
 * still block the iframe -- see `EMBEDDING.md` in the project
 * root for the nginx / Apache / Caddy configuration.
 */
class EmbedController extends Controller
{
    public function show(Request $request, User $user, Track $track): View
    {
        if ((int) $track->user_id !== (int) $user->id) {
            abort(404);
        }

        if (! $track->is_public && Auth::id() !== $track->user_id) {
            abort(404);
        }

        // A track that is still being processed has no waveform
        // yet and is hidden from everybody -- only its owner may
        // preview it.
        if (! $track->isProcessed() && Auth::id() !== $track->user_id) {
            abort(404);
        }

        $track->loadMissing('user:id,name,username');

        return view('embed.track', [
            'track' => $track,
            'audioUrl' => route('audio.stream', ['track' => $track->slug]),
            'coverUrl' => $track->cover_image_path !== null
                ? StorageUrl::public($track->cover_image_path, $track->updated_at?->getTimestamp())
                : null,
            'trackUrl' => route('tracks.show', [
                'user' => $track->user->username,
                'track' => $track->slug,
            ]),
        ]);
    }
}
