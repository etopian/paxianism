<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Sanity checks on the Vite-bundled JS modules. These tests don't
 * execute JS — they verify that the source files we hand to Vite
 * are wired up the way the Blade views expect, so a missing import
 * or a typo in the registration name is caught before runtime.
 */
class JsModulesTest extends TestCase
{
    public function test_app_js_imports_and_registers_global_player(): void
    {
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerGlobalPlayer } from './player/global-player.js'", $appJs);
        $this->assertStringContainsString("document.addEventListener('alpine:init'", $appJs);
        $this->assertStringContainsString('registerGlobalPlayer(window.Alpine)', $appJs);
    }

    public function test_app_js_also_registers_track_page_player(): void
    {
        $appJs = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("import { registerTrackPagePlayer } from './player/track-page-player.js'", $appJs);
        $this->assertStringContainsString('registerTrackPagePlayer(window.Alpine)', $appJs);
    }

    public function test_track_page_player_module_exposes_register_function(): void
    {
        $module = file_get_contents(base_path('resources/js/player/track-page-player.js'));

        $this->assertStringContainsString('export function registerTrackPagePlayer(Alpine)', $module);
        $this->assertStringContainsString("Alpine.data('trackPagePlayer'", $module);
        // Coordination events: the two players must broadcast
        // and listen on the same event names or the user will
        // hear two streams at once.
        $this->assertStringContainsString("'local-track-playing'", $module);
        $this->assertStringContainsString("'global-track-playing'", $module);
    }

    public function test_track_page_player_does_not_call_wire_audio_url(): void
    {
        // Regression: the module previously called
        // `this.$wire.audioUrl(track.id)` from init(). On the
        // track page $wire is Tracks\\Show, which has no
        // audioUrl method, so Livewire threw
        // MethodNotFoundException as soon as the user clicked
        // any other component action (e.g. Delete). The URL
        // must now be read from initial state, not via $wire.
        //
        // We strip line comments first because the regression
        // note inside the source file mentions $wire.audioUrl
        // in a comment, and the module might mention the symbol
        // there in the future too. The contract is "no code
        // path calls it" — comments don't count.
        $raw = file_get_contents(base_path('resources/js/player/track-page-player.js'));
        $code = preg_replace('/^\s*\/\/.*$/m', '', (string) $raw);

        $this->assertStringNotContainsString('$wire.audioUrl(', $code);
        $this->assertStringContainsString('initial.audioUrl', $code);
    }

    public function test_global_player_module_exposes_register_function(): void
    {
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('export function registerGlobalPlayer(Alpine)', $module);
        $this->assertStringContainsString("Alpine.data('globalPlayer'", $module);
    }

    public function test_blade_view_no_longer_inlines_a_dead_script(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The old @push('head') + @once block was silently dropped
        // because the head partial doesn't render @stack('head'). If
        // it ever comes back, the registration has to live in
        // resources/js/app.js — not inline.
        $this->assertStringNotContainsString("@push('head')", $view);
        $this->assertStringNotContainsString('Alpine.data(\'globalPlayer\'', $view);
    }

    public function test_blade_view_still_uses_global_player_data_factory(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        // The factory is called with an initial-state object
        // (containing the user's queue) so the player can
        // auto-advance without a server roundtrip.
        $this->assertStringContainsString('x-data="globalPlayer(', $view);
        $this->assertStringContainsString('$initialQueue', $view);
    }

    public function test_track_page_uses_track_page_player_data_factory(): void
    {
        $view = file_get_contents(
            base_path('resources/views/livewire/tracks/show.blade.php'),
        );

        $this->assertStringContainsString('x-data="trackPagePlayer(', $view);
        $this->assertStringContainsString('data-test="play-button"', $view);
        $this->assertStringContainsString('data-test="play-on-global-button"', $view);
    }

    public function test_global_player_module_syncs_height_to_css_variable(): void
    {
        // The bottom padding on the main content area uses
        // var(--player-height), which the Alpine data factory
        // writes from the actual rendered bar height. If the
        // factory ever stops publishing that var, content will
        // be clipped behind the fixed bar. Lock the contract.
        $module = file_get_contents(base_path('resources/js/player/global-player.js'));

        $this->assertStringContainsString('_syncPlayerHeight', $module);
        $this->assertStringContainsString("'--player-height'", $module);
        $this->assertStringContainsString('ResizeObserver', $module);
        $this->assertStringContainsString('getBoundingClientRect', $module);
    }

    public function test_global_player_bar_is_48px_tall(): void
    {
        // The fixed bar must be 48 px tall (h-12) so the
        // --player-height contract the layouts depend on stays
        // predictable. Lock the Tailwind class so a future edit
        // to the inner div (py-X, h-X) can't silently make the
        // bar grow or shrink and drift the layout's bottom
        // padding.
        $blade = file_get_contents(
            base_path('resources/views/livewire/player/global-player.blade.php'),
        );

        $this->assertStringContainsString('h-12', $blade);
    }

    public function test_app_layout_uses_dynamic_player_height_padding(): void
    {
        $layout = file_get_contents(
            base_path('resources/views/layouts/app.blade.php'),
        );

        $this->assertStringContainsString('var(--player-height', $layout);
    }

    public function test_landing_layout_uses_dynamic_player_height_padding(): void
    {
        $layout = file_get_contents(
            base_path('resources/views/layouts/landing.blade.php'),
        );

        $this->assertStringContainsString('var(--player-height', $layout);
    }

    public function test_main_paddings_have_generous_fallback_to_prevent_first_paint_clip(): void
    {
        // On first paint --player-height is unset (Alpine init
        // hasn't run yet). The fallback in the var() call must
        // be at least the height of the bar so the page never
        // flashes with the bottom row of content hidden behind
        // the player.
        $app = file_get_contents(base_path('resources/views/layouts/app.blade.php'));
        $landing = file_get_contents(base_path('resources/views/layouts/landing.blade.php'));

        $this->assertStringContainsString('var(--player-height,3rem)', $app);
        $this->assertStringContainsString('var(--player-height,3rem)', $landing);
    }

    public function test_sidebar_max_height_accounts_for_player(): void
    {
        // The flux:sidebar with `sticky` adds max-h-dvh
        // internally, which lets its bottom extend behind the
        // global player. The layout must override that with a
        // dynamic value derived from --player-height so the
        // bottom nav items (Repository / Documentation / user
        // menu) stay accessible.
        $sidebar = file_get_contents(
            base_path('resources/views/layouts/app/sidebar.blade.php'),
        );

        $this->assertStringContainsString('var(--player-height', $sidebar);
        $this->assertStringContainsString('100dvh', $sidebar);
    }
}
