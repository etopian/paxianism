{{--
    The "copied to the clipboard" confirmation.

    Only the browser can write to the clipboard, so the
    confirmation is client side as well: the copy helper
    (`window.copyToClipboard` in `resources/js/app.js`) dispatches
    an `app:copied` window event and this component shows the
    message.

    The component is mounted in the layouts (next to the Flux
    toast group), so every "Copy link" button on the page can use
    it -- the playlist toolbar, the playlist rows, the share
    modal, ...

    `role="status"` + `aria-live="polite"` means a screen reader
    announces the message when it appears (the toast is visible
    feedback, not decoration).

    The scope lives in `resources/js/copy-toast.js` (the
    `copyToast` Alpine data factory) and not in an inline
    `x-data` object: with `livewire.csp_safe` on, Livewire ships
    the CSP-safe build of Alpine, whose expression parser cannot
    evaluate a function body.
--}}
<div
    x-data="copyToast({
        successMessage: @js(__('Copied to the clipboard.')),
        failureMessage: @js(__('Could not copy — select the text and copy it by hand.')),
    })"
    x-on:app:copied.window="show($event.detail)"
    x-show="visible"
    x-cloak
    x-transition
    class="pointer-events-none fixed inset-x-0 bottom-24 z-[60] mx-auto flex w-fit max-w-[90vw] items-center gap-2 rounded-full bg-zinc-900 px-4 py-2 text-sm font-medium text-white shadow-lg dark:bg-white dark:text-zinc-900"
    role="status"
    aria-live="polite"
    data-test="copy-toast"
>
    <flux:icon.check class="h-4 w-4 shrink-0" />
    <span class="truncate" x-text="message"></span>
</div>
