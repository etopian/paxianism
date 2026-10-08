import WaveSurfer from 'wavesurfer.js';

// Expose WaveSurfer globally so the Alpine data components in
// resources/views/livewire/player/global-player.blade.php and
// resources/views/livewire/tracks/show.blade.php can use it without
// having to import the module from a Blade stack.
window.WaveSurfer = WaveSurfer;