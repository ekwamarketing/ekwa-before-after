/**
 * EKWA Before After Gallery - Frontend JavaScript (Vanilla JS)
 */

(function() {
    'use strict';

    /* ---------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------- */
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

    // Design key -> card class name
    var CARD_CLASSES = {
        'stacked':      'ekwa-bag-stacked-card',
        'side-by-side': 'ekwa-bag-sidebyside-card',
        'overlay':      'ekwa-bag-overlay-card',
        'minimal':      'ekwa-bag-minimal-card',
        'masonry':      'ekwa-bag-stacked-card',
        'slider':       'ekwa-bag-slider-card',
        'diagonal':     'ekwa-bag-diagonal-card',
        'polaroid':     'ekwa-bag-polaroid-card',
        'spotlight':    'ekwa-bag-spotlight-card'
    };

    var FILTER_STYLES = ['tags', 'dropdown', 'tabs', 'sidebar'];
    var MOBILE_FILTER_STYLES = ['dropdown', 'scroll', 'compact', 'wrap'];

    var FOCUSABLE = 'button:not([disabled]), [href], input, select, textarea, iframe, video[controls], [tabindex]:not([tabindex="-1"])';

    // Classic popup: how much of the video section shows below the photos
    // when the popup opens, so it is clear there is more to scroll to.
    var VIDEO_PEEK = 32;

    // 1x1 transparent GIF, used as the src while lazysizes swaps in data-src
    var BLANK_PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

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

    /* ---------------------------------------------------------------
     * Gallery
     * ------------------------------------------------------------- */
    class EKWABeforeAfterGallery {
        constructor(wrapper, data) {
            this.wrapper = wrapper;
            this.data = data || {};

            this.cases = Array.isArray(this.data.cases) ? this.data.cases : [];
            this.categoryTree = this.data.categories || {};
            this.filtered = this.cases.slice();

            this.activeMainCat = 'all';
            this.activeSubCat = null;
            this.currentCase = null;
            this.currentCaseIdx = 0;
            this.currentViewIdx = 0;
            this.lastFocused = null;
            this.videoKey = null;

            this.cardDesign = CARD_CLASSES[this.data.cardDesign] ? this.data.cardDesign : 'stacked';
            this.filterStyle = FILTER_STYLES.indexOf(this.data.filterStyle) !== -1 ? this.data.filterStyle : 'tags';
            this.mobileFilterStyle = MOBILE_FILTER_STYLES.indexOf(this.data.mobileFilterStyle) !== -1
                ? this.data.mobileFilterStyle
                : 'dropdown';
            this.showLabels = this.data.showLabels === undefined ? true : truthy(this.data.showLabels);
            this.showCaseTitle = this.data.showCaseTitle === undefined ? true : truthy(this.data.showCaseTitle);
            this.showCardDescription = this.data.showCardDescription === undefined ? true : truthy(this.data.showCardDescription);
            this.lazyLoad = ['none', 'native', 'lazysizes'].indexOf(this.data.lazyLoad) !== -1 ? this.data.lazyLoad : 'native';
            this.modalLayout = MODAL_LAYOUTS.indexOf(this.data.modalLayout) !== -1 ? this.data.modalLayout : 'classic';
            this.stackPair = false;

            this.init();
        }

        init() {
            if (!this.categoryTree.all) {
                this.categoryTree.all = { label: 'All', subCats: [] };
            }

            this.cacheElements();
            this.applyStyleClasses();
            this.portalModal();
            this.bindEvents();

            this.renderMainTags();
            this.renderSubTags();
            this.filterCases();
        }

        cacheElements() {
            var w = this.wrapper;

            this.elMainTags = qs('.ekwa-bag-main-tags', w);
            this.elSubTags = qs('.ekwa-bag-sub-tags', w);
            this.elCardGrid = qs('.ekwa-bag-card-grid', w);
            this.elResultsCount = qs('.ekwa-bag-results-count', w);
            this.elClearBtn = qs('.ekwa-bag-clear-btn', w);

            this.elModal = qs('.ekwa-bag-modal', w);
            this.elModalBackdrop = qs('.ekwa-bag-modal-backdrop', w);
            this.elModalContent = qs('.ekwa-bag-modal-content', w);
            this.elModalHeader = qs('.ekwa-bag-modal-header', w);
            this.elModalBody = qs('.ekwa-bag-modal-body', w);
            this.elModalFooter = qs('.ekwa-bag-modal-footer', w);
            this.elModalClose = qs('.ekwa-bag-modal-close', w);
            this.elModalBreadcrumb = qs('.ekwa-bag-modal-breadcrumb', w);
            this.elModalTitle = qs('.ekwa-bag-modal-title', w);
            this.elModalDesc = qs('.ekwa-bag-modal-desc', w);
            this.elModalImages = qs('.ekwa-bag-modal-images', w);
            this.elModalBefore = qs('.ekwa-bag-modal-before', w);
            this.elModalAfter = qs('.ekwa-bag-modal-after', w);
            this.elModalThumbs = qs('.ekwa-bag-modal-thumbs', w);
            this.elModalThumbsSection = qs('.ekwa-bag-modal-thumbs-section', w);
            this.elModalViewCount = qs('.ekwa-bag-modal-view-count', w);
            this.elModalCurrentNum = qs('.ekwa-bag-modal-current-num', w);
            this.elModalTotalNum = qs('.ekwa-bag-modal-total-num', w);
            this.elModalPrev = qs('.ekwa-bag-modal-prev', w);
            this.elModalNext = qs('.ekwa-bag-modal-next', w);
            this.elModalVideo = qs('.ekwa-bag-modal-video', w);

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

        applyStyleClasses() {
            var w = this.wrapper;

            MOBILE_FILTER_STYLES.forEach(function(style) {
                w.classList.remove('ekwa-bag-mfilter-' + style);
            });
            w.classList.add('ekwa-bag-mfilter-' + this.mobileFilterStyle);

            FILTER_STYLES.forEach(function(style) {
                w.classList.remove('ekwa-bag-filter-style-' + style);
            });
            w.classList.add('ekwa-bag-filter-style-' + this.filterStyle);
            w.setAttribute('data-filter-style', this.filterStyle);
            w.setAttribute('data-card-design', this.cardDesign);
        }

        /**
         * Move the dialog out to <body>.
         *
         * A sticky header only has to sit in a stacking context above the
         * gallery's for the modal to slide underneath it, however large its
         * z-index is. Re-parenting takes the dialog out of the page flow
         * entirely; it then carries the wrapper's styling hooks itself since
         * it no longer inherits them.
         */
        portalModal() {
            if (!this.elModal || this.elModal.parentNode === document.body) {
                return;
            }

            var w = this.wrapper;

            this.elModal.classList.add('ekwa-bag-modal-portal');
            MODAL_LAYOUTS.forEach(function(layout) {
                this.elModal.classList.toggle('ekwa-bag-modal-layout-' + layout, layout === this.modalLayout);
            }, this);
            this.elModal.classList.toggle('ekwa-bag-modal-panel', MODAL_FAMILIES[this.modalLayout] === 'panel');
            this.elModal.classList.toggle('ekwa-bag-modal-stage', MODAL_FAMILIES[this.modalLayout] === 'stage');
            this.elModal.setAttribute('data-modal-layout', this.modalLayout);
            if (w.classList.contains('ekwa-bag-bg-transparent')) {
                this.elModal.classList.add('ekwa-bag-bg-transparent');
            }

            ['data-show-labels', 'data-label-position', 'data-card-design'].forEach(function(attr) {
                var value = w.getAttribute(attr);
                if (value !== null) {
                    this.elModal.setAttribute(attr, value);
                }
            }, this);

            document.body.appendChild(this.elModal);
        }

        bindEvents() {
            var self = this;

            if (this.elClearBtn) {
                this.elClearBtn.addEventListener('click', function() {
                    self.activeMainCat = 'all';
                    self.activeSubCat = null;
                    self.renderMainTags();
                    self.renderSubTags();
                    self.filterCases();
                });
            }

            if (this.elModalClose) {
                this.elModalClose.addEventListener('click', function() {
                    self.closeModal();
                });
            }

            if (this.elModalBackdrop) {
                this.elModalBackdrop.addEventListener('click', function() {
                    self.closeModal();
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
                    self.closeModal();
                } else if (e.key === 'ArrowLeft' && !inPlayer) {
                    self.navCase(-1);
                } else if (e.key === 'ArrowRight' && !inPlayer) {
                    self.navCase(1);
                } else if (e.key === 'Tab') {
                    self.trapFocus(e);
                }
            });
        }

        /* ----------------------------------------------------------
         * Filters
         * -------------------------------------------------------- */
        countCases(mainCat, subCat) {
            if (mainCat === 'all') {
                return this.cases.length;
            }
            return this.cases.filter(function(c) {
                return c.mainCat === mainCat && (!subCat || c.subCat === subCat);
            }).length;
        }

        renderMainTags() {
            var self = this;

            if (!this.elMainTags) {
                return;
            }

            var buttons = '';
            var options = '';

            Object.keys(this.categoryTree).forEach(function(key) {
                var cat = self.categoryTree[key];
                var count = self.countCases(key);

                // Skip categories with no cases (except "All")
                if (count === 0 && key !== 'all') {
                    return;
                }

                var isActive = self.activeMainCat === key;

                buttons += '<button type="button" class="ekwa-bag-tag-btn' + (isActive ? ' active' : '') + '"' +
                    ' data-cat="' + esc(key) + '" aria-pressed="' + (isActive ? 'true' : 'false') + '">' +
                    '<span class="ekwa-bag-tag-text">' + esc(cat.label) + '</span>' +
                    '<span class="ekwa-bag-tag-count">' + count + '</span>' +
                    '</button>';

                options += '<option value="' + esc(key) + '"' + (isActive ? ' selected' : '') + '>' +
                    esc(cat.label) + ' (' + count + ')</option>';
            });

            this.elMainTags.innerHTML = buttons +
                '<div class="ekwa-bag-select-wrap">' +
                '<select class="ekwa-bag-tag-select" aria-label="Category">' + options + '</select>' +
                '</div>';

            qsa('.ekwa-bag-tag-btn', this.elMainTags).forEach(function(btn) {
                btn.addEventListener('click', function() {
                    self.setMainCat(this.dataset.cat);
                });
            });

            var select = qs('.ekwa-bag-tag-select', this.elMainTags);
            if (select) {
                select.addEventListener('change', function() {
                    self.setMainCat(this.value);
                });
            }
        }

        setMainCat(key) {
            this.activeMainCat = key;
            this.activeSubCat = null;
            this.renderMainTags();
            this.renderSubTags();
            this.filterCases();
        }

        renderSubTags() {
            var self = this;

            if (!this.elSubTags) {
                return;
            }

            var cat = this.categoryTree[this.activeMainCat];
            var subCats = (cat && Array.isArray(cat.subCats)) ? cat.subCats.filter(function(sub) {
                return self.countCases(self.activeMainCat, sub.key) > 0;
            }) : [];

            if (subCats.length === 0) {
                this.elSubTags.classList.remove('visible');
                this.elSubTags.innerHTML = '';
                return;
            }

            var buttons = '<button type="button" class="ekwa-bag-sub-tag-btn' + (!this.activeSubCat ? ' active' : '') +
                '" data-sub="all" aria-pressed="' + (!this.activeSubCat ? 'true' : 'false') + '">All</button>';
            var options = '<option value="all"' + (!this.activeSubCat ? ' selected' : '') + '>All</option>';

            subCats.forEach(function(sub) {
                var isActive = self.activeSubCat === sub.key;
                var count = self.countCases(self.activeMainCat, sub.key);

                buttons += '<button type="button" class="ekwa-bag-sub-tag-btn' + (isActive ? ' active' : '') + '"' +
                    ' data-sub="' + esc(sub.key) + '" aria-pressed="' + (isActive ? 'true' : 'false') + '">' +
                    '<span class="ekwa-bag-tag-text">' + esc(sub.label) + '</span>' +
                    '<span class="ekwa-bag-tag-count">' + count + '</span>' +
                    '</button>';

                options += '<option value="' + esc(sub.key) + '"' + (isActive ? ' selected' : '') + '>' +
                    esc(sub.label) + ' (' + count + ')</option>';
            });

            this.elSubTags.innerHTML =
                '<span class="ekwa-bag-filter-label">Refine</span>' +
                '<div class="ekwa-bag-tag-group">' + buttons +
                '<div class="ekwa-bag-select-wrap">' +
                '<select class="ekwa-bag-tag-select ekwa-bag-sub-select" aria-label="Refine">' + options + '</select>' +
                '</div></div>';

            this.elSubTags.classList.add('visible');

            qsa('.ekwa-bag-sub-tag-btn', this.elSubTags).forEach(function(btn) {
                btn.addEventListener('click', function() {
                    self.setSubCat(this.dataset.sub);
                });
            });

            var select = qs('.ekwa-bag-sub-select', this.elSubTags);
            if (select) {
                select.addEventListener('change', function() {
                    self.setSubCat(this.value);
                });
            }
        }

        setSubCat(key) {
            this.activeSubCat = (key === 'all') ? null : key;
            this.renderSubTags();
            this.filterCases();
        }

        filterCases() {
            var self = this;

            if (this.activeMainCat === 'all') {
                this.filtered = this.cases.slice();
            } else {
                this.filtered = this.cases.filter(function(c) {
                    if (c.mainCat !== self.activeMainCat) {
                        return false;
                    }
                    return !self.activeSubCat || c.subCat === self.activeSubCat;
                });
            }

            if (this.elResultsCount) {
                this.elResultsCount.textContent = this.filtered.length;
            }
            if (this.elClearBtn) {
                this.elClearBtn.classList.toggle('visible', this.activeMainCat !== 'all');
            }

            this.renderGrid();
        }

        /* ----------------------------------------------------------
         * Grid rendering
         * -------------------------------------------------------- */
        emptyState(icon, title, text) {
            return '<div class="ekwa-bag-empty-state">' +
                '<i class="fas ' + icon + '" aria-hidden="true"></i>' +
                '<h3>' + esc(title) + '</h3>' +
                '<p>' + esc(text) + '</p>' +
                '</div>';
        }

        imgTag(set, which, extraClass) {
            var url = which === 'after' ? set.after : set.before;
            var alt = which === 'after' ? set.afterAlt : set.beforeAlt;
            var width = which === 'after' ? set.afterWidth : set.beforeWidth;
            var height = which === 'after' ? set.afterHeight : set.beforeHeight;

            var classes = extraClass ? [extraClass] : [];
            var src = ' src="' + escUrl(url) + '"';
            var loading = ' decoding="async"';

            if (this.lazyLoad === 'lazysizes') {
                // lazysizes markup: real URL in data-src, placeholder in src
                classes.push('lazyload');
                src = ' src="' + BLANK_PIXEL + '" data-src="' + escUrl(url) + '"';
            } else if (this.lazyLoad === 'native') {
                loading = ' loading="lazy" decoding="async"';
            }

            return '<img' + (classes.length ? ' class="' + esc(classes.join(' ')) + '"' : '') +
                src +
                ' alt="' + esc(alt || (which === 'after' ? 'After' : 'Before')) + '"' +
                (width ? ' width="' + esc(width) + '"' : '') +
                (height ? ' height="' + esc(height) + '"' : '') +
                loading + '>';
        }

        label(text, extraClass) {
            if (!this.showLabels) {
                return '';
            }
            return '<span class="ekwa-bag-card-img-label' + (extraClass ? ' ' + extraClass : '') + '">' + esc(text) + '</span>';
        }

        // "vertical" when the two photos are stacked inside the combined
        // image, "horizontal" when they sit side by side. The label classes
        // stay left/right either way - CSS moves them for the stacked case.
        combinedLayoutClass(set) {
            return set.combinedLayout === 'vertical' ? 'ekwa-bag-combined-v' : 'ekwa-bag-combined-h';
        }

        cardImagesHtml(set) {
            // A single combined image always renders the same way, whatever the design.
            if (set.isCombined) {
                return '<div class="ekwa-bag-card-images ekwa-bag-combined-image ' + this.combinedLayoutClass(set) + '">' +
                    '<div class="ekwa-bag-card-img-wrapper combined">' +
                    this.imgTag(set, 'before') +
                    this.label('Before', 'left') +
                    this.label('After', 'right') +
                    '</div></div>';
            }

            if (this.cardDesign === 'slider') {
                return '<div class="ekwa-bag-card-images ekwa-bag-compare-images">' +
                    '<div class="ekwa-bag-compare" style="--ekwa-compare-pos: 50%;">' +
                    this.imgTag(set, 'after', 'ekwa-bag-compare-base') +
                    '<div class="ekwa-bag-compare-clip">' + this.imgTag(set, 'before', 'ekwa-bag-compare-overlay-img') + '</div>' +
                    this.label('Before', 'left') +
                    this.label('After', 'right') +
                    '<span class="ekwa-bag-compare-divider" aria-hidden="true"></span>' +
                    '<button type="button" class="ekwa-bag-compare-handle" role="slider" tabindex="0"' +
                    ' aria-label="Drag to compare before and after" aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">' +
                    '<i class="fas fa-arrows-h" aria-hidden="true"></i>' +
                    '</button>' +
                    '</div></div>';
            }

            if (this.cardDesign === 'diagonal') {
                return '<div class="ekwa-bag-card-images ekwa-bag-diagonal-images">' +
                    '<div class="ekwa-bag-diagonal-frame">' +
                    this.imgTag(set, 'before', 'ekwa-bag-diagonal-base') +
                    '<div class="ekwa-bag-diagonal-clip">' + this.imgTag(set, 'after', 'ekwa-bag-diagonal-overlay-img') + '</div>' +
                    this.label('Before', 'left') +
                    this.label('After', 'right') +
                    '</div></div>';
            }

            if (this.cardDesign === 'spotlight') {
                return '<div class="ekwa-bag-card-images ekwa-bag-spotlight-images">' +
                    '<div class="ekwa-bag-spotlight-frame">' +
                    this.imgTag(set, 'after', 'ekwa-bag-spotlight-hero') +
                    '<div class="ekwa-bag-spotlight-inset">' +
                    this.imgTag(set, 'before', 'ekwa-bag-spotlight-thumb') +
                    this.label('Before', 'inset') +
                    '</div>' +
                    this.label('After', 'right') +
                    '</div></div>';
            }

            // Default: separate before / after images
            return '<div class="ekwa-bag-card-images">' +
                '<div class="ekwa-bag-card-img-wrapper">' + this.imgTag(set, 'before') + this.label('Before') + '</div>' +
                '<div class="ekwa-bag-card-separator"></div>' +
                '<div class="ekwa-bag-card-img-wrapper after">' + this.imgTag(set, 'after') + this.label('After') + '</div>' +
                '</div>';
        }

        cardHtml(c, idx) {
            var set = c.sets && c.sets[0];
            if (!set) {
                return '';
            }

            var cardClass = CARD_CLASSES[this.cardDesign] || CARD_CLASSES.stacked;
            var hasDesc = this.showCardDescription && c.desc && String(c.desc).trim() !== '';
            var hasMultipleViews = c.sets.length > 1;

            var titleHtml = this.showCaseTitle ? '<h3 class="ekwa-bag-card-title">' + esc(c.title) + '</h3>' : '';
            var descHtml = hasDesc ? '<p class="ekwa-bag-card-desc">' + esc(c.desc) + '</p>' : '';
            var footerHtml = hasMultipleViews
                ? '<div class="ekwa-bag-card-footer">' +
                  '<div class="ekwa-bag-card-views"><i class="fas fa-layer-group" aria-hidden="true"></i> ' + c.sets.length + ' views</div>' +
                  '<span class="ekwa-bag-card-action">View All <i class="fas fa-arrow-right" aria-hidden="true"></i></span>' +
                  '</div>'
                : '';

            var hasContent = this.showCaseTitle || hasDesc || hasMultipleViews;
            var contentHtml = hasContent
                ? '<div class="ekwa-bag-card-content">' + titleHtml + descHtml + footerHtml + '</div>'
                : '';

            var label = this.showCaseTitle && c.title
                ? 'View case: ' + c.title
                : 'View before and after case';

            return '<article class="ekwa-bag-case-card ' + cardClass + (set.isCombined ? ' ekwa-bag-combined-card' : '') + '"' +
                ' data-id="' + esc(c.id) + '" role="button" tabindex="0"' +
                ' aria-label="' + esc(label) + '"' +
                ' style="animation-delay: ' + (Math.min(idx, 12) * 0.08) + 's">' +
                this.cardImagesHtml(set) +
                contentHtml +
                '</article>';
        }

        renderGrid() {
            var self = this;

            if (!this.elCardGrid) {
                return;
            }

            this.elCardGrid.classList.toggle('ekwa-bag-masonry-grid', this.cardDesign === 'masonry');

            if (this.cases.length === 0) {
                this.elCardGrid.innerHTML = this.emptyState(
                    'fa-images',
                    'No Cases Found',
                    'Add your first before/after case from the admin panel.'
                );
                return;
            }

            if (this.filtered.length === 0) {
                this.elCardGrid.innerHTML = this.emptyState(
                    'fa-search',
                    'No Results Found',
                    'Try selecting a different category'
                );
                return;
            }

            this.elCardGrid.innerHTML = this.filtered.map(function(c, idx) {
                return self.cardHtml(c, idx);
            }).join('');

            qsa('.ekwa-bag-case-card', this.elCardGrid).forEach(function(card) {
                card.addEventListener('click', function(e) {
                    // Ignore clicks that were part of a comparison-slider drag
                    if (card.dataset.dragging === '1' || (e.target.closest && e.target.closest('.ekwa-bag-compare-handle'))) {
                        return;
                    }
                    self.openModal(parseInt(card.dataset.id, 10));
                });

                card.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                        if (e.target !== card) {
                            return; // Let inner controls (compare handle) keep their own keys
                        }
                        e.preventDefault();
                        self.openModal(parseInt(card.dataset.id, 10));
                    }
                });
            });

            this.initCompareSliders();
        }

        /* ----------------------------------------------------------
         * Before/after comparison slider
         * -------------------------------------------------------- */
        initCompareSliders() {
            qsa('.ekwa-bag-compare', this.elCardGrid).forEach(function(frame) {
                var card = frame.closest('.ekwa-bag-case-card');
                var handle = qs('.ekwa-bag-compare-handle', frame);
                var dragging = false;
                var startX = 0;

                function setPos(pct) {
                    pct = clamp(pct, 0, 100);
                    frame.style.setProperty('--ekwa-compare-pos', pct + '%');
                    if (handle) {
                        handle.setAttribute('aria-valuenow', Math.round(pct));
                    }
                }

                function pctFromClientX(clientX) {
                    var rect = frame.getBoundingClientRect();
                    if (!rect.width) {
                        return 50;
                    }
                    return ((clientX - rect.left) / rect.width) * 100;
                }

                function onMove(e) {
                    if (!dragging) {
                        return;
                    }
                    // Only treat it as a drag past a small threshold, so a plain
                    // click with a shaky hand still opens the case modal.
                    if (card && Math.abs(e.clientX - startX) > 4) {
                        card.dataset.dragging = '1';
                    }
                    e.preventDefault();
                    setPos(pctFromClientX(e.clientX));
                }

                function onUp() {
                    if (!dragging) {
                        return;
                    }
                    dragging = false;
                    frame.classList.remove('is-dragging');
                    document.removeEventListener('pointermove', onMove);
                    document.removeEventListener('pointerup', onUp);
                    document.removeEventListener('pointercancel', onUp);
                    // Release the click suppression after the click event has fired
                    window.setTimeout(function() {
                        if (card) {
                            delete card.dataset.dragging;
                        }
                    }, 0);
                }

                frame.addEventListener('pointerdown', function(e) {
                    dragging = true;
                    startX = e.clientX;
                    frame.classList.add('is-dragging');
                    setPos(pctFromClientX(e.clientX));
                    document.addEventListener('pointermove', onMove);
                    document.addEventListener('pointerup', onUp);
                    document.addEventListener('pointercancel', onUp);
                });

                // Follow the pointer on hover for a "no-click-needed" feel
                frame.addEventListener('pointermove', function(e) {
                    if (dragging || e.pointerType !== 'mouse') {
                        return;
                    }
                    if (frame.dataset.hoverTrack === '1') {
                        setPos(pctFromClientX(e.clientX));
                    }
                });

                frame.addEventListener('pointerenter', function(e) {
                    if (e.pointerType === 'mouse') {
                        frame.dataset.hoverTrack = '1';
                    }
                });

                frame.addEventListener('pointerleave', function() {
                    delete frame.dataset.hoverTrack;
                    if (!dragging) {
                        setPos(50);
                    }
                });

                if (handle) {
                    handle.addEventListener('click', function(e) {
                        e.stopPropagation();
                    });

                    handle.addEventListener('keydown', function(e) {
                        var current = parseFloat(handle.getAttribute('aria-valuenow')) || 50;
                        var step = e.shiftKey ? 10 : 5;

                        if (e.key === 'ArrowLeft') {
                            e.preventDefault();
                            e.stopPropagation();
                            setPos(current - step);
                        } else if (e.key === 'ArrowRight') {
                            e.preventDefault();
                            e.stopPropagation();
                            setPos(current + step);
                        } else if (e.key === 'Home') {
                            e.preventDefault();
                            setPos(0);
                        } else if (e.key === 'End') {
                            e.preventDefault();
                            setPos(100);
                        }
                    });
                }
            });
        }

        /* ----------------------------------------------------------
         * Modal
         * -------------------------------------------------------- */
        isModalOpen() {
            return !!this.elModal && this.elModal.classList.contains('active');
        }

        openModal(id) {
            if (!this.elModal || isNaN(id)) {
                return;
            }

            var found = this.filtered.findIndex(function(c) {
                return c.id === id;
            });

            if (found === -1) {
                return;
            }

            this.currentCaseIdx = found;
            this.currentCase = this.filtered[found];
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

        closeModal() {
            if (!this.elModal) {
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

            if (e.shiftKey && document.activeElement === first) {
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
                this.elModalTotalNum.textContent = this.filtered.length;
            }

            this.renderModalThumbs();

            if (this.elModalPrev) {
                this.elModalPrev.disabled = this.currentCaseIdx === 0;
            }
            if (this.elModalNext) {
                this.elModalNext.disabled = this.currentCaseIdx === this.filtered.length - 1;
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
                    ' data-idx="' + i + '" aria-label="View ' + (i + 1) + '">' + images + '</button>';
            }).join('');

            qsa('.ekwa-bag-modal-thumb', this.elModalThumbs).forEach(function(thumb) {
                thumb.addEventListener('click', function() {
                    self.currentViewIdx = parseInt(this.dataset.idx, 10) || 0;
                    self.updateModal();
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

            if (next < 0 || next >= this.filtered.length) {
                return;
            }

            this.currentCaseIdx = next;
            this.currentCase = this.filtered[next];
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

    /* ---------------------------------------------------------------
     * Boot
     * ------------------------------------------------------------- */
    function initGallery() {
        qsa('.ekwa-bag-wrapper').forEach(function(wrapper) {
            if (wrapper.dataset.ekwaInit === '1') {
                return;
            }
            wrapper.dataset.ekwaInit = '1';

            var instance = wrapper.getAttribute('data-instance');
            var data = null;

            if (window.ekwaBagData && instance && window.ekwaBagData[instance]) {
                data = window.ekwaBagData[instance];
            } else if (typeof ekwaBagFrontend !== 'undefined') {
                data = ekwaBagFrontend;
            }

            if (!data) {
                return;
            }

            new EKWABeforeAfterGallery(wrapper, data);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGallery);
    } else {
        initGallery();
    }

    // Expose for galleries injected after page load (AJAX / page builders)
    window.ekwaBagInitGalleries = initGallery;

})();
