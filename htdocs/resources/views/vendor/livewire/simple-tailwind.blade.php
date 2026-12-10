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

{{-- The SIMPLE Livewire pagination, themed for Paxianism (see
     `resources/views/vendor/livewire/tailwind.blade.php` for the
     full version and the reasoning). Zinc neutrals, rose
     accents. --}}
<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex justify-between">
            <span>
                {{-- Previous Page Link --}}
                @if ($paginator->onFirstPage())
                    <span class="relative inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default leading-5 rounded-md dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500">
                        {!! __('pagination.previous') !!}
                    </span>
                @else
                    @if(method_exists($paginator,'getCursorName'))
                        {{-- On an empty page the previous cursor is null, so fall back to the current cursor (reloads the same page, mirroring Laravel's null page URL) --}}
                        @php($previousCursor = $paginator->previousCursor() ?? $paginator->cursor())
                        <button type="button" dusk="previousPage" wire:key="cursor-{{ $paginator->getCursorName() }}-{{ $previousCursor?->encode() }}" wire:click="setPage('{{ $previousCursor?->encode() }}','{{ $paginator->getCursorName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="relative inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                                <flux:icon.chevron-left class="h-4 w-4" />
                                {!! __('pagination.previous') !!}
                        </button>
                    @else
                        <a
                            href="{{ $paginator->previousPageUrl() }}"
                            wire:click.prevent="previousPage('{{ $paginator->getPageName() }}')"
                            x-on:click="{{ $scrollIntoViewJsSnippet }}"
                            wire:loading.attr="disabled"
                            dusk="previousPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}"
                            class="relative inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500"
                        >
                            <flux:icon.chevron-left class="h-4 w-4" />
                            {!! __('pagination.previous') !!}
                        </a>
                    @endif
                @endif
            </span>

            <span>
                {{-- Next Page Link --}}
                @if ($paginator->hasMorePages())
                    @if(method_exists($paginator,'getCursorName'))
                        {{-- On an empty page the next cursor is null, so fall back to the current cursor (reloads the same page, mirroring Laravel's null page URL) --}}
                        @php($nextCursor = $paginator->nextCursor() ?? $paginator->cursor())
                        <button type="button" dusk="nextPage" wire:key="cursor-{{ $paginator->getCursorName() }}-{{ $nextCursor?->encode() }}" wire:click="setPage('{{ $nextCursor?->encode() }}','{{ $paginator->getCursorName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="relative inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                                {!! __('pagination.next') !!}
                                <flux:icon.chevron-right class="h-4 w-4" />
                        </button>
                    @else
                        <a href="{{ $paginator->nextPageUrl() }}" wire:click.prevent="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="nextPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}" class="relative inline-flex items-center gap-1 px-4 py-2 text-sm font-medium text-zinc-700 bg-white border border-zinc-200 leading-5 rounded-md transition hover:text-zinc-900 hover:bg-zinc-50 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 active:bg-zinc-100 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 dark:hover:text-zinc-50 dark:focus:ring-rose-500 dark:focus:border-rose-500">
                                {!! __('pagination.next') !!}
                                <flux:icon.chevron-right class="h-4 w-4" />
                        </a>
                    @endif
                @else
                    <span class="relative inline-flex items-center px-4 py-2 text-sm font-medium text-zinc-400 bg-zinc-50 border border-zinc-200 cursor-default leading-5 rounded-md dark:bg-zinc-800/50 dark:border-zinc-700 dark:text-zinc-500">
                        {!! __('pagination.next') !!}
                    </span>
                @endif
            </span>
        </nav>
    @endif
</div>
