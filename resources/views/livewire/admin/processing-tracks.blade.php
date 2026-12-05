{{-- The "processing tracks" page of the admin panel.

     A track row is created the moment the upload finishes; the
     background job fills in the waveform once ffmpeg has read the
     audio. Until then the track is hidden from every feed, so this
     page is where an administrator sees the uploads that are stuck
     -- with the two things that explain a stuck upload: the audio
     file is not on disk any more, or the job failed with an error.

     The page is read-only: the retry lives on the track's own page,
     where the owner can press it. --}}
<div class="mx-auto w-full max-w-[1240px] space-y-4">
    <header class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Processing tracks') }}</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('The uploads that are still waiting for their waveform. They are hidden from the feeds until they are ready.') }}
            </p>
        </div>
    </header>

    <div class="grid gap-3 sm:grid-cols-3" data-test="admin-processing-summary">
        <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Waiting') }}</p>
            <p class="mt-1 text-2xl font-semibold" data-test="admin-processing-waiting">{{ $summary['waiting'] }}</p>
        </div>

        <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Failed jobs') }}</p>
            <p class="mt-1 text-2xl font-semibold" data-test="admin-processing-failed">{{ $summary['failed'] }}</p>
        </div>

        <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Oldest') }}</p>
            <p class="mt-1 text-2xl font-semibold" data-test="admin-processing-oldest">
                {{ $tracks->last()?->created_at?->diffForHumans() ?? '—' }}
            </p>
        </div>
    </div>

    @if ($tracks->isEmpty())
        <p
            class="rounded-lg border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            data-test="admin-processing-empty"
        >
            {{ __('Nothing is being processed. Every upload has its waveform.') }}
        </p>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <table class="w-full text-left text-sm" data-test="admin-processing-table">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-3 py-2 font-medium">{{ __('Track') }}</th>
                        <th class="px-3 py-2 font-medium">{{ __('Owner') }}</th>
                        <th class="px-3 py-2 font-medium">{{ __('Waiting for') }}</th>
                        <th class="px-3 py-2 font-medium">{{ __('File') }}</th>
                        <th class="px-3 py-2 font-medium">{{ __('Status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($tracks as $track)
                        @php
                            $failure = $failures->get((int) $track->id);
                            $hasAudio = $audioOnDisk[(int) $track->id] ?? false;
                        @endphp
                        <tr wire:key="admin-processing-{{ $track->id }}" data-test="admin-processing-row">
                            <td class="px-3 py-2">
                                <a
                                    href="{{ route('tracks.show', ['persona' => $track->persona->slug, 'track' => $track->slug]) }}"
                                    wire:navigate
                                    class="font-medium text-zinc-900 underline dark:text-zinc-100"
                                    data-test="admin-processing-title"
                                >{{ $track->title }}</a>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">#{{ $track->id }}</p>
                            </td>
                            <td class="px-3 py-2">
                                {{-- Internal provenance: shown to admins
                                     only, never linked. --}}
                                <span class="text-zinc-600 dark:text-zinc-300">
                                    {{ $track->persona->name }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-zinc-600 dark:text-zinc-300" data-test="admin-processing-age">
                                {{ $track->created_at?->diffForHumans() }}
                            </td>
                            <td class="px-3 py-2 text-xs text-zinc-600 dark:text-zinc-300">
                                <span class="{{ $hasAudio ? 'text-emerald-600 dark:text-emerald-400' : 'font-medium text-rose-600 dark:text-rose-400' }}" data-test="admin-processing-file">
                                    {{ $hasAudio ? __('on disk') : __('missing') }}
                                </span>
                                <span class="block">{{ \App\Support\HumanFileSize::forHumans((int) $track->size_bytes) }} · {{ $track->mime_type }}</span>
                            </td>
                            <td class="px-3 py-2 text-xs">
                                @if ($failure)
                                    <span class="font-medium text-rose-600 dark:text-rose-400" data-test="admin-processing-status-failed">
                                        {{ __('Failed') }}
                                    </span>
                                    <span class="block max-w-xs truncate text-zinc-500 dark:text-zinc-400" title="{{ $failure['message'] }}">
                                        {{ $failure['message'] }}
                                    </span>
                                @elseif (isset($queued[(int) $track->id]))
                                    <span class="text-amber-600 dark:text-amber-400" data-test="admin-processing-status-queued">
                                        {{ __('In the queue') }}
                                    </span>
                                @else
                                    {{-- No job in the queue and no failure: the
                                         job was never dispatched, or it
                                         was pruned. The upload is
                                         stuck. --}}
                                    <span class="font-medium text-amber-600 dark:text-amber-400" data-test="admin-processing-status-stuck">
                                        {{ __('Not queued') }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $tracks->links() }}
        </div>
    @endif
</div>
