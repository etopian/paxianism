<?php

declare(strict_types=1);

namespace App\Livewire\Legal;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The Privacy Policy (`/privacy`).
 *
 * The second half of the agreement the registration form asks for.
 * Like the Terms, it is a PUBLIC page on the landing layout.
 */
#[Layout('layouts.landing')]
#[Title('Privacy Policy')]
class Policy extends Component
{
    public function render(): View
    {
        return view('livewire.legal.policy');
    }
}
