{{-- Pagination, themed for Paxianism.

     Laravel's stock `pagination::tailwind` view is grey with
     blue focus rings, which does not match the rest of the app
     (zinc neutrals, rose accents). This view keeps the stock
     structure and swaps the palette:

       - neutrals: zinc (the app's neutral ramp)
       - accents:  rose (the app's accent colour -- same as the
                   primary buttons and the "currently playing"
                   highlight)

     It is published as
     `resources/views/vendor/pagination/tailwind.blade.php`, so
     Laravel picks it up automatically for every `links()` call
     (stream, profile, library, playlists, notifications,
     messages, articles, communities, tags).

     The pagination keeps the stock markup contract: the
     `aria-current="page"` on the active page, the
     `aria-disabled` spans for the unavailable arrows and the
     `aria-label`s for the links. --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}">

        <div class="flex gap-2 items-center justify-between sm:hidden">

            @if ($paginator->onFirstPage())
                <span class="inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-not-allowed leading-5 rounded-md dark:text-zinc-500 dark:bg-zinc-800/50 dark:border-zinc-700">
                    {!! __('pagination.previous') !!}
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:bg-zinc-50 hover:text-zinc-900 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                    {!! __('pagination.previous') !!}
                </a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:bg-zinc-50 hover:text-zinc-900 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                    {!! __('pagination.next') !!}
                </a>
            @else
                <span class="inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-not-allowed leading-5 rounded-md dark:text-zinc-500 dark:bg-zinc-800/50 dark:border-zinc-700">
                    {!! __('pagination.next') !!}
                </span>
            @endif

        </div>

        <div class="hidden sm:flex-1 sm:flex sm:gap-2 sm:items-center sm:justify-between">

            <div>
                <p class="text-sm text-zinc-500 leading-5 dark:text-zinc-400">
                    {!! __('Showing') !!}
                    @if ($paginator->firstItem())
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->firstItem() }}</span>
                        {!! __('to') !!}
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->lastItem() }}</span>
                    @else
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->count() }}</span>
                    @endif
                    {!! __('of') !!}
                    <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->total() }}</span>
                    {!! __('results') !!}
                </p>
            </div>

            <div>
                <span class="inline-flex rtl:flex-row-reverse rounded-md shadow-sm">

                    {{-- Previous Page Link --}}
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                            <span class="inline-flex items-center px-2 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-not-allowed rounded-l-md leading-5 dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500" aria-hidden="true">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center px-2 py-2 text-sm font-medium text-zinc-600 bg-white border border-zinc-200 rounded-l-md leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:focus:ring-rose-500 dark:focus:border-rose-500" aria-label="{{ __('pagination.previous') }}">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @endif

                    {{-- Pagination Elements --}}
                    @foreach ($elements as $element)
                        {{-- "Three Dots" Separator --}}
                        @if (is_string($element))
                            <span aria-disabled="true">
                                <span class="inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-zinc-500 bg-white border border-zinc-200 cursor-default leading-5 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-400">{{ $element }}</span>
                            </span>
                        @endif

                        {{-- Array Of Links --}}
                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <span aria-current="page">
                                        <span class="inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-white bg-rose-500 border border-rose-500 cursor-default leading-5 shadow-sm" data-test="pagination-current">{{ $page }}</span>
                                    </span>
                                @else
                                    <a href="{{ $url }}" class="inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-zinc-600 bg-white border border-zinc-200 leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:active:bg-zinc-800 dark:focus:ring-rose-500 dark:focus:border-rose-500" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                        {{ $page }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next Page Link --}}
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-zinc-600 bg-white border border-zinc-200 rounded-r-md leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:focus:ring-rose-500 dark:focus:border-rose-500" aria-label="{{ __('pagination.next') }}">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    @else
                        <span aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                            <span class="inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-not-allowed rounded-r-md leading-5 dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500" aria-hidden="true">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </span>
                    @endif
                </span>
            </div>
        </div>
    </nav>
@endif
