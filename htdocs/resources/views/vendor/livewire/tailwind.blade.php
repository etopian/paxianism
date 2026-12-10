@php
if (! isset($scrollTo)) {
    $scrollTo = 'body';
}

$scrollIntoViewJsSnippet = ($scrollTo !== false)
    ? <<<JS
       (\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()
    JS
    : '';
@endphp

{{-- Livewire pagination, themed for Paxianism.

     Livewire replaces Laravel's default pagination view with its
     own (`livewire::tailwind`), so this file is the one that
     actually renders for every paginated Livewire page (stream,
     profile, library, playlists, notifications, messages,
     articles, communities, tags).

     It keeps Livewire's markup contract -- the `wire:click`
     navigation, the `wire:key` on the page buttons, the
     `dusk` hooks and the scroll-into-view snippet -- and only
     swaps the palette:

       - neutrals: zinc (the app's neutral ramp)
       - accents:  rose (the app's accent colour -- the same
                   rose the primary buttons and the "currently
                   playing" highlight use)

     The ACTIVE page is a filled rose pill, so "where am I in
     this list" is obvious at a glance.

     The plain (non-Livewire) paginator uses the sibling
     `resources/views/vendor/pagination/tailwind.blade.php`,
     which is themed the same way. --}}
<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-between">
            <div class="flex justify-between flex-1 sm:hidden">
                <span>
                    @if ($paginator->onFirstPage())
                        <span class="relative inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default leading-5 rounded-md dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500">
                            {!! __('pagination.previous') !!}
                        </span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" wire:click.prevent="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="previousPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.before" class="relative inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                            <flux:icon.chevron-left class="h-4 w-4" />
                            {!! __('pagination.previous') !!}
                        </a>
                    @endif
                </span>

                <span>
                    @if ($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" wire:click.prevent="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="nextPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.before" class="relative inline-flex items-center gap-1 px-4 py-2 ml-3 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                            {!! __('pagination.next') !!}
                            <flux:icon.chevron-right class="h-4 w-4" />
                        </a>
                    @else
                        <span class="relative inline-flex items-center px-4 py-2 ml-3 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default leading-5 rounded-md dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500">
                            {!! __('pagination.next') !!}
                        </span>
                    @endif
                </span>
            </div>

            <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm text-zinc-500 leading-5 dark:text-zinc-400">
                        <span>{!! __('Showing') !!}</span>
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->firstItem() }}</span>
                        <span>{!! __('to') !!}</span>
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->lastItem() }}</span>
                        <span>{!! __('of') !!}</span>
                        <span class="font-medium text-zinc-700 dark:text-zinc-200">{{ $paginator->total() }}</span>
                        <span>{!! __('results') !!}</span>
                    </p>
                </div>

                <div>
                    <span class="relative z-0 inline-flex rtl:flex-row-reverse rounded-md shadow-sm">
                        <span>
                            {{-- Previous Page Link --}}
                            @if ($paginator->onFirstPage())
                                <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                                    <span class="relative inline-flex items-center px-2 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default rounded-l-md leading-5 dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500" aria-hidden="true">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                        </svg>
                                    </span>
                                </span>
                            @else
                                <a href="{{ $paginator->previousPageUrl() }}" wire:click.prevent="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" dusk="previousPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.after" class="relative inline-flex items-center px-2 py-2 text-sm font-medium text-zinc-600 bg-white border border-zinc-200 rounded-l-md leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:z-10 focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:focus:border-rose-500 dark:focus:ring-rose-500" aria-label="{{ __('pagination.previous') }}">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                    </svg>
                                </a>
                            @endif
                        </span>

                        {{-- Pagination Elements --}}
                        @foreach ($elements as $element)
                            {{-- "Three Dots" Separator --}}
                            @if (is_string($element))
                                <span aria-disabled="true">
                                    <span class="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-zinc-500 bg-white border border-zinc-200 cursor-default leading-5 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-400">{{ $element }}</span>
                                </span>
                            @endif

                            {{-- Array Of Links --}}
                            @if (is_array($element))
                                @foreach ($element as $page => $url)
                                    <span wire:key="paginator-{{ $paginator->getPageName() }}-page{{ $page }}">
                                        @if ($page == $paginator->currentPage())
                                            <span aria-current="page">
                                                <span class="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-white bg-rose-500 border border-rose-500 cursor-default leading-5 shadow-sm" data-test="pagination-current">{{ $page }}</span>
                                            </span>
                                        @else
                                            {{-- A real link: the `href` carries the page
                                                 (`?page=N`), so the link can be copied,
                                                 opened in a new tab or reloaded -- and
                                                 the click still navigates through
                                                 Livewire (the `.prevent` stops the
                                                 browser from following the href). --}}
                                            <a
                                                href="{{ $url }}"
                                                wire:click.prevent="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                                                x-on:click="{{ $scrollIntoViewJsSnippet }}"
                                                class="relative inline-flex items-center px-4 py-2 -ml-px text-sm font-medium text-zinc-600 bg-white border border-zinc-200 leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:z-10 focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:active:bg-zinc-800 dark:focus:border-rose-500 dark:focus:ring-rose-500"
                                                aria-label="{{ __('Go to page :page', ['page' => $page]) }}"
                                                data-test="pagination-page-{{ $page }}"
                                            >
                                                {{ $page }}
                                            </a>
                                        @endif
                                    </span>
                                @endforeach
                            @endif
                        @endforeach

                        <span>
                            {{-- Next Page Link --}}
                            @if ($paginator->hasMorePages())
                                <a href="{{ $paginator->nextPageUrl() }}" wire:click.prevent="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" dusk="nextPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.after" class="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-zinc-600 bg-white border border-zinc-200 rounded-r-md leading-5 transition hover:text-zinc-900 hover:bg-zinc-50 focus:z-10 focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:text-zinc-50 dark:hover:bg-zinc-800 dark:focus:border-rose-500 dark:focus:ring-rose-500" aria-label="{{ __('pagination.next') }}">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                    </svg>
                                </a>
                            @else
                                <span aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                                    <span class="relative inline-flex items-center px-2 py-2 -ml-px text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default rounded-r-md leading-5 dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500" aria-hidden="true">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                        </svg>
                                    </span>
                                </span>
                            @endif
                        </span>
                    </span>
                </div>
            </div>
        </nav>
    @endif
</div>
