{{-- The public "About" page (`/about`).

     The mission statement of the platform. It renders on the
     LANDING layout, so a visitor who has never signed in can read
     it, and the header links to it for everybody (see
     `App\Navigation\MainMenu`).

     The page is pure content -- there is no state and no action
     behind it. It is a Livewire component only so it takes part
     in the `wire:navigate` transitions and carries its own title.

     The palette is the house one: zinc neutrals with a rose
     accent. --}}

<div class="mx-auto w-full max-w-3xl space-y-10 py-6 sm:py-10" data-test="about-page">
    {{-- The hero --}}
    <header class="space-y-3" data-test="about-hero">
        <p class="text-xs font-semibold uppercase tracking-widest text-rose-600 dark:text-rose-400">
            {{ __('Our mission') }}
        </p>

        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl dark:text-zinc-50" data-test="about-title">
            {{ __('About Paxianism') }}
        </h1>

        <p class="text-lg text-zinc-600 dark:text-zinc-300" data-test="about-tagline">
            {{ __('Music with a conscience. Culture with a purpose.') }}
        </p>
    </header>

    {{-- The preamble --}}
    <section class="space-y-4" data-test="about-intro">
        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Music has the power to shape minds, influence generations, and define the culture we live in. But what happens when the very art that once inspired humanity begins to celebrate moral decline, glorify corruption, normalize vulgarity, and strip society of its values?') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We believe music can be more than entertainment. It can be a voice for truth, a source of reflection, a celebration of humanity, and a force for positive change.') }}
        </p>

        <p class="text-base font-semibold text-zinc-900 dark:text-zinc-100" data-test="about-born">
            {{ __('Paxianism was born from this belief.') }}
        </p>
    </section>

    {{-- Our Mission --}}
    <section class="space-y-4" data-test="about-mission">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Our Mission') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Paxianism is a music platform dedicated to promoting meaningful, morally conscious, and culturally responsible music.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We stand against the growing normalization of depravity in popular culture — not by rejecting music, creativity, or artistic freedom, but by offering a better alternative.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Our mission is to give a platform to artists, musicians, producers, and creative minds who believe that music should uplift rather than degrade, inspire rather than corrupt, and unite rather than divide.') }}
        </p>
    </section>

    {{-- Music Beyond Entertainment --}}
    <section class="space-y-4" data-test="about-beyond">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Music Beyond Entertainment') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We believe that art carries responsibility. Every song tells a story, communicates an idea, and leaves an impression.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We want to encourage music that:') }}
        </p>

        <ul class="space-y-2" data-test="about-values">
            @foreach ([
                __('Promotes dignity, respect, compassion, and human values.'),
                __('Challenges hypocrisy, injustice, corruption, and social decay.'),
                __('Celebrates peace, love, humanity, and cultural identity.'),
                __('Encourages critical thinking, self-awareness, and personal growth.'),
                __('Gives meaningful expression to the realities and struggles of society.'),
            ] as $value)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.check-badge class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $value }}</span>
                </li>
            @endforeach
        </ul>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We welcome different musical genres, languages, cultures, and artistic perspectives. What matters is not simply how music sounds, but what it communicates.') }}
        </p>
    </section>

    {{-- A Different Voice in a Changing Culture --}}
    <section class="space-y-4" data-test="about-voice">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('A Different Voice in a Changing Culture') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We recognize that today’s cultural landscape is complex. Not every popular trend represents progress, and not everything presented as freedom contributes to human dignity.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Paxianism seeks to challenge harmful cultural narratives through creativity, thoughtful expression, and music with substance.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We are not here to silence voices. We are here to create space for voices that deserve to be heard.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We believe meaningful music can question the status quo, expose contradictions, challenge both left-wing and right-wing hypocrisy, and encourage people to think beyond imposed narratives.') }}
        </p>
    </section>

    {{-- Discovery Without Algorithms. The section is about how the
         platform itself works: discovery is curated and
         chronological, never algorithmic. --}}
    <section class="space-y-4" data-test="about-discovery">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Discovery Without Algorithms') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('At Paxianism, we believe music discovery should remain a human experience.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We do not use AI-driven recommendation systems to decide what people should listen to, nor do we use behavioral algorithms to manipulate listening habits or push music into people’s feeds.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We believe listeners deserve the freedom to explore music on their own terms, and artists deserve an opportunity to be discovered without depending on opaque recommendation systems.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Music on Paxianism is discovered through:') }}
        </p>

        <ul class="space-y-2" data-test="about-discovery-methods">
            @foreach ([
                __('Human curation'),
                __('Independent exploration'),
                __('Chronological releases'),
                __('Artist recommendations'),
                __('Community playlists'),
                __('Editorial selections'),
            ] as $method)
                <li class="flex items-start gap-3 text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
                    <flux:icon.magnifying-glass class="mt-1 size-4 shrink-0 text-rose-500" />
                    <span>{{ $method }}</span>
                </li>
            @endforeach
        </ul>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We value genuine artistic expression over engagement metrics, meaningful discovery over endless consumption, and personal choice over automated influence.') }}
        </p>

        <p class="text-base font-semibold text-zinc-900 dark:text-zinc-100" data-test="about-discovery-closing">
            {{ __('We don’t push music down people’s throats. We give them the freedom to discover it themselves.') }}
        </p>
    </section>

    {{-- Our Vision --}}
    <section class="space-y-4" data-test="about-vision">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Our Vision') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We envision a global community of conscious artists and listeners who see music as an instrument of positive cultural influence.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('A community where creativity has purpose, artistic freedom comes with awareness, and musical expression contributes something meaningful to society.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We want to build a space where independent artists can share their work, discover one another, connect with audiences, and become part of a movement that values substance over sensation.') }}
        </p>
    </section>

    {{-- Why Paxianism? --}}
    <section class="space-y-4" data-test="about-name">
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Why Paxianism?') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('The name represents our aspiration for a more peaceful, thoughtful, and morally conscious culture.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Peace is not merely the absence of conflict. It is also reflected in how we treat one another, what we celebrate, what we create, and what we pass on to future generations.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('We believe a better culture begins with better ideas — and music can help carry those ideas across generations.') }}
        </p>
    </section>

    {{-- Join the Movement --}}
    <section
        class="space-y-4 rounded-lg border border-zinc-200 bg-zinc-50 p-6 sm:p-8 dark:border-zinc-700 dark:bg-zinc-800/40"
        data-test="about-join"
    >
        <h2 class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">
            {{ __('Join the Movement') }}
        </h2>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Whether you are an artist creating meaningful music or a listener searching for something beyond the ordinary, there is a place for you here.') }}
        </p>

        <p class="text-base leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('Create with purpose. Listen with awareness. Express with responsibility.') }}
        </p>

        <p class="text-base font-semibold text-zinc-900 dark:text-zinc-100" data-test="about-closing">
            {{ __('Paxianism — Not just music. A voice for a better culture.') }}
        </p>

        <div class="flex flex-wrap gap-3 pt-1">
            @guest
                <a
                    href="{{ route('register') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="about-join-register"
                >
                    <flux:icon.user-plus class="size-4" />
                    {{ __('Join Paxianism') }}
                </a>

                <a
                    href="{{ route('login') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800"
                    data-test="about-join-login"
                >
                    <flux:icon.arrow-right-start-on-rectangle class="size-4" />
                    {{ __('Log in') }}
                </a>
            @endguest

            @auth
                <a
                    href="{{ route('tracks.upload') }}"
                    wire:navigate
                    class="inline-flex items-center gap-2 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-600"
                    data-test="about-join-upload"
                >
                    <flux:icon.arrow-up-tray class="size-4" />
                    {{ __('Upload a track') }}
                </a>
            @endauth
        </div>
    </section>
</div>
