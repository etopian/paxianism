<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The public "About" page (`/about`).
 *
 * It is the mission statement of the platform: who Paxianism is
 * for and what it stands for. It lives on the LANDING layout, so
 * a visitor who has never signed in can read it (and the header
 * links to it for everybody -- see `App\Navigation\MainMenu`).
 *
 * The page is pure content: there is no state, no query and no
 * action. It is still a Livewire component (like every other page
 * of the app) so it takes part in the `wire:navigate` transitions
 * and carries its own title.
 */
#[Layout('layouts.landing')]
#[Title('About')]
class About extends Component
{
    public function render(): View
    {
        return view('livewire.about');
    }
}
