<?php

declare(strict_types=1);

namespace App\Livewire\Tracks;

use App\Models\Persona;
use App\Models\Track;
use App\Support\Audience;
use App\Support\AudienceMap;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The audience of a track: WHO listened to it.
 *
 * The page is the artist's own -- it shows the aggregates (the plays,
 * the listeners, the countries, the sources), never a listener. The
 * rules are the ones the track page already applies: the track has to
 * belong to the persona in the url, and the viewer has to manage that
 * persona.
 *
 * @property-read array{plays:int,listeners:int,likes:int,reposts:int,comments:int} $totals
 * @property-read array{plays:int,listeners:int} $windowTotals
 * @property-read array<string,int> $series
 * @property-read list<array{code:string,name:string,plays:int}> $countries
 * @property-read list<array{source:string,label:string,plays:int}> $sources
 * @property-read list<array{host:string,plays:int}> $referrers
 * @property-read string $map
 */
#[Layout('layouts.app')]
#[Title('Stats')]
class Stats extends Component
{
    /**
     * The windows the report can be read over.
     */
    public const WINDOWS = [7, 28, 90];

    #[Locked]
    public Track $track;

    #[Locked]
    public Persona $persona;

    /**
     * The window of the report, in days.
     *
     * A public property, so it is untrusted input: the value is
     * clamped to the windows the page offers.
     */
    public int $days = 28;

    public function mount(Persona $persona, Track $track): void
    {
        // The url is `/p/{persona:slug}/track/{track:slug}/stats`:
        // the track has to belong to the persona in the url (404, so
        // the existence of a track under another persona's slug does
        // not leak).
        abort_unless((int) $track->persona_id === (int) $persona->id, 404);

        $viewer = Auth::user();

        // The audience of a track is the artist's own: a manager of
        // the persona (or the account that owns it) and nobody else.
        // 404 and not 403: the report must not even confirm that the
        // track exists.
        abort_unless(
            $viewer !== null && Gate::forUser($viewer)->allows('viewStats', $track),
            404,
        );

        $this->track = $track;
        $this->persona = $persona;
    }

    /**
     * The window of the report, clamped to the windows on offer.
     */
    #[Computed]
    public function window(): int
    {
        return in_array($this->days, self::WINDOWS, true) ? $this->days : 28;
    }

    /**
     * The lifetime totals of the track.
     *
     * @return array{plays:int,listeners:int,likes:int,reposts:int,comments:int}
     */
    #[Computed]
    public function totals(): array
    {
        return app(Audience::class)->totals($this->track);
    }

    /**
     * The totals of the window.
     *
     * @return array{plays:int,listeners:int}
     */
    #[Computed]
    public function windowTotals(): array
    {
        return app(Audience::class)->windowTotals($this->track, $this->window());
    }

    /**
     * The plays per day of the window.
     *
     * @return array<string,int>
     */
    #[Computed]
    public function series(): array
    {
        return app(Audience::class)->dailyPlays($this->track, $this->window());
    }

    /**
     * The countries the listeners were in.
     *
     * @return list<array{code:string,name:string,plays:int}>
     */
    #[Computed]
    public function countries(): array
    {
        return app(Audience::class)->countries($this->track, $this->window());
    }

    /**
     * Where the plays came from.
     *
     * @return list<array{source:string,label:string,plays:int}>
     */
    #[Computed]
    public function sources(): array
    {
        return app(Audience::class)->sources($this->track, $this->window());
    }

    /**
     * The sites the plays were referred from.
     *
     * @return list<array{host:string,plays:int}>
     */
    #[Computed]
    public function referrers(): array
    {
        return app(Audience::class)->referrers($this->track, $this->window());
    }

    /**
     * The world map with the countries marked.
     */
    #[Computed]
    public function map(): string
    {
        return app(AudienceMap::class)->svg($this->countries());
    }

    public function render(): View
    {
        return view('livewire.tracks.stats');
    }
}
