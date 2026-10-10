<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Global Player Waveform Height
    |--------------------------------------------------------------------------
    |
    | The vertical size of the WaveSurfer.js waveform rendered inside the
    | fixed bottom global player bar. The bar itself is 48 px tall
    | (`h-12` in `resources/views/livewire/player/global-player.blade.php`),
    | so the waveform is the tallest item in the row and its height
    | determines how much of the 48 px the bar uses.
    |
    | Recommended range: 12 - 32 px. Below ~12 px WaveSurfer's internal
    | peak bars start overlapping and the shape is hard to read; above
    | ~32 px the bar will overflow its 48 px row and clip the title
    | line above it.
    |
    | Override per environment with PLAYER_WAVEFORM_HEIGHT in .env.
    |
    */

    'waveform_height' => (int) env('PLAYER_WAVEFORM_HEIGHT', 16),

];
