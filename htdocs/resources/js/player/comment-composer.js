// Alpine data factory for the comment composer on the track page.
// Reads the shared `Alpine.store('playerPosition')` (registered by
// player-store.js; written by the global player and the inline
// track-page player on every `timeupdate`) to:
//   - show a reactive `Comment at 2:42` placeholder whenever the
//     user has active playback on this track (and falls back to
//     `Add a comment…` otherwise);
//   - capture the current position in milliseconds on submit and
//     pass it as the `ts` argument to `$wire.call('postComment',
//     ts)` so the comment row gets a SoundCloud-style "▶ 2:42"
//     timestamp pill that seeks when clicked.
//
// `ts` is bound to the form's `wire:submit.prevent="$wire.postComment(ts)"`,
// so all the form has to do is hand `ts` back to Livewire; the
// local captureTs() helper exists only for ergonomic half-typed
// cases (e.g. when the wire:submit.prevent is combined with an
// `@submit` listener that wants to read ts first). The presence
// of `$wire.postComment(ts)` in the markup means we never need
// to call $wire directly here.
//
// Registered from resources/js/app.js during `alpine:init`.

export function registerCommentComposer(Alpine) {
    Alpine.data('commentComposer', (config) => ({
        // Id of the track this composer is bound to. The shared
        // `playerPosition` store also carries the trackId of the
        // *currently dominant* player — when they don't match we
        // assume the user isn't playing the track this composer is
        // for, and fall back to no-time-anchored behaviour.
        trackId: config.trackId,
        // Min and max height in pixels for the auto-expanding
        // textarea. The min matches the visual baseline the
        // textarea renders at with rows="2" (about 48 px at
        // the composer's text-sm leading-6 styling) so an
        // empty field never shrinks below the rest of the
        // form's chrome. The max (~200 px) is roughly 7-8
        // lines of text; past that the textarea scrolls
        // internally instead of growing, which matches
        // SoundCloud's own comment field. The two values are
        // also passed to the Blade template so the visual
        // `min-h-[Npx] max-h-[Npx]` Tailwind utilities stay
        // in lock-step with the JS clamp.
        minHeight: config.minHeight ?? 48,
        maxHeight: config.maxHeight ?? 200,
        // Hard character limit for the comment body. Mirrors the
        // `max:2000` server-side rule in
        // `App\Livewire\Actions\PostComment` and the
        // `maxlength="2000"` HTML attribute on the textarea, so
        // the three layers (HTML cap → server validation → visible
        // counter) agree. Surfaced as a reactive getter below and
        // passed to the Blade template so the "X / N" indicator
        // stays in lock-step with the cap the user is editing
        // against.
        maxChars: config.maxChars ?? 2000,
        // Local mirror of the textarea contents. Two-way bound with
        // `wire:model.live.debounce.150ms="newCommentBody"` on the
        // markup so the Post button's disabled state and the
        // server-side state stay in sync without a manual forward.
        body: '',
        // Latest captured playback position (ms). Set by the
        // `captureTs()` helper or read live from the store on each
        // render via the `store` getter.
        ts: 0,
        // @ mention autocomplete state. `suggestedUsers` is the
        // list rendered in the dropdown below the textarea
        // (empty array = no dropdown); `mentionStart` is the
        // position of the `@` that opened the current mention
        // (or null when no mention is in progress), and is
        // used by `selectMention()` to splice the chosen
        // username back into the body at the right offset.
        // `mentionQuery` is the partial username the user is
        // currently typing (used to position the dropdown
        // caret and to roundtrip to the server as the LIKE
        // pattern).
        suggestedUsers: [],
        mentionStart: null,
        mentionQuery: '',
        // Highlight index for keyboard navigation through the
        // suggestion dropdown. -1 means "no row highlighted";
        // ArrowDown / ArrowUp on the textarea increment /
        // decrement; Enter on a highlighted row selects it.
        mentionActiveIndex: -1,

        init() {
            // Bootstrap the local body mirror from whatever
            // Livewire's newCommentBody holds at mount time. The
            // watcher below keeps it in sync on every server push
            // AND collapses the textarea back to its min height
            // after a successful post (when newCommentBody is
            // reset to '').
            this.body = (this.$wire.newCommentBody ?? '') + '';

            this.$watch('$wire.newCommentBody', (value) => {
                this.body = value ?? '';
                // Wait for Alpine to push the new value into the
                // DOM (the textarea's `x-model` is the two-way
                // binding source) before measuring scrollHeight.
                // Without $nextTick, the watcher fires on the
                // value change but the DOM still has the old
                // value, so scrollHeight returns the pre-reset
                // height and the textarea stays large.
                this.$nextTick(() => this.expand());
            });

            // When the user clicks "Reply" on a comment,
            // `startReply()` sets `$wire.replyToCommentId` and
            // the Blade view re-renders with a "Replying to
            // @username [Cancel]" header above the composer.
            // We also want to focus the textarea so the user
            // can start typing immediately, and scroll the
            // composer into view (the reply button is in the
            // comment list, which is below the composer on
            // long pages).
            //
            // The watcher only fires on the null → int
            // transition (entering reply mode). It does NOT
            // refocus when replyToCommentId goes back to null
            // after a successful post (int → null) or a cancel
            // — refocusing there would be a UX surprise (the
            // user just hit Post; they don't expect the
            // textarea to grab focus again).
            this.$watch('$wire.replyToCommentId', (newValue, oldValue) => {
                if (newValue !== null && oldValue === null) {
                    this.$nextTick(() => {
                        const el = this.$refs.composer;
                        if (! el) {
                            return;
                        }
                        el.focus();
                        // Move the caret to the end of the
                        // pre-filled `@username ` so the user
                        // can start typing the rest of the
                        // reply without reaching for End.
                        el.setSelectionRange(this.body.length, this.body.length);
                    });
                }
            });

            // On mount, snap the height to the current body so a
            // comment that survived a validation error (and
            // therefore was preserved by wire:model) doesn't
            // render at the rows="2" default and then visibly
            // jump on the first keystroke.
            this.$nextTick(() => this.expand());
        },

        // Read the playerPosition store (registered by
        // player-store.js). Returning the live store object lets
        // the reactive getter below re-render whenever any field
        // on the store changes.
        get store() {
            if (! window.Alpine || ! window.Alpine.store) {
                return { trackId: null, positionMs: 0 };
            }
            return window.Alpine.store('playerPosition') ?? { trackId: null, positionMs: 0 };
        },

        // Reactive placeholder: when the user's player is pointed
        // at this track and has a position > 0, show
        // "Comment at 2:42"; otherwise fall back to "Add a
        // comment…". The label string is intentionally translated
        // from the calling view's `__('Add a comment…')` by a
        // hard-coded fallback because translations live in PHP
        // (`__()`) and the composer JS doesn't import them; the
        // comma-separated "Comment at" + locale-English "m:ss"
        // keeps things readable for the common case.
        get placeholder() {
            const s = this.store;
            if (! s || s.trackId !== this.trackId || ! Number.isFinite(s.positionMs) || s.positionMs <= 0) {
                return 'Add a comment…';
            }
            const sec = Math.floor(s.positionMs / 1000);
            const m = Math.floor(sec / 60);
            const ss = (sec % 60).toString().padStart(2, '0');
            return `Comment at ${m}:${ss}`;
        },

        // Number of whitespace-separated words in the current
        // body, 0 for an empty / whitespace-only field. Used by
        // the "5 words" indicator under the textarea. The split
        // is on `/\s+/` so runs of spaces, tabs, or newlines
        // count as a single separator (which is the standard
        // wc-style behaviour). An empty trim short-circuits to
        // 0 so the indicator never reads "0 words" \u2014 it
        // already reads "0 words" once the user starts typing a
        // single word, which is the right UX.
        get wordCount() {
            const trimmed = (this.body ?? '').trim();
            if (! trimmed) {
                return 0;
            }
            return trimmed.split(/\s+/).filter((w) => w.length > 0).length;
        },

        // Current body length in characters. Matches the
        // semantics of the `maxlength` HTML attribute (JS string
        // length, which counts UTF-16 code units) so the
        // displayed "X / 2000" never disagrees with what the
        // browser would actually accept if the user pasted the
        // same string. An emoji like \ud83d\ude00 reads as length
        // 2 here and length 2 in `maxlength` \u2014 same
        // denominator.
        get charCount() {
            return (this.body ?? '').length;
        },

        // The 90% threshold of the character cap.
        //
        // The counter turns amber at 90% of the cap (a warning) and
        // rose at the cap itself. The threshold is computed HERE
        // and not in the template: the expression language of the
        // CSP-safe Alpine build knows no `Math` global, so
        // `Math.floor(maxChars * 0.9)` in an attribute would fail.
        get warningThreshold() {
            return Math.floor(this.maxChars * 0.9);
        },

        // Capture the current player position into `ts`. Called
        // from `submit()` (which the form's `@submit.prevent`
        // dispatches) right before Livewire forwards `ts` to
        // `postComment`. The server-side action
        // (`App\Livewire\Actions\PostComment`) clamps <= 0 to null
        // so a brief out-of-range reading from wavesurfer can't
        // poison the column. We also defensively repeat the clamp
        // here so a stale value doesn't render as "0:00" in the
        // pill (the server treats null and 0 the same; the pill
        // would treat 0 as anchored).
        captureTs() {
            const s = this.store;
            this.ts = (s.trackId === this.trackId && s.positionMs > 0)
                ? Math.floor(s.positionMs)
                : 0;
            return this.ts;
        },

        // Form-submit handler, bound to the form's
        // `@submit.prevent="submit()"` in
        // `resources/views/livewire/tracks/show.blade.php`.
        //
        // We can't use `wire:submit.prevent="postComment(ts)"`
        // here because Livewire's wire directives don't have
        // access to Alpine `x-data` scope — `ts` would resolve to
        // `undefined` from the wire expression's perspective. The
        // earlier attempt used a multi-statement expression
        // (`wire:submit.prevent="captureTs(); $wire.postComment(ts)"`);
        // Livewire parses the leading identifier as a method name
        // and threw `MethodNotFoundException` for `captureTs`.
        //
        // The fix lives entirely on the Alpine side: this method
        // runs in the Alpine scope (so `this.ts`, `this.body`,
        // and `this.captureTs()` all resolve correctly), calls
        // captureTs to refresh `this.ts` from the store, and
        // hands it to `$wire.postComment(ts)` — the standard
        // Alpine→Livewire bridge call.
        //
        // Empty body is a no-op. The submit button is also
        // disabled via `x-bind:disabled="body.trim() === ''"`
        // for instant visual feedback; this guard is belt-and-
        // braces for keyboard-driven submits that might bypass
        // the disabled state.
        //
        // The `$wire.postComment(ts)` call is the same method
        // `wire:target="postComment"` is listening for on the
        // submit button, so the "Posting…" spinner swap and the
        // `wire:loading.attr="disabled"` directive still fire —
        // they target the method by name, not the trigger source.
        submit() {
            if (this.body.trim() === '') {
                return;
            }
            this.captureTs();
            // Read `ts` into a local first so the value we hand to
            // Livewire is exactly what captureTs just set, even if
            // Alpine's reactivity fires again before the call lands
            // (rare, but defensive against future refactors).
            const ts = this.ts;
            this.$wire.postComment(ts);
        },

        // Resize the textarea to fit its current contents.
        // Called from the textarea's `x-init`, `@input`, and
        // the `$watch('$wire.newCommentBody', ...)` handler
        // above (so it also fires after a successful post
        // when the server resets the body to '').
        //
        // The two-step dance (`height = 'auto'` then back to
        // `scrollHeight`) is the standard "auto-resize"
        // technique: setting `height = 'auto'` first lets the
        // browser recompute `scrollHeight` from the *current*
        // content (including the user's just-deleted text),
        // so when the user clears a long comment the field
        // shrinks instead of staying pinned at the previous
        // height. The min/max clamp keeps the field from
        // collapsing below the rows="2" baseline or growing
        // past the max-height cap.
        //
        // `this.$refs.composer` is the textarea itself (the
        // form is `this.$el`). We use a ref rather than
        // `this.$el` because `x-data` is on the form, not
        // the textarea.
        expand() {
            const el = this.$refs.composer;
            if (! el) {
                return;
            }
            el.style.height = 'auto';
            const next = Math.min(
                Math.max(el.scrollHeight, this.minHeight),
                this.maxHeight,
            );
            el.style.height = next + 'px';
        },

        // @ mention detection. Called from the textarea's
        // `@input` (after `expand()`) on every keystroke. Reads
        // the current cursor position from the DOM and looks
        // backward for the last `@` that is either at the
        // start of the textarea or preceded by whitespace (so
        // `user@example.com` doesn't trigger an autocomplete).
        //
        // If the partial username after that `@` is non-empty
        // and contains no whitespace, calls `searchUsers()` to
        // populate `suggestedUsers`. Otherwise clears the
        // dropdown.
        //
        // The function is async because it calls the Livewire
        // bridge (`$wire.call('searchUsers', partial)` returns
        // a Promise). The keystroke handler doesn't await it
        // (it just fires-and-forgets); the awaited result lands
        // in `suggestedUsers` and Alpine re-renders the
        // dropdown reactively.
        async detectMention() {
            const el = this.$refs.composer;
            if (! el) {
                return;
            }
            const cursor = el.selectionStart;
            const before = (this.body ?? '').slice(0, cursor);
            const atIdx = before.lastIndexOf('@');
            if (atIdx === -1) {
                this._closeMention();
                return;
            }
            // The char immediately before `@` must be either
            // nothing or whitespace; otherwise the `@` is part
            // of a longer token (e.g. an email) and shouldn't
            // open a mention.
            const charBefore = atIdx > 0 ? before[atIdx - 1] : ' ';
            if (charBefore !== ' ' && charBefore !== '\n' && charBefore !== '\t') {
                this._closeMention();
                return;
            }
            // The partial username must be a single token (no
            // spaces). If the user has already moved past the
            // username (typed a space), close the dropdown.
            const partial = before.slice(atIdx + 1);
            if (/\s/.test(partial)) {
                this._closeMention();
                return;
            }
            this.mentionStart = atIdx;
            this.mentionQuery = partial;
            this.mentionActiveIndex = -1;
            await this.searchUsers(partial);
        },

        // The `@input` handler of the textarea.
        //
        // The CSP-safe build of Alpine reads ONE expression, so
        // the two statements the view used to carry (`expand();
        // detectMention()`) live here instead.
        onInput() {
            this.expand();
            this.detectMention();
        },

        // The avatar of a user of the mention dropdown.
        //
        // A template literal cannot be written in an attribute
        // (the CSP-safe Alpine build has no backticks), so the
        // path is built here.
        avatarUrl(user) {
            if (! user || ! user.avatar_path) {
                return '';
            }

            return '/storage/' + user.avatar_path;
        },

        // The initials of a user of the mention dropdown ("Ada
        // Lovelace" -> "AL").
        //
        // The arrow function the view used to carry cannot be
        // written in an attribute either.
        initials(user) {
            if (! user || ! user.name) {
                return '';
            }

            const parts = String(user.name)
                .trim()
                .split(/\s+/)
                .filter((part) => part !== '');

            return parts
                .slice(0, 2)
                .map((part) => part.charAt(0))
                .join('')
                .toUpperCase();
        },

        // Close the mention dropdown. Called whenever the user
        // moves the cursor away from the `@partial` token (by
        // typing a space, deleting the `@`, navigating with
        // arrow keys, or clicking outside the textarea). All
        // three state slots are cleared in one shot so the
        // Blade view's `x-show` binding on the dropdown
        // collapses immediately.
        _closeMention() {
            this.suggestedUsers = [];
            this.mentionStart = null;
            this.mentionQuery = '';
            this.mentionActiveIndex = -1;
        },

        // Fetch user suggestions for the current partial
        // username. Returns the result into `suggestedUsers`.
        // Empty / blank partials skip the roundtrip and just
        // clear the dropdown.
        async searchUsers(partial) {
            const q = (partial ?? '').trim();
            if (q === '') {
                this.suggestedUsers = [];
                return;
            }
            try {
                const result = await this.$wire.call('searchUsers', q);
                // Livewire's `$wire.call` returns the deserialised
                // value when the method has a declared return
                // type; guard for both shapes (array vs wrapped)
                // so a future Livewire change can't silently break
                // the dropdown.
                this.suggestedUsers = Array.isArray(result) ? result : [];
            } catch (e) {
                // If the request fails (network blip, session
                // expired, etc.) fall back to an empty dropdown
                // rather than a stale or partial list.
                this.suggestedUsers = [];
            }
        },

        // Insert the chosen user into the body at the
        // remembered `@` position, replacing whatever the user
        // typed after the `@` with the canonical username.
        // Sets the cursor just after the inserted text so the
        // user can keep typing the rest of the comment
        // immediately.
        //
        // The replacement is done against the local `body`
        // mirror (which `x-model` then writes back to the
        // textarea) — we never splice directly into the DOM
        // because the Livewire `wire:model.live.debounce.
        // 150ms` binding would race with a direct DOM mutation
        // and the next Livewire roundtrip would clobber it.
        selectMention(user) {
            if (this.mentionStart === null || ! user) {
                return;
            }
            const el = this.$refs.composer;
            const cursor = el ? el.selectionStart : (this.body ?? '').length;
            const body = this.body ?? '';
            const before = body.slice(0, this.mentionStart);
            const after = body.slice(cursor);
            // Use the canonical username from the server
            // (`user.username`) rather than whatever the user
            // typed, so `@John` becomes `@john-2` (or whatever
            // the actual match was) and the mention always
            // resolves to a real profile.
            const inserted = '@' + user.username + ' ';
            this.body = before + inserted + after;
            this._closeMention();
            this.$nextTick(() => {
                if (! el) {
                    return;
                }
                const pos = before.length + inserted.length;
                el.focus();
                el.setSelectionRange(pos, pos);
            });
        },

        // Keyboard navigation through the suggestion dropdown
        // AND Enter-to-submit on the composer. Bound to the
        // textarea via `@keydown="onComposerKeydown($event)"`
        // in the Blade view.
        //
        // Behaviour:
        //   - ArrowDown / ArrowUp   navigate the dropdown
        //     highlight (only when the dropdown is open).
        //   - Enter (no shift)      when a mention is
        //     highlighted, selects it; when the dropdown is
        //     closed and the body is non-empty, submits the
        //     comment (matching the SoundCloud / Twitter
        //     convention). When the dropdown is open and no
        //     row is highlighted, falls through to the
        //     textarea's native newline handling so the user
        //     who is mid-typing `@al` and decides not to
        //     pick a suggestion just gets a newline.
        //   - Enter (with shift)    always falls through so
        //     Shift+Enter inserts a newline.
        //   - Escape                closes the dropdown
        //     (only when the dropdown is open).
        //
        // All keybindings are explicit; anything else falls
        // through to the textarea's native handler.
        onComposerKeydown(event) {
            // Mention dropdown nav. We always run the
            // ArrowDown / ArrowUp / Escape branches first
            // because those are pure dropdown controls and
            // make sense regardless of the cursor state.
            if (this.suggestedUsers.length > 0) {
                const max = this.suggestedUsers.length - 1;
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    this.mentionActiveIndex = this.mentionActiveIndex >= max
                        ? 0
                        : this.mentionActiveIndex + 1;
                    return;
                }
                if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    this.mentionActiveIndex = this.mentionActiveIndex <= 0
                        ? max
                        : this.mentionActiveIndex - 1;
                    return;
                }
                if (event.key === 'Enter' && this.mentionActiveIndex >= 0) {
                    // A row is highlighted — Enter selects
                    // it. Without a highlight, Enter falls
                    // through to the newline (the user is
                    // mid-typing the partial mention and we
                    // don't want to submit just because they
                    // pressed Enter to add a newline).
                    event.preventDefault();
                    this.selectMention(this.suggestedUsers[this.mentionActiveIndex]);
                    return;
                }
                if (event.key === 'Escape') {
                    event.preventDefault();
                    this._closeMention();
                    return;
                }
            }
            // No dropdown row is highlighted (or the dropdown
            // is closed). Enter (without shift) submits; with
            // shift, fall through so a newline is inserted.
            // The guard against an empty body matches the
            // Post button's `x-bind:disabled` so the
            // keyboard and mouse paths agree.
            if (event.key === 'Enter' && ! event.shiftKey) {
                if (this.body.trim() === '') {
                    return;
                }
                event.preventDefault();
                this.submit();
            }
        },
    }));
}
