// The profile hero's cropper preview scope.
//
// The scope lives in a bundled module (and not in an inline `x-data`
// object) because the CSP-safe build of Alpine -- the one Livewire
// ships when `livewire.csp_safe` is on -- cannot parse a function
// body.
//
// The hero shows a preview of the avatar / banner the user is
// cropping right now (a blob URL -- the file is not saved yet).
// When the edit modal closes, the preview is dropped again: the
// saved image on disk (or the re-rendered no-banner state) is the
// new ground truth.

export function registerCropperPreview(Alpine) {
    Alpine.data('cropperPreview', (config = {}) => ({
        // The Livewire property that says whether the edit modal is
        // open. The profile page watches `showEditProfileModal`,
        // the community page watches `showEditCommunityModal`.
        watchProperty: config.watchProperty ?? 'showEditProfileModal',
        // The event that tells the cropper instances on the page to
        // tear themselves down.
        closedEvent: config.closedEvent ?? 'profile-modal-closed',
        previewAvatarUrl: null,
        previewBannerUrl: null,

        init() {
            window.addEventListener('cropper:editAvatar:preview-ready', (e) => {
                this.previewAvatarUrl = e.detail.previewUrl;
            });

            window.addEventListener('cropper:editAvatar:preview-cleared', () => {
                this.previewAvatarUrl = null;
            });

            window.addEventListener('cropper:editBanner:preview-ready', (e) => {
                this.previewBannerUrl = e.detail.previewUrl;
            });

            window.addEventListener('cropper:editBanner:preview-cleared', () => {
                this.previewBannerUrl = null;
            });

            // When the edit modal closes (either via the user
            // clicking Cancel or Save changes, both of which flip
            // showEditProfileModal to false in the Livewire
            // component), the Livewire action has either persisted
            // or discarded the pending avatar / banner. Either
            // way, the blob-URL preview is no longer relevant -- the
            // saved image on disk (or the re-rendered no-banner
            // state) is the new ground truth. Clear the preview so
            // the hero reverts to the saved URL and the in-memory
            // blob URL can be released.
            //
            // We use a plain $watch on the Livewire property
            // rather than a custom event because the modal is
            // closed by two different code paths (Cancel and Save
            // changes) and both go through
            // showEditProfileModal = false -- one watch point
            // covers both.
            //
            // $wire is set up by Livewire on the same root
            // element, so it is available here (Livewire's Alpine
            // plugin injects it).
            if (this.$wire && typeof this.$wire.$watch === 'function') {
                this.$wire.$watch(this.watchProperty, (isOpen) => {
                    if (isOpen) {
                        return;
                    }

                    // Modal closed -- clear both previews and tell
                    // any cropper instances on the page to reset
                    // themselves. The croppers listen for this
                    // event so they can tear down their Cropt
                    // instance, revoke their object URL, and
                    // transition back to idle. The main Cancel
                    // button (and the X button and the backdrop
                    // click) all close the modal via
                    // closeEditProfileModal, which sets
                    // showEditProfileModal to false -- but none of
                    // them go through the cropper own cancel
                    // method, so we have to broadcast the close
                    // here.
                    this.previewAvatarUrl = null;
                    this.previewBannerUrl = null;

                    window.dispatchAppEvent(this.closedEvent);
                });
            }
        },
    }));
}
