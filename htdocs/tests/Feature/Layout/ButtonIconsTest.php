<?php

declare(strict_types=1);

namespace Tests\Feature\Layout;

use Tests\TestCase;

/**
 * Every button in the app carries an icon.
 *
 * A bare text button is easy to miss and easy to mistake for a
 * label; an icon gives the control a shape the eye can find and
 * says what it does before it is read. The rule is enforced
 * here so a new button cannot quietly ship without one.
 *
 * The icons come from Flux (`<flux:icon.heart />`) or from an
 * inline `<svg>` (the brand glyphs, the Simple Icons paths).
 * The icons are decorative -- the accessible name comes from the
 * button's text or its `aria-label` -- so they carry no label of
 * their own.
 *
 * Two buttons are exempt: they show a person's AVATAR (the
 * comment marker on the track page's waveform and the mention
 * suggestion in the comment composer), which is a better visual
 * than an icon would be.
 */
class ButtonIconsTest extends TestCase
{
    /**
     * The buttons that carry no icon, and why.
     *
     * The first two show a person's AVATAR (the comment marker on
     * the track page's waveform and the mention suggestion in the
     * comment composer), which is a better visual than an icon
     * would be. The third is the pagination's page number: the
     * number IS its content, an icon would say nothing.
     *
     * @var list<string>
     */
    private const WITHOUT_ICON = [
        'data-test="comment-marker"',
        'data-test="comment-mention-option"',
        'wire:click="gotoPage(',
        // The media manager's pick button shows the image's own
        // THUMBNAIL -- the same class of exception as the avatar:
        // the content it displays is a better visual than any icon.
        'data-test="service-media-pick"',
        // The track page's cover opens the LIGHTBOX: the button IS
        // the cover, so the picture is the content (an icon on top
        // of it would be noise).
        'data-test="track-cover-lightbox"',
    ];

    public function test_every_button_carries_an_icon(): void
    {
        $offenders = [];

        foreach ($this->views() as $view) {
            $source = file_get_contents($view);

            foreach ($this->buttons($source) as $button) {
                if ($this->hasIcon($button)) {
                    continue;
                }

                foreach (self::WITHOUT_ICON as $exempt) {
                    if (str_contains($button, $exempt)) {
                        continue 2;
                    }
                }

                $offenders[] = $view.': '.trim(preg_replace('/\s+/', ' ', $button));
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Every button must carry an icon (a Flux icon or an inline <svg>).\n"
                .implode("\n", $offenders)
        );
    }

    public function test_every_flux_button_carries_an_icon(): void
    {
        $offenders = [];

        foreach ($this->views() as $view) {
            $source = file_get_contents($view);

            foreach ($this->buttons($source, 'flux:button') as $button) {
                // The icon can be an attribute (`icon="plus"`) or
                // a slot (`<flux:icon ... />` -- or an icon Blade
                // component such as `<x-share-nodes-icon />` --
                // inside the button).
                if (preg_match('/\bicon(:[a-z]+)?=/', $button)) {
                    continue;
                }

                if (str_contains($button, '<flux:icon') || $this->hasIconComponent($button)) {
                    continue;
                }

                $offenders[] = $view.': '.trim(preg_replace('/\s+/', ' ', $button));
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Every <flux:button> must carry an icon.\n".implode("\n", $offenders)
        );
    }

    public function test_the_icons_are_decorative(): void
    {
        // The icons must not carry their own text: the button's
        // label (or its aria-label) is the accessible name, and
        // `<flux:icon>` renders an `aria-hidden` SVG by itself. A
        // `title` attribute on the icon would be announced twice.
        foreach ($this->views() as $view) {
            $source = file_get_contents($view);

            $this->assertDoesNotMatchRegularExpression(
                '/<flux:icon\.[a-z0-9-]+[^>]*\stitle=/',
                $source,
                'A Flux icon must not carry a title attribute: the button\'s label is the accessible name ('.$view.')',
            );
        }
    }

    /**
     * The Blade views of the app (the published vendor views are
     * included: the pagination overrides are ours too).
     *
     * @return list<string>
     */
    private function views(): array
    {
        $views = [];

        $directory = new \RecursiveDirectoryIterator(
            resource_path('views'),
            \FilesystemIterator::SKIP_DOTS,
        );

        foreach (new \RecursiveIteratorIterator($directory) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $views[] = $file->getPathname();
            }
        }

        sort($views);

        return $views;
    }

    /**
     * The button blocks in a view.
     *
     * @return list<string>
     */
    private function buttons(string $source, string $tag = 'button'): array
    {
        preg_match_all('/<'.$tag.'\b[^>]*>.*?<\/'.$tag.'>/s', $source, $matches);

        return $matches[0] ?? [];
    }

    /**
     * Whether the button carries an icon.
     */
    private function hasIcon(string $button): bool
    {
        return str_contains($button, '<svg')
            || str_contains($button, '<flux:icon')
            || $this->hasIconComponent($button);
    }

    /**
     * Whether the button carries an icon BLADE COMPONENT
     * (`<x-share-nodes-icon />`, `<x-share-icon name="x" />`).
     *
     * The app inlines some glyphs in a component instead of an
     * `<svg>` (the share mark, the brand glyphs of the share
     * targets), and those are icons just the same.
     */
    private function hasIconComponent(string $button): bool
    {
        return (bool) preg_match('/<x-[a-z0-9-]*icon\b/', $button);
    }
}
