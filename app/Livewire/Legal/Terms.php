<?php

declare(strict_types=1);

namespace App\Livewire\Legal;

use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The Terms of Service (`/terms`).
 *
 * The document the registration form makes the new account holder
 * accept. It is a PUBLIC page on the landing layout, so a visitor
 * who has not signed in yet can read it before the checkbox is
 * ticked (the registration form links to it).
 *
 * The page is pure content -- no state, no query, no action. It is
 * a Livewire component only so it takes part in the `wire:navigate`
 * transitions and carries its own title.
 */
#[Layout('layouts.landing')]
#[Title('Terms of Service')]
class Terms extends Component
{
    public function render(): View
    {
        // The SEO metadata of the page.
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Terms of Service',
            __('The rules of :site: what an account is, who owns the music, and what the platform promises in return.', [
                'site' => (string) config('app.name', 'Paxianism'),
            ]),
            route('terms.show'),
        ));

        return view('livewire.legal.terms');
    }
}
