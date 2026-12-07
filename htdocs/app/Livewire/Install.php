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
 * The public "Add the app" page (`/install`).
 *
 * It explains how to put Paxianism on a phone's home screen as an
 * app icon (the PWA install): the icon files are already served
 * (`apple-touch-icon.png`, `android-chrome-*.png`,
 * `site.webmanifest` -- see `resources/views/partials/head.blade.php`),
 * all that is missing is the WALKTHROUGH, and the recommendation
 * to use Google Chrome, whose menu carries the "Add to Home
 * screen" action on both Android and iPhone.
 *
 * Like the About page it lives on the LANDING layout (a visitor
 * who has never signed in can read it) and it is pure content:
 * no state, no query, no action. It is still a Livewire component
 * so it takes part in the `wire:navigate` transitions and carries
 * its own title.
 */
#[Layout('layouts.landing')]
#[Title('Add the app')]
class Install extends Component
{
    public function render(): View
    {
        // The SEO metadata of the page.
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Add the app',
            __('Add :site to the home screen of your phone as an app icon, with Google Chrome on Android and the share sheet on iPhone.', [
                'site' => (string) config('app.name', 'Paxianism'),
            ]),
            route('install.show'),
        ));

        return view('livewire.install');
    }
}
