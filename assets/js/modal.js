/**
 * EKWA Before After Gallery - Case popup (shared)
 *
 * The one case popup used by both the [ekwa_gallery] grid and the
 * [ekwa_category_carousel] slider, so the two always look and behave the
 * same. It expects the markup from includes/frontend/modal-template.php and
 * the styles in assets/css/modal.css, and must load before gallery.js and
 * carousel.js. Usage:
 *
 *     var popup = new EKWABagModal(element, {
 *         layout: 'classic',      // classic | split | immersive | lightbox | studio | framed
 *         showLabels: true,
 *         showCaseTitle: true,
 *         categories: tree,       // for the breadcrumb
 *         source: wrapperEl       // styling hooks are copied from it
 *     });
 *     popup.open(cases, index);
 */

(function() {
    'use strict';

    // Loaded once per page even when the gallery and the carousel each ask
    // for it (the delayed-loading option queues it for both).
    if (window.EKWABagModal) {
        return;
    }

    function qs(selector, parent) {
        return (parent || document).querySelector(selector);
    }

    function qsa(selector, parent) {
        return Array.prototype.slice.call((parent || document).querySelectorAll(selector));
    }

    // Escape values before they go into a template string.
    function esc(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Same as esc() but refuses script-bearing URL schemes.
    function escUrl(value) {
        var url = String(value === null || value === undefined ? '' : value).trim();
        if (/^\s*(javascript|vbscript):/i.test(url)) {
            return '';
        }
        return esc(url);
    }

    // Player markup for a case video ({type, src} from the server). It sits
    // in the popup under the photos and only plays when the visitor presses
    // play, so nothing autoplays.
    function videoPlayerHtml(video, title) {
        if (!video || !video.src) {
            return '';
        }
        if (video.type === 'file') {
            return '<video src="' + escUrl(video.src) + '" controls playsinline preload="metadata"></video>';
        }
        return '<iframe src="' + escUrl(video.src) + '" title="' + esc(title ? 'Video: ' + title : 'Case video') + '"' +
            ' loading="lazy" allow="autoplay; fullscreen; picture-in-picture; encrypted-media"' +
            ' allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    }

    function truthy(value) {
        return !(value === 0 || value === '0' || value === false || value === undefined || value === null || value === '');
    }

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
    }

    function px(value) {
        var num = parseFloat(value);
        return isNaN(num) ? 0 : num;
    }

    // Border-box height plus vertical margins; 0 for anything not rendered.
    function outerHeight(el) {
        if (!el) {
            return 0;
        }
        var style = window.getComputedStyle(el);
        if (style.display === 'none') {
            return 0;
        }
        return el.offsetHeight + px(style.marginTop) + px(style.marginBottom);
    }

    var FOCUSABLE = 'button:not([disabled]), [href], input, select, textarea, iframe, video[controls], [tabindex]:not([tabindex="-1"])';

    // Classic popup: how much of the video section shows below the photos
    // when the popup opens, so it is clear there is more to scroll to.
    var VIDEO_PEEK = 32;

    // 1x1 transparent GIF, used as the src while lazysizes swaps in data-src
    // Dialog sizing. MODAL_MAX_W matches max-width on .ekwa-bag-modal-content;
    // MODAL_MIN_W keeps the title, description and thumbnails readable when the
    // dialog shrinks around a narrow image.
    var MODAL_MAX_W = 950;
    var MODAL_MIN_W = 480;
    var MODAL_MIN_IMG_H = 160;

    // Case popup layouts, grouped by how they are built:
    //   panel - image column beside a fixed-width details panel
    //   stage - full screen, details above and below the image
    // Split Panel's dialog hugs the image, so it can grow much wider than
    // Classic; the full-screen layouts always fill the viewport.
    var MODAL_FAMILIES = {
        'classic':   '',
        'split':     'panel',
        'immersive': 'panel',
        'lightbox':  'stage',
        'studio':    'stage',
        'framed':    'stage'
    };
    var MODAL_LAYOUTS = Object.keys(MODAL_FAMILIES);
    var SPLIT_MAX_W = 1320;
    var SPLIT_MIN_W = 680;

    class EKWABagModal {
        constructor(el, options) {
            var opts = options || {};

            this.elModal = el;
            this.modalLayout = MODAL_LAYOUTS.indexOf(opts.layout) !== -1 ? opts.layout : 'classic';
            this.showLabels = opts.showLabels === undefined ? true : truthy(opts.showLabels);
            this.showCaseTitle = opts.showCaseTitle === undefined ? true : truthy(opts.showCaseTitle);
            this.categoryTree = opts.categories || {};

            this.cases = [];
            this.currentCase = null;
            this.currentCaseIdx = 0;
            this.currentViewIdx = 0;
            this.lastFocused = null;
            this.videoKey = null;
            this.stackPair = false;

            if (!el) {
                return;
            }

            this.cacheElements();
            this.portal(opts.source || null);
            this.bindEvents();
        }

        cacheElements() {
            var m = this.elModal;

            this.elModalBackdrop = qs('.ekwa-bag-modal-backdrop', m);
            this.elModalContent = qs('.ekwa-bag-modal-content', m);
            this.elModalHeader = qs('.ekwa-bag-modal-header', m);
            this.elModalBody = qs('.ekwa-bag-modal-body', m);
            this.elModalFooter = qs('.ekwa-bag-modal-footer', m);
            this.elModalClose = qs('.ekwa-bag-modal-close', m);
            this.elModalBreadcrumb = qs('.ekwa-bag-modal-breadcrumb', m);
            this.elModalTitle = qs('.ekwa-bag-modal-title', m);
            this.elModalDesc = qs('.ekwa-bag-modal-desc', m);
            this.elModalImages = qs('.ekwa-bag-modal-images', m);
            this.elModalBefore = qs('.ekwa-bag-modal-before', m);
            this.elModalAfter = qs('.ekwa-bag-modal-after', m);
            this.elModalThumbs = qs('.ekwa-bag-modal-thumbs', m);
            this.elModalThumbsSection = qs('.ekwa-bag-modal-thumbs-section', m);
            this.elModalViewCount = qs('.ekwa-bag-modal-view-count', m);
            this.elModalCurrentNum = qs('.ekwa-bag-modal-current-num', m);
            this.elModalTotalNum = qs('.ekwa-bag-modal-total-num', m);
            this.elModalPrev = qs('.ekwa-bag-modal-prev', m);
            this.elModalNext = qs('.ekwa-bag-modal-next', m);
            this.elModalVideo = qs('.ekwa-bag-modal-video', m);

            // Markup from before 1.6.1 (a page cache can still serve it)
            // has no video section; add one after the thumbnails.
            if (!this.elModalVideo && this.elModalBody) {
                this.elModalVideo = document.createElement('div');
                this.elModalVideo.className = 'ekwa-bag-modal-video';
                this.elModalVideo.style.display = 'none';
                this.elModalVideo.innerHTML = '<div class="ekwa-bag-modal-video-label">Video</div>' +
                    '<div class="ekwa-bag-modal-video-frame"></div>';
                this.elModalBody.appendChild(this.elModalVideo);
            }
            this.elModalVideoFrame = this.elModalVideo ? qs('.ekwa-bag-modal-video-frame', this.elModalVideo) : null;
        }

        /**
         * Move the dialog out to <body>.
         *
         * A sticky header only has to sit in a stacking context above the
         * page section's for the popup to slide underneath it, however large
         * its z-index is. Re-parenting takes the dialog out of the page flow
         * entirely; it then carries the source wrapper's styling hooks itself
         * since it no longer inherits them.
         */
        portal(source) {
            var m = this.elModal;
            var layout = this.modalLayout;

            m.classList.add('ekwa-bag-modal-portal');
            MODAL_LAYOUTS.forEach(function(name) {
                m.classList.toggle('ekwa-bag-modal-layout-' + name, name === layout);
            });
            m.classList.toggle('ekwa-bag-modal-panel', MODAL_FAMILIES[layout] === 'panel');
            m.classList.toggle('ekwa-bag-modal-stage', MODAL_FAMILIES[layout] === 'stage');
            m.setAttribute('data-modal-layout', layout);

            if (source) {
                if (source.classList.contains('ekwa-bag-bg-transparent')) {
                    m.classList.add('ekwa-bag-bg-transparent');
                }

                ['data-show-labels', 'data-label-position', 'data-card-design'].forEach(function(attr) {
                    var value = source.getAttribute(attr);
                    if (value !== null) {
                        m.setAttribute(attr, value);
                    }
                });
            }

            if (m.parentNode !== document.body) {
                document.body.appendChild(m);
            }
        }

        bindEvents() {
            var self = this;

            if (this.elModalClose) {
                this.elModalClose.addEventListener('click', function() {
                    self.close();
                });
            }

            if (this.elModalBackdrop) {
                this.elModalBackdrop.addEventListener('click', function() {
                    self.close();
                });
            }

            if (this.elModalPrev) {
                this.elModalPrev.addEventListener('click', function() {
                    self.navCase(-1);
                });
            }

            if (this.elModalNext) {
                this.elModalNext.addEventListener('click', function() {
                    self.navCase(1);
                });
            }

            var resizeTimer = null;
            window.addEventListener('resize', function() {
                if (!self.isModalOpen()) {
                    return;
                }
                window.clearTimeout(resizeTimer);
                resizeTimer = window.setTimeout(function() {
                    self.fitModalImages();
                }, 150);
            });

            document.addEventListener('keydown', function(e) {
                if (!self.isModalOpen()) {
                    return;
                }

                // The arrow keys seek a focused video player rather than
                // jumping to the next case.
                var inPlayer = !!(e.target && e.target.closest && e.target.closest('.ekwa-bag-modal-video'));

                if (e.key === 'Escape') {
                    self.close();
                } else if (e.key === 'ArrowLeft' && !inPlayer) {
                    self.navCase(-1);
                } else if (e.key === 'ArrowRight' && !inPlayer) {
                    self.navCase(1);
                } else if (e.key === 'Tab') {
                    self.trapFocus(e);
                }
            });
        }

        isModalOpen() {
            return !!this.elModal && this.elModal.classList.contains('active');
        }

        /**
         * Open the popup on cases[index]. Previous / Next step through the
         * same list, so pass the cases as the visitor sees them (after any
         * category filter, in display order).
         */
        open(cases, index) {
            if (!this.elModal || !Array.isArray(cases) || !cases[index]) {
                return;
            }

            this.cases = cases;
            this.currentCaseIdx = index;
            this.currentCase = cases[index];
            this.currentViewIdx = 0;
            this.lastFocused = document.activeElement;

            this.elModal.classList.add('active');
            this.elModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            this.resetModalScroll();
            this.updateModal();

            if (this.elModalClose) {
                this.elModalClose.focus();
            }
        }

        close() {
            if (!this.elModal || !this.isModalOpen()) {
                return;
            }

            this.clearModalVideo();
            this.elModal.classList.remove('active');
            this.elModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';

            if (this.lastFocused && typeof this.lastFocused.focus === 'function') {
                this.lastFocused.focus();
            }
            this.lastFocused = null;
        }

        trapFocus(e, container) {
            container = container || this.elModalContent;
            if (!container) {
                return;
            }

            var focusable = qsa(FOCUSABLE, container).filter(function(el) {
                return el.offsetParent !== null;
            });

            if (focusable.length === 0) {
                return;
            }

            var first = focusable[0];
            var last = focusable[focusable.length - 1];

            if (!container.contains(document.activeElement)) {
                e.preventDefault();
                first.focus();
            } else if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }

        updateModal() {
            var self = this;

            if (!this.currentCase) {
                return;
            }

            var view = this.currentCase.sets[this.currentViewIdx];
            if (!view) {
                return;
            }

            var isCombined = !!view.isCombined;
            var mainCat = this.categoryTree[this.currentCase.mainCat];
            var mainCatLabel = mainCat ? mainCat.label : '';
            var subCatObj = (mainCat && Array.isArray(mainCat.subCats))
                ? mainCat.subCats.find(function(s) { return s.key === self.currentCase.subCat; })
                : null;
            var subCatLabel = subCatObj ? subCatObj.label : '';

            if (this.elModalBreadcrumb) {
                this.elModalBreadcrumb.textContent = [mainCatLabel, subCatLabel]
                    .filter(function(part) { return part; })
                    .join(' › ');
            }

            if (this.elModalTitle) {
                if (this.showCaseTitle) {
                    this.elModalTitle.textContent = this.currentCase.title;
                    this.elModalTitle.style.display = '';
                } else {
                    this.elModalTitle.textContent = '';
                    this.elModalTitle.style.display = 'none';
                }
            }

            if (this.elModalDesc) {
                var hasDesc = this.currentCase.desc && String(this.currentCase.desc).trim() !== '';
                this.elModalDesc.innerHTML = hasDesc ? '<p>' + esc(this.currentCase.desc) + '</p>' : '';
                this.elModalDesc.style.display = hasDesc ? '' : 'none';
            }

            if (this.elModalThumbsSection) {
                this.elModalThumbsSection.style.display = this.currentCase.sets.length > 1 ? '' : 'none';
            }

            if (this.elModalImages) {
                var stacked = isCombined && view.combinedLayout === 'vertical';
                this.elModalImages.classList.toggle('ekwa-bag-combined-modal', isCombined);
                this.elModalImages.classList.toggle('ekwa-bag-combined-v', stacked);
                this.elModalImages.classList.toggle('ekwa-bag-combined-h', isCombined && !stacked);
                this.elModalImages.classList.toggle('ekwa-bag-no-labels', !this.showLabels);
            }

            this.setModalImage(this.elModalBefore, view.before, view.beforeAlt || (isCombined ? 'Before and after' : 'Before'), view.beforeWidth, view.beforeHeight);
            if (!isCombined) {
                this.setModalImage(this.elModalAfter, view.after, view.afterAlt || 'After', view.afterWidth, view.afterHeight);
            }

            if (this.elModalViewCount) {
                this.elModalViewCount.textContent = this.currentCase.sets.length;
            }
            if (this.elModalCurrentNum) {
                this.elModalCurrentNum.textContent = this.currentCaseIdx + 1;
            }
            if (this.elModalTotalNum) {
                this.elModalTotalNum.textContent = this.cases.length;
            }

            this.renderModalThumbs();

            if (this.elModalPrev) {
                this.elModalPrev.disabled = this.currentCaseIdx === 0;
            }
            if (this.elModalNext) {
                this.elModalNext.disabled = this.currentCaseIdx === this.cases.length - 1;
            }

            // Before fitting: the full-screen layouts make room for the player.
            this.renderModalVideo();

            this.fitModalImages();
        }

        /**
         * Size the dialog around the image instead of the other way round.
         *
         * The height is capped to whatever is left after the header, footer,
         * description and thumbnail strip, so a whole image is visible without
         * scrolling the modal body - a combined before/after with the two
         * photos stacked would otherwise run well past the dialog. The dialog
         * is then pulled in to the width that image actually needs, so a
         * portrait shot is not stranded in the middle of a 950px sheet.
         */
        fitModalImages() {
            if (!this.elModal || !this.elModalContent || !this.isModalOpen()) {
                return;
            }

            this.choosePairArrangement();

            // Two passes: narrowing the dialog can re-wrap the description and
            // the title, which changes how much height is left for the image.
            for (var pass = 0; pass < 2; pass++) {
                var layout = this.measureModalLayout();

                this.elModal.style.setProperty('--ekwa-bag-modal-img-max', layout.maxHeight + 'px');

                // Only Classic and Split Panel hug the image; the other
                // layouts always cover the whole screen.
                if (layout.mode === 'classic' || layout.mode === 'split') {
                    this.elModal.style.setProperty('--ekwa-bag-modal-max-w', this.modalContentWidth(layout) + 'px');
                } else {
                    this.elModal.style.removeProperty('--ekwa-bag-modal-max-w');
                }
            }
        }

        /**
         * Every layout except Classic: put a separate before/after pair one
         * above the other when that shows the photos larger than side by
         * side. Two wide landscape shots next to each other end up as thin
         * strips; stacked they get roughly twice the height.
         */
        choosePairArrangement() {
            var images = this.elModalImages;
            var view = this.currentCase && this.currentCase.sets[this.currentViewIdx];

            this.stackPair = false;
            if (images) {
                images.classList.remove('ekwa-bag-pair-stacked');
            }

            if (!images || !view || view.isCombined || this.modalLayout === 'classic') {
                return;
            }

            var layout = this.measureModalLayout();
            if (layout.mode === 'classic') {
                return;
            }

            var w = parseFloat(view.beforeWidth);
            var h = parseFloat(view.beforeHeight);
            if (!w || !h || !isFinite(w) || !isFinite(h)) {
                return;
            }

            var aspect = w / h;
            var style = window.getComputedStyle(images);
            var gap = px(style.columnGap) || px(style.rowGap);
            var mediaW;

            // Width the frame padding of each photo takes (Framed only)
            var boxPad = layout.boxPadX;

            if (layout.mode === 'split') {
                // The dialog grows to fit, so measure against its ceiling.
                var frame = window.getComputedStyle(this.elModal);
                var viewportW = document.documentElement.clientWidth || window.innerWidth;
                mediaW = Math.min(SPLIT_MAX_W, viewportW - px(frame.paddingLeft) - px(frame.paddingRight)) -
                    layout.panelWidth - layout.sidePad;
            } else {
                mediaW = images.clientWidth - px(style.paddingLeft) - px(style.paddingRight);
            }

            var height = layout.maxHeight;
            var sideBySide = Math.min(height, ((mediaW - gap) / 2 - boxPad) / aspect, h);
            var stacked = Math.min((height - gap) / 2, (mediaW - boxPad) / aspect, h);

            this.stackPair = stacked > sideBySide * 1.05;
            images.classList.toggle('ekwa-bag-pair-stacked', this.stackPair);
        }

        /**
         * Height left over for the images, plus what modalContentWidth() needs
         * to turn that into a dialog width.
         */
        measureModalLayout() {
            var viewport = window.innerHeight || document.documentElement.clientHeight;
            var frame = window.getComputedStyle(this.elModal);
            var content = window.getComputedStyle(this.elModalContent);
            var framePad = px(frame.paddingTop) + px(frame.paddingBottom);

            // The dialog's own max-height (90vh Classic, 92vh Split Panel,
            // none for the full-screen layouts), resolved to pixels.
            var available = viewport - framePad;
            var cap = parseFloat(content.maxHeight);
            if (!isNaN(cap)) {
                available = Math.min(available, cap);
            }

            // The panel layouts only switch to their two-column grid once
            // there is room for the side panel; on phones the CSS stacks them
            // the Classic way, so they are measured the Classic way too.
            var mode = this.modalLayout;
            var family = MODAL_FAMILIES[mode];
            if (family === 'panel' && content.display !== 'grid') {
                mode = 'classic';
                family = '';
            }

            // In the panel layouts the header, description, thumbnails, video
            // and footer live in the side column, so the image gets the full
            // height.
            var panelWidth = 0;
            if (family === 'panel') {
                panelWidth = this.elModalHeader ? this.elModalHeader.getBoundingClientRect().width : 0;
            } else {
                available -= outerHeight(this.elModalHeader);
                available -= outerHeight(this.elModalFooter);
                available -= outerHeight(this.elModalDesc);
                available -= outerHeight(this.elModalThumbsSection);

                var videoH = outerHeight(this.elModalVideo);
                if (family === 'stage') {
                    // Full screen: the player has its own row under the
                    // photo, so the photo shrinks to make room for it.
                    available -= videoH;
                } else if (videoH) {
                    // Classic scrolls down to the player. The photos keep
                    // their size, less a strip that lets the top of the video
                    // section show, so visitors can tell it is there.
                    available -= Math.min(VIDEO_PEEK, videoH);
                }
            }

            var sidePad = 0;
            if (this.elModalBody) {
                var body = window.getComputedStyle(this.elModalBody);
                available -= px(body.paddingTop) + px(body.paddingBottom);
                sidePad = px(body.paddingLeft) + px(body.paddingRight);
            }

            var boxes = 1;
            var columnGap = 0;
            var boxPadX = 0;

            if (this.elModalImages) {
                var images = window.getComputedStyle(this.elModalImages);
                available -= px(images.marginTop) + px(images.marginBottom);
                available -= px(images.paddingTop) + px(images.paddingBottom);
                sidePad += px(images.paddingLeft) + px(images.paddingRight);
                columnGap = px(images.columnGap);

                var visible = qsa('.ekwa-bag-modal-img-box', this.elModalImages).filter(function(box) {
                    return window.getComputedStyle(box).display !== 'none';
                });
                boxes = visible.length || 1;

                // Framed puts a white border round each photo
                if (visible.length) {
                    var box = window.getComputedStyle(visible[0]);
                    available -= px(box.paddingTop) + px(box.paddingBottom) +
                        px(box.borderTopWidth) + px(box.borderBottomWidth);
                    boxPadX = px(box.paddingLeft) + px(box.paddingRight) +
                        px(box.borderLeftWidth) + px(box.borderRightWidth);
                }

                if (this.stackPair) {
                    // Both photos share the height, one above the other.
                    available = (available - px(images.rowGap)) / 2;
                    boxes = 1;
                } else if (images.display === 'flex') {
                    // The non-Classic layouts lay the pair out in a flex row
                    // (a stacked pair is handled above).
                } else {
                    // Below 900px separate before/after images stack into one
                    // column. Each still gets the full height - splitting it
                    // between them leaves both too small to read, and scrolling
                    // from one to the next is the expected move on a phone.
                    var columns = String(images.gridTemplateColumns).split(/\s+/).filter(Boolean).length;
                    if (columns <= 1) {
                        boxes = 1;
                    }
                }
            }

            return {
                mode: mode,
                maxHeight: Math.max(MODAL_MIN_IMG_H, Math.floor(available)),
                boxes: boxes,
                columnGap: columnGap,
                sidePad: sidePad,
                boxPadX: boxPadX,
                panelWidth: panelWidth
            };
        }

        /**
         * How wide the dialog has to be for the images at their capped height.
         * Falls back to the full width whenever the aspect ratio is unknown.
         */
        modalContentWidth(layout) {
            var split = layout.mode === 'split';
            var minW = split ? SPLIT_MIN_W : MODAL_MIN_W;
            var maxW = split ? SPLIT_MAX_W : MODAL_MAX_W;

            var view = this.currentCase && this.currentCase.sets[this.currentViewIdx];
            if (!view) {
                return maxW;
            }

            var w = parseFloat(view.beforeWidth);
            var h = parseFloat(view.beforeHeight);

            if (!w || !h || !isFinite(w) || !isFinite(h)) {
                return maxW;
            }

            // Images are never scaled up past their own size, so a small
            // photo should not leave the dialog stretched around it.
            var imgHeight = Math.min(layout.maxHeight, h);

            var width = (imgHeight * (w / h) + layout.boxPadX) * layout.boxes +
                layout.columnGap * (layout.boxes - 1) +
                layout.sidePad +
                layout.panelWidth;

            return clamp(Math.round(width), minW, maxW);
        }

        setModalImage(el, src, alt, width, height) {
            if (!el) {
                return;
            }
            el.setAttribute('src', String(src || ''));
            el.setAttribute('alt', String(alt || ''));
            if (width) {
                el.setAttribute('width', width);
            }
            if (height) {
                el.setAttribute('height', height);
            }
        }

        renderModalThumbs() {
            var self = this;

            if (!this.elModalThumbs) {
                return;
            }

            this.elModalThumbs.innerHTML = this.currentCase.sets.map(function(s, i) {
                // Not lazy: the strip is on screen the moment the modal opens
                var active = i === self.currentViewIdx ? ' active' : '';
                var images = '<img src="' + escUrl(s.before) + '" alt="' + esc(s.beforeAlt || 'Before') + '">';

                if (!s.isCombined) {
                    images += '<img src="' + escUrl(s.after) + '" alt="' + esc(s.afterAlt || 'After') + '">';
                }

                return '<button type="button" class="ekwa-bag-modal-thumb' + (s.isCombined ? ' ekwa-bag-combined-thumb' : '') + active + '"' +
                    ' data-idx="' + i + '" aria-label="View ' + (i + 1) + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
                    images + '</button>';
            }).join('');

            qsa('.ekwa-bag-modal-thumb', this.elModalThumbs).forEach(function(thumb) {
                thumb.addEventListener('click', function() {
                    var idx = parseInt(this.dataset.idx, 10) || 0;
                    self.currentViewIdx = idx;
                    self.updateModal();

                    // The strip was rebuilt; keep focus on the picked view
                    var picked = qs('.ekwa-bag-modal-thumb[data-idx="' + idx + '"]', self.elModalThumbs);
                    if (picked) {
                        picked.focus();
                    }
                });
            });
        }

        /* ----------------------------------------------------------
         * Case video - shown in the popup itself, under the photos.
         * -------------------------------------------------------- */

        // Builds the player for the current case, or hides the section when
        // the case has none. Switching between a case's photo sets keeps the
        // same player, so a video that is playing carries on.
        renderModalVideo() {
            if (!this.elModalVideo || !this.elModalVideoFrame) {
                return;
            }

            var video = this.currentCase && this.currentCase.video;
            if (!video || !video.src) {
                this.clearModalVideo();
                return;
            }

            var key = this.currentCase.id + '|' + video.src;
            if (this.videoKey !== key) {
                this.elModalVideoFrame.innerHTML = videoPlayerHtml(video, this.currentCase.title);
                this.elModalVideoFrame.setAttribute('data-video-type', video.type === 'file' ? 'file' : 'embed');
                this.videoKey = key;
            }

            this.elModalVideo.style.display = '';
        }

        // Emptying the frame is what stops the playback.
        clearModalVideo() {
            if (this.elModalVideoFrame) {
                this.elModalVideoFrame.innerHTML = '';
                this.elModalVideoFrame.removeAttribute('data-video-type');
            }
            if (this.elModalVideo) {
                this.elModalVideo.style.display = 'none';
            }
            this.videoKey = null;
        }

        navCase(dir) {
            var next = this.currentCaseIdx + dir;

            if (next < 0 || next >= this.cases.length) {
                return;
            }

            this.currentCaseIdx = next;
            this.currentCase = this.cases[next];
            this.currentViewIdx = 0;
            this.resetModalScroll();
            this.updateModal();
        }

        // Back to the photos - Classic may have been scrolled down to the video.
        resetModalScroll() {
            if (this.elModalBody) {
                this.elModalBody.scrollTop = 0;
            }
        }

    }

    window.EKWABagModal = EKWABagModal;

})();
