{{-- Community creation form. Mounted at
     `/communities/create`. Auth-only (the route
     is inside the auth+verified middleware
     group); a guest hitting this URL is bounced
     to /login by the middleware before this
     view ever renders.

     The form has two fields: name (required, 3-80
     chars) and description (optional, max 500
     chars). The slug is generated server-side
     from the name; we don't expose it on the
     form. The "Create" button calls
     `wire:click="save"` which validates and
     creates the community + owner membership in
     a single transaction. --}}

<div class="mx-auto w-full max-w-2xl space-y-6" data-test="community-create">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-create-title">
            Create a community
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            A community is a place for people to come together around a topic. You'll be the owner.
        </p>
    </header>

    <form wire:submit="save" class="space-y-4" data-test="community-create-form">
        <div class="space-y-2">
            <label for="community-name" class="block text-sm font-medium">
                Name <span class="text-red-500">*</span>
            </label>
            <input
                id="community-name"
                type="text"
                wire:model="name"
                maxlength="80"
                required
                autofocus
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="community-create-name-input"
            >
            @error('name')
                <p class="text-sm text-red-600" data-test="community-create-name-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2">
            <label for="community-description" class="block text-sm font-medium">
                Description <span class="text-zinc-400">(optional)</span>
            </label>
            <textarea
                id="community-description"
                wire:model="description"
                rows="4"
                maxlength="500"
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="community-create-description-input"
            ></textarea>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ strlen($description) }} / 500
            </p>
            @error('description')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center gap-3">
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                data-test="community-create-submit"
            >
                <flux:icon.plus class="h-4 w-4" />
                {{ __('Create community') }}
            </button>
            <a
                href="{{ route('communities.discover') }}"
                class="text-sm text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
                data-test="community-create-cancel"
            >
                Cancel
            </a>
        </div>
    </form>
</div>
