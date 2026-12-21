{{-- The SUBMISSION FORM (`/research/submit`).

     A manuscript is submitted by an ACCOUNT (the corresponding
     author). The co-authors are named in the form -- they do not
     have to have accounts on the platform, which is what lets a
     group of researchers outside the platform publish together.

     The AI-authorship disclosure is part of the form: which tools
     took part in the writing, what they did, and who is
     accountable for the result. --}}
<div class="mx-auto w-full max-w-[900px] space-y-6">
    <header class="space-y-2">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="research-submit-title">
            {{ __('Submit a manuscript') }}
        </h1>

        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            {{ __('The manuscript is checked for its references before it is reviewed. When the checks are done, three AI reviewers read it independently and their reports are published with the article.') }}
        </p>
    </header>

    <form wire:submit="submit" class="space-y-6">
        {{-- The details. --}}
        <section class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <x-section-heading icon="document-text">
                {{ __('The manuscript') }}
            </x-section-heading>

            <div class="space-y-2">
                <label for="research-title" class="block text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('Title') }}
                </label>
                <input
                    id="research-title"
                    type="text"
                    wire:model="title"
                    required
                    maxlength="255"
                    class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-submit-title-input"
                >
                @error('title') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="space-y-2">
                <label for="research-abstract" class="block text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('Abstract') }}
                </label>
                <textarea
                    id="research-abstract"
                    wire:model="abstract"
                    rows="6"
                    required
                    maxlength="{{ (int) config('research.submission.max_abstract_length') }}"
                    class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-submit-abstract-input"
                ></textarea>
                @error('abstract') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="space-y-2">
                <label for="research-body" class="block text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('The article') }}
                </label>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Markdown. The body is rendered when the manuscript is submitted.') }}
                </p>
                <textarea
                    id="research-body"
                    wire:model="bodyMarkdown"
                    rows="18"
                    required
                    maxlength="{{ (int) config('research.submission.max_body_length') }}"
                    class="w-full rounded-md border border-zinc-300 px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-submit-body-input"
                ></textarea>
                @error('bodyMarkdown') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="space-y-2">
                <label for="research-discipline" class="block text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('Track') }}
                </label>
                <select
                    id="research-discipline"
                    wire:model="discipline"
                    class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-submit-discipline-select"
                >
                    @foreach ($disciplines as $key => $track)
                        <option value="{{ $key }}">{{ $track['name'] }}</option>
                    @endforeach
                </select>
                @error('discipline') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </section>

        {{-- The keywords. --}}
        <section class="space-y-3 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <x-section-heading icon="tag">
                {{ __('Keywords') }}
            </x-section-heading>

            @if ($keywords !== [])
                <ul class="flex flex-wrap gap-2" data-test="research-keywords-list">
                    @foreach ($keywords as $index => $entry)
                        <li class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-sm dark:bg-zinc-800">
                            <span>{{ $entry }}</span>
                            <button
                                type="button"
                                wire:click="removeKeyword({{ $index }})"
                                class="text-zinc-500 hover:text-rose-600"
                                title="{{ __('Remove the keyword') }}"
                                aria-label="{{ __('Remove the keyword :keyword', ['keyword' => $entry]) }}"
                                data-test="research-keyword-remove"
                            >
                                <flux:icon.x-mark class="h-3.5 w-3.5" />
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="flex gap-2">
                <input
                    type="text"
                    wire:model="keyword"
                    wire:keydown.enter.prevent="addKeyword"
                    maxlength="60"
                    placeholder="{{ __('Add a keyword') }}"
                    class="flex-1 rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-keyword-input"
                >
                <button
                    type="button"
                    wire:click="addKeyword"
                    class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3 py-2 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                    data-test="research-keyword-add"
                >
                    <flux:icon.plus class="h-4 w-4" />
                    {{ __('Add') }}
                </button>
            </div>
        </section>

        {{-- The authors. --}}
        <section class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <x-section-heading icon="user-group">
                {{ __('The authors') }}
            </x-section-heading>

            @error('authors') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

            <div class="space-y-4">
                @foreach ($authors as $index => $author)
                    <div class="space-y-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700" data-test="research-author-{{ $index }}">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label for="research-author-name-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('Name') }}
                                </label>
                                <input
                                    id="research-author-name-{{ $index }}"
                                    type="text"
                                    wire:model="authors.{{ $index }}.name"
                                    required
                                    maxlength="255"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-author-name"
                                >
                                @error('authors.'.$index.'.name') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="space-y-1">
                                <label for="research-author-email-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('Email') }}
                                </label>
                                <input
                                    id="research-author-email-{{ $index }}"
                                    type="email"
                                    wire:model="authors.{{ $index }}.email"
                                    maxlength="255"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-author-email"
                                >
                                @error('authors.'.$index.'.email') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>

                            <div class="space-y-1">
                                <label for="research-author-affiliation-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('Affiliation') }}
                                </label>
                                <input
                                    id="research-author-affiliation-{{ $index }}"
                                    type="text"
                                    wire:model="authors.{{ $index }}.affiliation"
                                    maxlength="255"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-author-affiliation"
                                >
                            </div>

                            <div class="space-y-1">
                                <label for="research-author-orcid-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('ORCID iD') }}
                                </label>
                                <input
                                    id="research-author-orcid-{{ $index }}"
                                    type="text"
                                    wire:model="authors.{{ $index }}.orcid"
                                    placeholder="0000-0002-1825-0097"
                                    maxlength="64"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-author-orcid"
                                >
                                @error('authors.'.$index.'.orcid') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                                <input
                                    type="radio"
                                    wire:model.live="authors.{{ $index }}.corresponding"
                                    value="1"
                                    @checked($author['corresponding'])
                                    class="border-zinc-300 text-rose-500 focus:ring-rose-500"
                                    data-test="research-author-corresponding"
                                >
                                {{ __('Corresponding author') }}
                            </label>

                            <button
                                type="button"
                                wire:click="removeAuthor({{ $index }})"
                                @disabled($author['corresponding'])
                                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:hover:bg-zinc-800"
                                title="{{ __('Remove the author') }}"
                                data-test="research-author-remove"
                            >
                                <flux:icon.trash class="h-3.5 w-3.5" />
                                {{ __('Remove') }}
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <button
                type="button"
                wire:click="addAuthor"
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                data-test="research-author-add"
            >
                <flux:icon.user-plus class="h-4 w-4" />
                {{ __('Add an author') }}
            </button>
        </section>

        {{-- The references. --}}
        <section class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <x-section-heading icon="link">
                {{ __('References') }}
            </x-section-heading>

            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Every reference is checked against OpenAlex and Crossref before the review begins. Give each one its DOI or its title so it can be checked.') }}
            </p>

            <div class="space-y-3">
                @foreach ($references as $index => $reference)
                    <div class="space-y-2 rounded-md border border-zinc-200 p-3 dark:border-zinc-700" data-test="research-reference-{{ $index }}">
                        <div class="space-y-1">
                            <label for="research-reference-raw-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                {{ __('The reference') }}
                            </label>
                            <input
                                id="research-reference-raw-{{ $index }}"
                                type="text"
                                wire:model="references.{{ $index }}.raw"
                                maxlength="1000"
                                placeholder="{{ __('Smith, J. (2020). A title. The Journal.') }}"
                                class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                data-test="research-reference-raw"
                            >
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label for="research-reference-doi-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('DOI') }}
                                </label>
                                <input
                                    id="research-reference-doi-{{ $index }}"
                                    type="text"
                                    wire:model="references.{{ $index }}.doi"
                                    maxlength="255"
                                    placeholder="10.1038/nature12373"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-reference-doi"
                                >
                            </div>

                            <div class="space-y-1">
                                <label for="research-reference-year-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    {{ __('Year') }}
                                </label>
                                <input
                                    id="research-reference-year-{{ $index }}"
                                    type="number"
                                    wire:model="references.{{ $index }}.year"
                                    min="1000"
                                    max="3000"
                                    class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                    data-test="research-reference-year"
                                >
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="removeReference({{ $index }})"
                            class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            title="{{ __('Remove the reference') }}"
                            data-test="research-reference-remove"
                        >
                            <flux:icon.trash class="h-3.5 w-3.5" />
                            {{ __('Remove') }}
                        </button>
                    </div>
                @endforeach
            </div>

            <button
                type="button"
                wire:click="addReference"
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                data-test="research-reference-add"
            >
                <flux:icon.plus class="h-4 w-4" />
                {{ __('Add a reference') }}
            </button>
        </section>

        {{-- The AI-authorship disclosure. --}}
        <section class="space-y-4 rounded-lg border border-zinc-200 p-5 dark:border-zinc-800">
            <x-section-heading icon="sparkles">
                {{ __('AI authorship disclosure') }}
            </x-section-heading>

            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Say plainly which AI tools took part in the writing and who is accountable for the result. The disclosure is published with the article.') }}
            </p>

            <label class="inline-flex items-center gap-2 text-sm text-zinc-800 dark:text-zinc-100">
                <input
                    type="checkbox"
                    wire:model="disclosureUsed"
                    class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500"
                    data-test="research-disclosure-used"
                >
                {{ __('An AI tool took part in the preparation of this manuscript') }}
            </label>

            <div class="space-y-3">
                @foreach ($disclosureTools as $index => $tool)
                    <div class="grid gap-3 rounded-md border border-zinc-200 p-3 sm:grid-cols-3 dark:border-zinc-700" data-test="research-disclosure-tool-{{ $index }}">
                        <div class="space-y-1">
                            <label for="research-tool-name-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                {{ __('The tool') }}
                            </label>
                            <input
                                id="research-tool-name-{{ $index }}"
                                type="text"
                                wire:model="disclosureTools.{{ $index }}.name"
                                maxlength="120"
                                class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                data-test="research-disclosure-tool-name"
                            >
                            @error('disclosureTools.'.$index.'.name') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <div class="space-y-1">
                            <label for="research-tool-version-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                {{ __('Version') }}
                            </label>
                            <input
                                id="research-tool-version-{{ $index }}"
                                type="text"
                                wire:model="disclosureTools.{{ $index }}.version"
                                maxlength="60"
                                class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                data-test="research-disclosure-tool-version"
                            >
                        </div>

                        <div class="space-y-1">
                            <label for="research-tool-purpose-{{ $index }}" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                {{ __('What it did') }}
                            </label>
                            <select
                                id="research-tool-purpose-{{ $index }}"
                                wire:model="disclosureTools.{{ $index }}.purpose"
                                class="w-full rounded-md border border-zinc-300 px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                                data-test="research-disclosure-tool-purpose"
                            >
                                @foreach ($purposes as $purpose)
                                    <option value="{{ $purpose }}">
                                        {{ \App\Support\Research\ResearchDisclosures::purposeLabel($purpose) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <button
                            type="button"
                            wire:click="removeDisclosureTool({{ $index }})"
                            class="inline-flex items-center gap-1.5 self-start rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            title="{{ __('Remove the tool') }}"
                            data-test="research-disclosure-tool-remove"
                        >
                            <flux:icon.trash class="h-3.5 w-3.5" />
                            {{ __('Remove') }}
                        </button>
                    </div>
                @endforeach
            </div>

            <button
                type="button"
                wire:click="addDisclosureTool"
                class="inline-flex items-center gap-1.5 rounded-md border border-zinc-300 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                data-test="research-disclosure-tool-add"
            >
                <flux:icon.plus class="h-4 w-4" />
                {{ __('Add a tool') }}
            </button>

            <div class="space-y-1">
                <label for="research-disclosure-statement" class="block text-sm font-medium text-zinc-800 dark:text-zinc-100">
                    {{ __('Who is accountable for the work') }}
                </label>
                <textarea
                    id="research-disclosure-statement"
                    wire:model="disclosureStatement"
                    rows="3"
                    maxlength="2000"
                    placeholder="{{ __('The analysis and every conclusion are the author\'s own work.') }}"
                    class="w-full rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                    data-test="research-disclosure-statement-input"
                ></textarea>
                @error('disclosureStatement') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </section>

        <div class="flex justify-end">
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-rose-700 disabled:opacity-50"
                data-test="research-submit-button"
            >
                <flux:icon.paper-airplane class="h-4 w-4" />
                {{ __('Submit the manuscript') }}
            </button>
        </div>
    </form>
</div>
