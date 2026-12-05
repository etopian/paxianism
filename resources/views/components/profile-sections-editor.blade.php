@props([
    /**
     * The name of the Livewire property the checkboxes bind to.
     * The property holds the slugs of the HIDDEN sections.
     */
    'property' => 'hiddenSections',

    /**
     * The sections that are currently hidden.
     *
     * @var array<int, string>
     */
    'hidden' => [],

    /**
     * The prefix of the data-test markers.
     */
    'testPrefix' => 'profile-sections',
])

{{-- The profile sections an artist can switch OFF.

     The list comes from `App\Support\ProfileSections` -- the same
     source the profile page's tab bar uses -- so a section can
     never exist in one place only.

     The property is bound with `wire:model.live`, so the checkboxes
     are the source of truth while the artist ticks them; the save
     button next to this block persists them. --}}
<ul class="space-y-2" data-test="{{ $testPrefix }}">
    @foreach (\App\Support\ProfileSections::all() as $slug => $label)
        <li>
            <label
                class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200"
                for="{{ $testPrefix }}-{{ $slug }}"
            >
                <input
                    id="{{ $testPrefix }}-{{ $slug }}"
                    type="checkbox"
                    value="{{ $slug }}"
                    wire:model.live="{{ $property }}"
                    @checked(in_array($slug, $hidden, true))
                    class="rounded border-zinc-300 text-rose-500 focus:ring-rose-500 focus:ring-offset-0 dark:border-zinc-600 dark:bg-zinc-800"
                    data-test="{{ $testPrefix }}-{{ $slug }}"
                />
                <span>{{ __($label) }}</span>
            </label>
        </li>
    @endforeach
</ul>
