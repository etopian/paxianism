<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Seo;
use App\Support\SeoContext;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The public "Pricing" page (`/pricing`).
 *
 * The plans of the platform, in the shape of a Castos-style
 * pricing sheet: a hero with the promise, a monthly/annual
 * billing toggle, one card per plan, an "included in every plan"
 * grid, a side-by-side comparison table, an FAQ and a final CTA
 * banner.
 *
 * THE PLANS ARE ALLOWANCES, NOT FEATURES. The platform gives
 * every account the whole feature set -- what a plan buys is
 * ROOM: hours of audio storage (`users.storage_limit_seconds`,
 * default 3 h) and the number of public identities the account
 * owns (`users.personas_limit`, default 5). The numbers on this
 * page are therefore written to agree with the code defaults
 * (`StorageQuota::DEFAULT_LIMIT_SECONDS`, the personas limit of
 * the registration path); when one of them changes, change the
 * copy here with it. There is no checkout flow yet: a paid
 * allowance is granted by the administrators, so the paid CTAs
 * point at the support address and the free CTA points at the
 * registration form.
 *
 * Like the About / Features / Install pages it lives on the
 * LANDING layout, it is pure content (no state, no query, no
 * action), and it is still a Livewire component so it takes part
 * in the `wire:navigate` transitions and carries its own title.
 */
#[Layout('layouts.landing')]
#[Title('Pricing')]
class Pricing extends Component
{
    /**
     * The support address the paid plans point at. There is no
     * checkout flow, so "Contact us" is the honest CTA.
     */
    public const SUPPORT_EMAIL = 'hello@paxianism.com';

    public function render(): View
    {
        // The SEO metadata of the page.
        app(SeoContext::class)->set(Seo::forStaticPage(
            'Pricing',
            __('Simple plans for musicians of every stage and size. Listening is free forever, every artist starts with 3 hours of audio, and paid plans simply add room.', [
                'site' => (string) config('app.name', 'Paxianism'),
            ]),
            route('pricing.show'),
        ));

        return view('livewire.pricing', [
            'plans' => $this->plans(),
            'included' => $this->included(),
        ]);
    }

    /**
     * The plans, in display order. The second and third card
     * carry BOTH prices (monthly and annual); the billing toggle
     * on the page only changes which of the two is emphasized --
     * the annual one always says "2 months free".
     *
     * @return list<array{key: string, name: string, icon: string, tagline: string, popular: bool, monthly: ?int, yearly: ?int, from: bool, cta: string, cta_route: ?string, cta_mailto: ?string, cta_note: string, features: list<string>}>
     */
    public function plans(): array
    {
        return [
            [
                'key' => 'artist',
                'name' => 'Artist',
                'icon' => 'musical-note',
                'tagline' => __('For the first release and the hundredth listener. Everything you need to put your sound out into the world.'),
                'popular' => false,
                'monthly' => null,
                'yearly' => null,
                'from' => false,
                'cta' => __('Create your account'),
                'cta_route' => 'register',
                'cta_mailto' => null,
                'cta_note' => __('No credit card. No trial clock.'),
                'features' => [
                    __('3 hours of audio storage'),
                    __('Up to 5 personas'),
                    __('Unlimited listeners and plays'),
                    __('Audience statistics by country'),
                    __('Playlists, albums and an events calendar'),
                    __('Comments, lyrics and the embeddable player'),
                ],
            ],
            [
                'key' => 'studio',
                'name' => 'Studio',
                'icon' => 'speaker-wave',
                'tagline' => __('For artists releasing steadily. Room for a growing catalogue and more than one project.'),
                'popular' => true,
                'monthly' => 9,
                'yearly' => 90,
                'from' => false,
                'cta' => __('Get more room'),
                'cta_route' => 'register',
                'cta_mailto' => null,
                'cta_note' => __('Start free and ask us to move you up.'),
                'features' => [
                    __('Everything in Artist, plus:'),
                    __('20 hours of audio storage'),
                    __('Up to 25 personas'),
                    __('Room for an active release schedule'),
                    __('Space for bands, aliases and side projects'),
                ],
            ],
            [
                'key' => 'label',
                'name' => 'Label',
                'icon' => 'building-library',
                'tagline' => __('For teams and high-volume publishers that need a whole roster under one roof.'),
                'popular' => false,
                'monthly' => 29,
                'yearly' => 290,
                'from' => true,
                'cta' => __('Contact us'),
                'cta_route' => null,
                'cta_mailto' => self::SUPPORT_EMAIL,
                'cta_note' => __('We will set the allowances with you.'),
                'features' => [
                    __('Everything in Studio, plus:'),
                    __('Unlimited audio storage'),
                    __('Unlimited personas — a whole roster'),
                    __('Personal assistance from the team'),
                ],
            ],
        ];
    }

    /**
     * What every plan includes, in display order. These are the
     * things the platform does not gate: they ship with the
     * account, whatever the allowance.
     *
     * @return list<array{icon: string, title: string, copy: string}>
     */
    public function included(): array
    {
        return [
            [
                'icon' => 'users',
                'title' => __('Unlimited listeners'),
                'copy' => __('There is no cap on how large an audience can grow. Streams, plays, likes and reposts are unlimited on every plan.'),
            ],
            [
                'icon' => 'chart-bar',
                'title' => __('Audience statistics, not names'),
                'copy' => __('Plays by country, source and referrer. No addresses stored, no listener profiles — the numbers, never the people.'),
            ],
            [
                'icon' => 'code-bracket',
                'title' => __('The embeddable player'),
                'copy' => __('Give any track to blogs, radio stations and sites with a ready-to-paste iframe that plays anywhere.'),
            ],
            [
                'icon' => 'rectangle-stack',
                'title' => __('Albums and playlists'),
                'copy' => __('Albums are releases with a cover and a date. Playlists are curation. Both are yours to build and share.'),
            ],
            [
                'icon' => 'calendar-days',
                'title' => __('An events calendar'),
                'copy' => __('Announce dates with venues, cities and ticket links, and your followers hear about every one of them.'),
            ],
            [
                'icon' => 'newspaper',
                'title' => __('Articles about any track'),
                'copy' => __('Write about your own releases — or about somebody else\'s song. The track pins itself to the piece.'),
            ],
            [
                'icon' => 'briefcase',
                'title' => __('A services listing'),
                'copy' => __('Offer mixing, mastering, session work — a rich-text listing with its own page and a public directory.'),
            ],
            [
                'icon' => 'user-group',
                'title' => __('Communities'),
                'copy' => __('Build a home for a scene: posts, comments, moderation and a mod log, with the pinned tracks of the genre.'),
            ],
        ];
    }
}
