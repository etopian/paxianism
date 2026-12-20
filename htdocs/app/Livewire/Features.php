<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The public "Features" page (`/features`).
 *
 * The marketing tour of the platform: what Paxianism does, shown
 * with real screenshots of the app (they live in
 * `public/images/features/`). The same copy -- with the same
 * pictures -- is written up for the repository in
 * `docs/FEATURES.md`; when a feature changes in a way a
 * screenshot shows, re-shoot it and keep the two in step.
 *
 * Like the About page it lives on the LANDING layout (a visitor
 * who has never signed in can read it, and the header links to it
 * for everybody -- see `App\Navigation\MainMenu`) and it is pure
 * content: no state, no query, no action. It is still a Livewire
 * component so it takes part in the `wire:navigate` transitions
 * and carries its own title.
 */
#[Layout('layouts.landing')]
#[Title('Features')]
class Features extends Component
{
    public function render(): View
    {
        // The SEO metadata of the page.
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Features',
            __('Everything :site does: publishing with waveforms and metadata, personas, albums and playlists, communities, articles, events, services, audience statistics and a player that follows you everywhere.', [
                'site' => (string) config('app.name', 'Paxianism'),
            ]),
            route('features.show'),
        ));

        return view('livewire.features');
    }
}
