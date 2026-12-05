import PhotoSwipeLightbox from 'photoswipe/lightbox';
import 'photoswipe/style.css';

const MAX_STARS = 5;

/**
 * The rating and favourite state is rendered by the server onto every image
 * link, so the lightbox always starts from what the database says.
 */
function readState(anchor) {
    return {
        rating: Number(anchor.dataset.rating || 0),
        favorite: anchor.dataset.favorite === '1',
        average: anchor.dataset.average ? Number(anchor.dataset.average) : null,
        count: Number(anchor.dataset.count || 0),
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('photoGallery', (config = {}) => ({
        lightbox: null,
        viewed: new Set(),

        init() {
            this.lightbox = new PhotoSwipeLightbox({
                gallery: this.$root,
                children: 'a[data-photo-id]',
                pswpModule: () => import('photoswipe'),
                bgOpacity: 0.96,
                paddingFn: () => ({ top: 48, bottom: 112, left: 8, right: 8 }),
            });

            this.lightbox.on('uiRegister', () => {
                this.registerPhotoBar();
                this.registerDownloadButton();
            });
            this.lightbox.on('change', () => this.trackView());

            this.lightbox.init();
        },

        destroy() {
            this.lightbox?.destroy();
            this.lightbox = null;
        },

        currentAnchor() {
            return this.lightbox?.pswp?.currSlide?.data?.element ?? null;
        },

        /**
         * A view is counted once per image for every visit to the page; the
         * server also de-duplicates per session.
         */
        trackView() {
            const id = this.currentAnchor()?.dataset.photoId;

            if (! id || this.viewed.has(id)) {
                return;
            }

            this.viewed.add(id);
            this.$wire.trackView(Number(id));
        },

        icon(name) {
            const source = this.$refs.icons?.content.querySelector(`[data-icon="${name}"]`);

            return source ? source.cloneNode(true) : document.createTextNode('');
        },

        summary(state) {
            if (! state.count || state.average === null) {
                return config.labels.noRatings;
            }

            const count = state.count === 1
                ? config.labels.oneRating
                : config.labels.manyRatings.replace(':count', state.count);

            return `${state.average.toFixed(1)} · ${count}`;
        },

        /**
         * A bar along the bottom of the lightbox with the title, description and
         * camera details of the image, and the rating and favourite controls.
         */
        registerPhotoBar() {
            this.lightbox.pswp.ui.registerElement({
                name: 'photo-bar',
                order: 9,
                isButton: false,
                appendTo: 'root',
                onInit: (element, pswp) => {
                    const details = document.createElement('div');
                    details.className = 'pswp__photo-details';

                    const actions = this.buildActions();

                    element.append(details, actions.element);

                    pswp.on('change', () => {
                        const anchor = this.currentAnchor();
                        const caption = anchor?.querySelector('[data-pswp-caption]');

                        details.innerHTML = caption ? caption.innerHTML : '';

                        if (anchor) {
                            actions.paint(readState(anchor));
                        }
                    });
                },
            });
        },

        /**
         * A download link in the top bar. It only shows for an image whose
         * gallery allows downloads; the lightbox is also marked while such an
         * image is open so the copyright protection leaves it alone.
         */
        registerDownloadButton() {
            this.lightbox.pswp.ui.registerElement({
                name: 'download-button',
                order: 8,
                isButton: true,
                tagName: 'a',
                title: config.labels.download,
                ariaLabel: config.labels.download,
                html: {
                    isCustomSVG: true,
                    inner: '<path d="M20.5 14.3 17.1 18V10h-2.2v7.9l-3.4-3.6L10 16l6 6.1 6-6.1ZM23 23H9v2h14Z" id="pswp__icn-download"/>',
                    outlineID: 'pswp__icn-download',
                },
                onInit: (element, pswp) => {
                    element.setAttribute('download', '');
                    element.setAttribute('target', '_blank');
                    element.setAttribute('rel', 'noopener');

                    pswp.on('change', () => {
                        const allowed = pswp.currSlide?.data?.element?.hasAttribute('data-allow-download') ?? false;

                        element.style.display = allowed ? '' : 'none';
                        pswp.element.toggleAttribute('data-allow-download', allowed);

                        if (allowed) {
                            element.href = pswp.currSlide.data.src;
                        }
                    });
                },
            });
        },

        buildActions() {
            const wrapper = document.createElement('div');
            wrapper.className = 'pswp__photo-actions';

            const stars = document.createElement('div');
            stars.className = 'pswp__stars';
            stars.setAttribute('role', 'group');
            stars.setAttribute('aria-label', config.labels.rate);

            const starButtons = [];

            for (let value = 1; value <= MAX_STARS; value++) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'pswp__star';
                button.dataset.value = String(value);
                button.setAttribute('aria-label', config.labels.rateStars.replace(':stars', value));
                button.append(this.icon('star'));

                stars.append(button);
                starButtons.push(button);
            }

            const summary = document.createElement('span');
            summary.className = 'pswp__rating-summary';

            const favorite = document.createElement('button');
            favorite.type = 'button';
            favorite.className = 'pswp__favorite';
            favorite.setAttribute('aria-label', config.labels.favorite);
            favorite.append(this.icon('heart'));

            wrapper.append(stars, summary, favorite);

            const paint = (state) => {
                starButtons.forEach((button, index) => {
                    button.toggleAttribute('data-active', index < state.rating);
                    button.setAttribute('aria-pressed', String(index + 1 === state.rating));
                });

                summary.textContent = this.summary(state);
                favorite.setAttribute('aria-pressed', String(state.favorite));
            };

            stars.addEventListener('click', async (event) => {
                const button = event.target.closest('button[data-value]');
                const anchor = this.currentAnchor();

                if (! button || ! anchor) {
                    return;
                }

                const value = Number(button.dataset.value);
                const before = readState(anchor);

                paint({ ...before, rating: before.rating === value ? 0 : value });

                const state = await this.$wire.rate(Number(anchor.dataset.photoId), value);

                if (state?.count !== undefined && this.currentAnchor() === anchor) {
                    paint(state);
                }
            });

            favorite.addEventListener('click', async () => {
                const anchor = this.currentAnchor();

                if (! anchor) {
                    return;
                }

                const before = readState(anchor);

                paint({ ...before, favorite: ! before.favorite });

                const state = await this.$wire.toggleFavorite(Number(anchor.dataset.photoId));

                if (state?.count !== undefined && this.currentAnchor() === anchor) {
                    paint(state);
                }
            });

            return { element: wrapper, paint };
        },
    }));
});
