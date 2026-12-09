<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The sections of a public profile.
 *
 * A profile is a stack of tabs -- "Popular tracks", "Tracks",
 * "Albums", "Playlists", "Articles", "Services", "Events",
 * "Reposts". An artist can switch sections OFF: a profile that
 * shows nothing but the tracks is a perfectly normal choice, and
 * so is a profile without the reposts.
 *
 * This class is the single source of truth for the LIST of
 * sections. The profile page itself
 * (`App\Livewire\Profiles\Show::TABS`) owns the ROUTING (the URL
 * segment of every tab) and a test pins that the two agree -- so a
 * section can never exist in one place only.
 *
 * The LANDING tab ("All", which shows the tracks) is not a section:
 * it is the profile's home, and it goes with the "Tracks" section
 * (see `Persona::sectionVisible()`).
 */
final class ProfileSections
{
    /**
     * The sections, in the order the tab bar shows them.
     *
     * The labels are plain English -- the view translates them
     * (`__($def['label'])`), exactly like the tab bar does.
     *
     * @return array<string, string> slug => label
     */
    public static function all(): array
    {
        return [
            'popular-tracks' => 'Popular tracks',
            'tracks' => 'Tracks',
            'albums' => 'Albums',
            'sets' => 'Playlists',
            'articles' => 'Articles',
            'services' => 'Services',
            'events' => 'Events',
            'reposts' => 'Reposts',
        ];
    }

    /**
     * The slugs of the sections, in order.
     *
     * @return array<int, string>
     */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    /**
     * The label of one section.
     */
    public static function label(string $slug): string
    {
        return self::all()[$slug] ?? $slug;
    }
}
