{{-- Community settings. Mounted at
     `/c/{community:slug}/settings`. The
     mount-time check on the component
     403s for non-admins, so this view
     only renders for owners / admins.

     The form has:
     - name + description
     - feature toggles (text / image /
       link posts, voting, comments,
       post flair, require flair)
     - comment_max_depth (1-10)
     - min_account_age_days (0-365) -- a
       future feature; the field is
       here so the schema doesn't need
       a migration when the gate is
       enforced. --}}

<div class="mx-auto w-full max-w-2xl space-y-6" data-test="community-settings">
    <header class="space-y-1">
        <h1 class="text-2xl font-semibold sm:text-3xl" data-test="community-settings-title">
            Settings &mdash; c/{{ $community->slug }}
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            Edit your community's name, description, and feature toggles.
        </p>
    </header>

    <form wire:submit="save" class="space-y-6" data-test="community-settings-form">
        <div class="space-y-2">
            <label for="settings-name" class="block text-sm font-medium">Name</label>
            <input
                id="settings-name"
                type="text"
                wire:model="name"
                maxlength="80"
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="community-settings-name-input"
            >
            @error('name')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-2">
            <label for="settings-description" class="block text-sm font-medium">Description</label>
            <textarea
                id="settings-description"
                wire:model="description"
                rows="3"
                maxlength="500"
                class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                data-test="community-settings-description-input"
            ></textarea>
        </div>

        <fieldset class="space-y-3 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-test="community-settings-toggles">
            <legend class="text-sm font-semibold">Feature toggles</legend>

            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowTextPosts" data-test="community-settings-allow-text-posts">
                <span class="text-sm">Allow text posts</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowImagePosts" data-test="community-settings-allow-image-posts">
                <span class="text-sm">Allow image posts</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowLinkPosts" data-test="community-settings-allow-link-posts">
                <span class="text-sm">Allow link posts</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowVoting" data-test="community-settings-allow-voting">
                <span class="text-sm">Allow voting</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowComments" data-test="community-settings-allow-comments">
                <span class="text-sm">Allow comments</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="allowPostFlair" data-test="community-settings-allow-post-flair">
                <span class="text-sm">Allow post flair</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" wire:model="requirePostFlair" data-test="community-settings-require-post-flair">
                <span class="text-sm">Require post flair</span>
            </label>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <label for="settings-max-depth" class="block text-sm font-medium">Max comment depth</label>
                <input
                    id="settings-max-depth"
                    type="number"
                    wire:model="commentMaxDepth"
                    min="1"
                    max="10"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="community-settings-comment-max-depth-input"
                >
            </div>

            <div class="space-y-2">
                <label for="settings-min-age" class="block text-sm font-medium">Min account age (days)</label>
                <input
                    id="settings-min-age"
                    type="number"
                    wire:model="minAccountAgeDays"
                    min="0"
                    max="365"
                    class="block w-full rounded-md border border-zinc-200 bg-white px-3 py-2 text-base sm:text-sm dark:border-zinc-700 dark:bg-zinc-800"
                    data-test="community-settings-min-account-age-input"
                >
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-rose-500 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-600"
                data-test="community-settings-save"
            >
                <flux:icon.check class="h-4 w-4" />
                {{ __('Save settings') }}
            </button>
            <a
                href="{{ route('communities.show', ['community' => $community->slug]) }}"
                class="text-sm text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
            >Cancel</a>
        </div>
    </form>
</div>
