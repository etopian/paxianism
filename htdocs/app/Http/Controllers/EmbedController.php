<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioUrl;
use App\Support\StorageUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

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
 * still block the iframe -- see `docs/EMBEDDING.md` in the repository
 * root for the nginx / Apache / Caddy configuration.
 */
class EmbedController extends Controller
{
    public function show(Request $request, Persona $persona, Track $track): View
    {
        if ((int) $track->persona_id !== (int) $persona->id) {
            abort(404);
        }

        $viewer = Auth::user();
        $isManager = $viewer !== null && $track->persona->isManagedBy($viewer);

        if (! $track->is_public && ! $isManager) {
            abort(404);
        }

        // A BLOCKED persona's tracks cannot be embedded any more --
        // the profile and the track page 404, so the iframe would
        // point at content that no longer exists publicly. The
        // managers keep their preview, and a `moderate-content`
        // holder can review the embed too.
        if ($track->persona->isBlocked()
            && ! $isManager
            && ! $this->isModerator($viewer)) {
            abort(404);
        }

        // A track that is still being processed has no waveform
        // yet and is hidden from everybody -- only a manager of
        // the publishing persona may preview it.
        if (! $track->isProcessed() && ! $isManager) {
            abort(404);
        }

        $track->loadMissing('persona:id,name,slug');

        return view('embed.track', [
            'track' => $track,
            // A SIGNED, short-lived stream URL, minted here because
            // the embed is a standalone page with no Livewire to ask
            // for a fresh one later -- `AudioUrl::embed()` therefore
            // gives it a longer life than the in-app player's.
            'audioUrl' => AudioUrl::embed($track),
            'coverUrl' => $track->cover_image_path !== null
                ? StorageUrl::public($track->cover_image_path, $track->updated_at?->getTimestamp())
                : null,
            'trackUrl' => route('tracks.show', [
                'persona' => $track->persona->slug,
                'track' => $track->slug,
            ]),
        ]);
    }

    /**
     * Whether the viewer may review a blocked persona's content.
     *
     * The rule lives in the policy (`PersonaPolicy::moderate`).
     */
    private function isModerator(?User $viewer): bool
    {
        return $viewer !== null
            && Gate::forUser($viewer)->allows('moderate', Persona::class);
    }
}
