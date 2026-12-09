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

    function truthy(value) {
        return !(value === 0 || value === '0' || value === false || value === undefined || value === null || value === '');
    }

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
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

    // 1x1 transparent GIF, used as the src while lazysizes swaps in data-src
    var BLANK_PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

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

            this.cardDesign = CARD_CLASSES[this.data.cardDesign] ? this.data.cardDesign : 'stacked';
            this.filterStyle = FILTER_STYLES.indexOf(this.data.filterStyle) !== -1 ? this.data.filterStyle : 'tags';
            this.mobileFilterStyle = MOBILE_FILTER_STYLES.indexOf(this.data.mobileFilterStyle) !== -1
                ? this.data.mobileFilterStyle
                : 'dropdown';
            this.showLabels = this.data.showLabels === undefined ? true : truthy(this.data.showLabels);
            this.showCaseTitle = this.data.showCaseTitle === undefined ? true : truthy(this.data.showCaseTitle);
            this.showCardDescription = this.data.showCardDescription === undefined ? true : truthy(this.data.showCardDescription);
            this.lazyLoad = ['none', 'native', 'lazysizes'].indexOf(this.data.lazyLoad) !== -1 ? this.data.lazyLoad : 'native';
            this.modal = null;

            this.init();
        }

        init() {
            if (!this.categoryTree.all) {
                this.categoryTree.all = { label: 'All', subCats: [] };
            }

            this.cacheElements();
            this.applyStyleClasses();
            this.initModal();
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

        // The case popup is shared with the carousel (assets/js/modal.js)
        initModal() {
            if (!this.elModal || typeof window.EKWABagModal !== 'function') {
                return;
            }

            this.modal = new window.EKWABagModal(this.elModal, {
                layout: this.data.modalLayout,
                showLabels: this.showLabels,
                showCaseTitle: this.showCaseTitle,
                categories: this.categoryTree,
                source: this.wrapper
            });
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
         * Case popup
         * -------------------------------------------------------- */
        openModal(id) {
            if (!this.modal || isNaN(id)) {
                return;
            }

            var index = this.filtered.findIndex(function(c) {
                return c.id === id;
            });

            if (index !== -1) {
                this.modal.open(this.filtered, index);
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
