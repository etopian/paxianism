<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use Tests\TestCase;

/**
 * The "copied to the clipboard" confirmation.
 *
 * Only the browser can write to the clipboard, so the
 * confirmation is client side too: the copy helper
 * (`window.copyToClipboard` in `resources/js/app.js`) writes the
 * text and dispatches an `app:copied` window event, and the toast
 * component (`resources/views/components/copy-toast.blade.php`,
 * mounted in the layouts) shows the message.
 */
class CopyToastTest extends TestCase
{
    public function test_the_copy_helper_writes_the_text_and_announces_it(): void
    {
        $js = file_get_contents(base_path('resources/js/app.js'));

        $this->assertNotFalse($js);

        $this->assertStringContainsString(
            'window.copyToClipboard = async (text, message) => {',
            $js,
            'The clipboard helper must be exposed globally so any button can call it',
        );

        $this->assertStringContainsString(
            'await navigator.clipboard.writeText(text);',
            $js,
            'The helper must write the text with the async clipboard API',
        );

        $this->assertStringContainsString(
            "document.execCommand('copy')",
            $js,
            'The helper must fall back to execCommand for browsers without the clipboard API',
        );

        // The confirmation is a window event, so the toast can be
        // mounted anywhere (the layouts) and hear it.
        $this->assertStringContainsString(
            "window.dispatchEvent(new CustomEvent('app:copied'",
            $js,
            'The helper must dispatch the `app:copied` event',
        );

        $this->assertStringContainsString(
            'detail: { ok, message: message || null },',
            $js,
            'The event must carry whether the copy worked, so the toast can tell the user to copy by hand when it did not',
        );
    }

    public function test_the_toast_component_shows_the_message(): void
    {
        $view = file_get_contents(
            base_path('resources/views/components/copy-toast.blade.php'),
        );

        $this->assertNotFalse($view);

        $this->assertStringContainsString('data-test="copy-toast"', $view);
        $this->assertStringContainsString(
            'x-on:app:copied.window="show($event.detail)"',
            $view,
            'The toast must listen for the `app:copied` event',
        );
        $this->assertStringContainsString(
            'aria-live="polite"',
            $view,
            'The toast must be announced by a screen reader',
        );
        $this->assertStringContainsString(
            __('Copied to the clipboard.'),
            $view,
            'The toast must tell the user the text has been copied',
        );
        $this->assertStringContainsString(
            __('Could not copy — select the text and copy it by hand.'),
            $view,
            'The toast must say so when the clipboard refused the text',
        );
    }

    public function test_the_toast_is_mounted_in_the_layouts(): void
    {
        foreach ([
            'resources/views/layouts/app/header.blade.php',
            'resources/views/layouts/landing.blade.php',
        ] as $layout) {
            $this->assertStringContainsString(
                '<x-copy-toast />',
                file_get_contents(base_path($layout)),
                'The copy toast must be mounted in '.$layout,
            );
        }
    }

    public function test_the_copy_buttons_use_the_helper(): void
    {
        // The playlist toolbar's "Copy link", the playlist rows'
        // "Copy link" and the edit modal's permalink "Copy" all
        // go through the helper -- so they all confirm the copy.
        foreach ([
            'resources/views/livewire/playlists/show.blade.php',
            'resources/views/components/playlist-track-row.blade.php',
        ] as $view) {
            $source = file_get_contents(base_path($view));

            $this->assertStringContainsString(
                'copyToClipboard(',
                $source,
                'The copy buttons in '.$view.' must use the copy helper',
            );

            $this->assertStringNotContainsString(
                'navigator.clipboard?.writeText(',
                $source,
                'The copy buttons in '.$view.' must not write to the clipboard directly (they would not confirm the copy)',
            );
        }
    }
}
