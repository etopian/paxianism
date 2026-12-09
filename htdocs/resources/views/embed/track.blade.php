{{-- The embeddable player.

     This page is loaded inside an iframe on somebody else's
     website, so it is intentionally self-contained:

       - no layout, no Vite assets, no Livewire, no Alpine
       - the CSS is inlined below, the JS is inlined at the
         bottom of the body
       - it must not depend on the host page's session

     The audio itself comes from the public stream endpoint
     (`/audio/{track}`), which supports HTTP Range requests, so
     seeking works inside the frame. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Appearance::htmlClass() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $track->title }} · {{ $track->persona->name }}</title>
    <style>
        :root {
            color-scheme: light dark;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            background: transparent;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        .player {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            box-sizing: border-box;
            height: 100%;
            min-height: 72px;
            padding: 0.75rem 1rem;
            background: #18181b;
            color: #fafafa;
        }

        .cover {
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            border-radius: 0.5rem;
            object-fit: cover;
            background: #3f3f46;
        }

        .cover--placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #a1a1aa;
        }

        .cover--placeholder svg {
            width: 22px;
            height: 22px;
        }

        .meta {
            min-width: 0;
            flex: 1 1 auto;
        }

        .title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.25;
            color: #fafafa;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .artist {
            margin: 0.125rem 0 0;
            font-size: 0.75rem;
            line-height: 1.25;
            color: #a1a1aa;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .artist a {
            color: inherit;
            text-decoration: none;
        }

        .artist a:hover {
            color: #fafafa;
            text-decoration: underline;
        }

        .controls {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            flex: 0 0 auto;
        }

        .play {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            padding: 0;
            border: 0;
            border-radius: 9999px;
            background: #f43f5e;
            color: #fff;
            cursor: pointer;
        }

        .play:hover {
            background: #e11d48;
        }

        .play:focus-visible {
            outline: 2px solid #fb7185;
            outline-offset: 2px;
        }

        .play svg {
            width: 16px;
            height: 16px;
            margin-left: 2px;
        }

        .play[data-playing="true"] svg {
            margin-left: 0;
        }

        .play .spinner {
            display: none;
            margin-left: 0;
        }

        .play[data-loading="true"] #play-icon {
            display: none;
        }

        .play[data-loading="true"] .spinner {
            display: inline-block;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .progress {
            width: 140px;
            height: 4px;
            border-radius: 9999px;
            background: #3f3f46;
            cursor: pointer;
        }

        .progress__bar {
            width: 0;
            height: 100%;
            border-radius: 9999px;
            background: #f43f5e;
        }

        .time {
            min-width: 74px;
            font-size: 0.6875rem;
            font-variant-numeric: tabular-nums;
            color: #a1a1aa;
            text-align: right;
        }

        @media (max-width: 420px) {
            .progress {
                display: none;
            }

            .time {
                min-width: 0;
            }
        }
    </style>
</head>
<body>
    <div class="player">
        @if ($coverUrl !== null)
            <img class="cover" src="{{ $coverUrl }}" alt="{{ $track->title }}">
        @else
            <div class="cover cover--placeholder" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M9 18V5l12-2v13M9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm12-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
            </div>
        @endif

        <div class="meta">
            <p class="title">{{ $track->title }}</p>
            <p class="artist">
                <a href="{{ $trackUrl }}" target="_blank" rel="noopener noreferrer">{{ $track->persona->name }}</a>
            </p>
        </div>

        <div class="controls">
            <button
                type="button"
                class="play"
                id="play"
                data-playing="false"
                data-loading="false"
                aria-label="{{ __('Play') }}"
            >
                <svg id="play-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M8 5.14v13.72a1 1 0 0 0 1.52.86l11.14-6.86a1 1 0 0 0 0-1.72L9.52 4.28A1 1 0 0 0 8 5.14Z" />
                </svg>
                <svg id="spinner" class="spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle opacity="0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path opacity="0.75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
                </svg>
            </button>

            <div
                class="progress"
                id="progress"
                role="slider"
                tabindex="0"
                aria-label="{{ __('Seek') }}"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="0"
            >
                <div class="progress__bar" id="progress-bar"></div>
            </div>

            <span class="time" id="time">0:00</span>
        </div>
    </div>

    <audio id="audio" src="{{ $audioUrl }}" preload="none"></audio>

    <script nonce="{{ app(\App\Support\Csp::class)->nonce() }}">
        (function () {
            var audio = document.getElementById('audio');
            var play = document.getElementById('play');
            var icon = document.getElementById('play-icon');
            var progress = document.getElementById('progress');
            var bar = document.getElementById('progress-bar');
            var time = document.getElementById('time');

            var PLAY_PATH = 'M8 5.14v13.72a1 1 0 0 0 1.52.86l11.14-6.86a1 1 0 0 0 0-1.72L9.52 4.28A1 1 0 0 0 8 5.14Z';
            var PAUSE_PATH = 'M7 4h3.5v16H7zM13.5 4H17v16h-3.5z';

            function format(seconds) {
                if (! isFinite(seconds) || seconds < 0) {
                    seconds = 0;
                }

                var minutes = Math.floor(seconds / 60);
                var rest = Math.floor(seconds % 60);

                return minutes + ':' + (rest < 10 ? '0' : '') + rest;
            }

            function render() {
                var duration = audio.duration || 0;
                var ratio = duration > 0 ? (audio.currentTime / duration) : 0;

                bar.style.width = (ratio * 100) + '%';
                time.textContent = format(audio.currentTime) + ' / ' + format(duration);
                progress.setAttribute('aria-valuenow', Math.round(ratio * 100));
            }

            function setPlaying(isPlaying) {
                play.dataset.playing = isPlaying ? 'true' : 'false';
                icon.firstElementChild.setAttribute('d', isPlaying ? PAUSE_PATH : PLAY_PATH);
                renderButton();
            }

            function setLoading(isLoading) {
                play.dataset.loading = isLoading ? 'true' : 'false';
                renderButton();
            }

            function renderButton() {
                var loading = play.dataset.loading === 'true';
                var playing = play.dataset.playing === 'true';
                play.setAttribute('aria-label', loading
                    ? '{{ __('Loading') }}'
                    : (playing ? '{{ __('Pause') }}' : '{{ __('Play') }}'));
            }

            play.addEventListener('click', function () {
                if (audio.paused) {
                    setLoading(true);
                    audio.play();
                } else {
                    audio.pause();
                }
            });

            // `playing` (not `play`) marks real playback: the
            // `play` event fires the instant play() is called,
            // while the audio is still buffering. The spinner
            // stays up until `playing`, so the pause icon only
            // appears once sound is actually coming out.
            audio.addEventListener('playing', function () { setLoading(false); setPlaying(true); });
            audio.addEventListener('waiting', function () { setLoading(true); });
            audio.addEventListener('pause', function () { setLoading(false); setPlaying(false); });
            audio.addEventListener('ended', function () { setLoading(false); setPlaying(false); render(); });
            audio.addEventListener('loadedmetadata', render);
            audio.addEventListener('timeupdate', render);
            audio.addEventListener('error', function () {
                setLoading(false);
                time.textContent = '{{ __('Audio unavailable') }}';
            });

            // Click or drag on the progress bar to seek.
            function seekTo(event) {
                var rect = progress.getBoundingClientRect();
                var ratio = (event.clientX - rect.left) / rect.width;

                if (ratio < 0) {
                    ratio = 0;
                } else if (ratio > 1) {
                    ratio = 1;
                }

                if (isFinite(audio.duration)) {
                    audio.currentTime = ratio * audio.duration;
                    render();
                }
            }

            progress.addEventListener('click', seekTo);
            progress.addEventListener('keydown', function (event) {
                if (! isFinite(audio.duration)) {
                    return;
                }

                if (event.key === 'ArrowRight') {
                    audio.currentTime = Math.min(audio.duration, audio.currentTime + 5);
                } else if (event.key === 'ArrowLeft') {
                    audio.currentTime = Math.max(0, audio.currentTime - 5);
                } else {
                    return;
                }

                event.preventDefault();
                render();
            });

            render();
        })();
    </script>
</body>
</html>
