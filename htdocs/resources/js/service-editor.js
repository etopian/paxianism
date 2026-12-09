// The service editor's Tiptap scope.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body. Only the METHOD BODIES may use the full language: the inline
// Blade expressions that CALL them stay inside the tiny grammar of
// the CSP build (`@click="toggleBold()"`, `:class="{ ...: bold() }"`).
//
// Tiptap is the rich-text engine of the service editor. The module
// mounts a Tiptap `Editor` on the `x-ref="editor"` host, seeds it
// with the saved HTML, keeps the document synced into the Livewire
// `bodyHtml` property (deferred: the value rides along with the next
// action -- the save), and drives the FLOATING TOOLBAR: a
// `BubbleMenu` pill that floats over the selection, wired to the
// toggle commands (`x-ref="toolbar"` in the view).
//
// The IMAGE button opens the MEDIA MANAGER (the Livewire `showMedia`
// modal); picking a row there hands the URL back to this scope,
// which inserts it at the CURRENT selection. Tiptap keeps the
// selection in its editor STATE (not in the DOM), so it survives the
// modal taking the focus -- no saved-range bookkeeping needed.
//
// Images are `tiptap-image-plus` nodes: the extension adds resize
// handles and an alignment popover (its icons load from
// fonts.gstatic.com -- the CSP `img-src` allowlist carries the host).
// The alignment travels as an `alignment` ATTRIBUTE on the `<img>`,
// which `App\Support\HtmlSanitizer` keeps.
//
// The server sanitizes whatever HTML arrives (see
// `App\Support\HtmlSanitizer`, called from `Service::boot()`), so the
// editor is a convenience, never a security boundary.

import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { BubbleMenu } from '@tiptap/extension-bubble-menu';
import { Placeholder } from '@tiptap/extensions';
import { ImagePlus } from 'tiptap-image-plus';

const SYNC_DEBOUNCE_MS = 300;

export function registerServiceEditor(Alpine) {
    Alpine.data('serviceEditor', () => {
        // The Tiptap instance, held in a CLOSURE -- NOT on the
        // data object. Alpine wraps every property of the data
        // object in its reactive proxy, and a PROXIED editor is
        // broken: `editor.state` then hands ProseMirror a proxied
        // doc, and the next transaction fails ProseMirror's
        // identity check ("Applying a mismatched transaction").
        // Only the state Alpine must render (selectedMedia) is a
        // data property.
        let editor = null;

        return {
        // The media row the manager has picked (an id from the
        // media library grid). The INSERT asks the server for the
        // URL -- the id is untrusted input and `mediaUrlFor()`
        // answers null for a row that is not the acting persona's
        // own.
        selectedMedia: null,

        // Reactive MIRRORS of the toolbar state. Alpine cannot see
        // the closure editor (that is the point of the closure),
        // so the view's `:class` bindings read these plain booleans
        // and `syncToolbar()` keeps them true on every transaction.
        activeText: true,
        activeH2: false,
        activeH3: false,
        activeBold: false,
        activeItalic: false,
        activeUnderline: false,
        activeStrike: false,
        activeLink: false,
        activeQuote: false,
        activeCode: false,
        activeOl: false,
        activeUl: false,

        init() {
            const host = this.$refs.editor;
            const toolbar = this.$refs.toolbar;

            if (! host || ! toolbar || host.dataset.tiptapReady === '1') {
                return;
            }

            host.dataset.tiptapReady = '1';

            editor = new Editor({
                element: host,
                content: this.$wire.bodyHtml || '',
                extensions: [
                    StarterKit.configure({
                        heading: { levels: [2, 3] },
                    }),
                    Placeholder.configure({
                        placeholder: 'Describe the service. What is included, how it works, how to reach you.',
                    }),
                    ImagePlus.configure({
                        inline: false,
                        allowBase64: false,
                    }),
                    BubbleMenu.configure({
                        // The pill floats over the selection. It is
                        // positioned `absolute` from the start (the
                        // view sets `visibility`, never `display`),
                        // so it takes no layout space before the
                        // first selection.
                        element: toolbar,
                    }),
                ],
            });

            // Sync the document into the Livewire property. The
            // update is DEFERRED: it travels with the next request
            // (the save) instead of firing one per keystroke.
            let timer = null;

            editor.on('update', () => {
                if (timer !== null) {
                    clearTimeout(timer);
                }

                timer = setTimeout(() => {
                    timer = null;
                    this.$wire.set('bodyHtml', editor.getHTML(), true);
                }, SYNC_DEBOUNCE_MS);
            });

            // The toolbar's active states follow EVERY transaction
            // (typing, selection moves, toggles).
            editor.on('transaction', () => this.syncToolbar());
        },

        // Mirror the editor state into the reactive booleans the
        // toolbar's `:class` bindings read.
        syncToolbar() {
            if (! editor) {
                return;
            }

            this.activeText = ! editor.isActive('heading', { level: 2 }) && ! editor.isActive('heading', { level: 3 });
            this.activeH2 = editor.isActive('heading', { level: 2 });
            this.activeH3 = editor.isActive('heading', { level: 3 });
            this.activeBold = editor.isActive('bold');
            this.activeItalic = editor.isActive('italic');
            this.activeUnderline = editor.isActive('underline');
            this.activeStrike = editor.isActive('strike');
            this.activeLink = editor.isActive('link');
            this.activeQuote = editor.isActive('blockquote');
            this.activeCode = editor.isActive('codeBlock');
            this.activeOl = editor.isActive('orderedList');
            this.activeUl = editor.isActive('bulletList');
        },

        destroy() {
            if (editor) {
                editor.destroy();
                editor = null;
            }
        },

        // The href of the link under the selection ('' when the
        // selection carries none).
        linkHref() {
            if (! editor || ! editor.isActive('link')) {
                return '';
            }

            return String(editor.getAttributes('link').href ?? '');
        },

        // -- toolbar commands ---------------------------------------------

        toggleBold() {
            if (editor) {
                editor.chain().focus().toggleBold().run();
            }
        },

        toggleItalic() {
            if (editor) {
                editor.chain().focus().toggleItalic().run();
            }
        },

        toggleUnderline() {
            if (editor) {
                editor.chain().focus().toggleUnderline().run();
            }
        },

        toggleStrike() {
            if (editor) {
                editor.chain().focus().toggleStrike().run();
            }
        },

        // A heading level of 0 means "paragraph": plain text.
        setHeading(level) {
            if (! editor) {
                return;
            }

            if (level === 0) {
                editor.chain().focus().setParagraph().run();

                return;
            }

            editor.chain().focus().toggleHeading({ level }).run();
        },

        // Ask for the URL in the browser's own prompt (CSP-safe:
        // no inline input markup, no third-party dialog). An EMPTY
        // answer removes the link, a cancelled prompt does nothing.
        setLink() {
            if (! editor) {
                return;
            }

            const current = this.linkHref();
            const href = window.prompt('Link URL (leave empty to remove):', current);

            if (href === null) {
                return;
            }

            if (href.trim() === '') {
                editor.chain().focus().unsetLink().run();

                return;
            }

            editor.chain().focus().setLink({ href: href.trim() }).run();
        },

        toggleBlockquote() {
            if (editor) {
                editor.chain().focus().toggleBlockquote().run();
            }
        },

        toggleCodeBlock() {
            if (editor) {
                editor.chain().focus().toggleCodeBlock().run();
            }
        },

        toggleOrderedList() {
            if (editor) {
                editor.chain().focus().toggleOrderedList().run();
            }
        },

        toggleBulletList() {
            if (editor) {
                editor.chain().focus().toggleBulletList().run();
            }
        },

        // "Clear formatting": strip every mark from the selection
        // and turn its blocks back into paragraphs.
        clearFormatting() {
            if (editor) {
                editor.chain().focus().unsetAllMarks().clearNodes().run();
            }
        },

        // -- the media manager ---------------------------------------------

        // Open the media manager. The insert lands at the CURRENT
        // selection: Tiptap keeps it in its editor state, so it
        // survives the modal taking the focus.
        openMediaManager() {
            if (! editor) {
                return;
            }

            this.$wire.set('showMedia', true);
        },

        // Insert the SELECTED media row into the document. The URL
        // is fetched from the server (the scoped lookup answers
        // null for a foreign or deleted row), the image is inserted
        // at the current selection, and the modal closes.
        async insertSelected() {
            const id = this.selectedMedia;

            if (! editor || ! id) {
                return;
            }

            const url = await this.$wire.call('mediaUrlFor', id);

            if (! url) {
                // The row is gone (deleted) or belongs to
                // another persona; keep the modal open and
                // drop the stale selection.
                this.selectedMedia = null;

                return;
            }

            this.selectedMedia = null;

            // Close the modal first, then put the focus (and the
            // caret) back on the editor. The image is inserted
            // AFTER the selection (at its end) -- the selected
            // text stays; a bare caret inserts at the caret.
            this.$wire.set('showMedia', false);

            const at = editor.state.selection.to;

            editor.chain().focus().insertContentAt(at, {
                type: 'imagePlus',
                attrs: { src: url },
            }).run();
        },
        };
    });
}
