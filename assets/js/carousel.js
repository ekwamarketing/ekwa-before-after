/**
 * EKWA Before After Gallery - Category Carousel JavaScript
 */

(function() {
    'use strict';

    function qs(selector, parent) {
        return (parent || document).querySelector(selector);
    }
    function qsa(selector, parent) {
        return (parent || document).querySelectorAll(selector);
    }

    var FOCUSABLE = 'button:not([disabled]), [href], input, select, textarea, iframe, video[controls], [tabindex]:not([tabindex="-1"])';

    class EKWACategoryCarousel {
        constructor(wrapper) {
            this.wrapper = wrapper;
            this.instanceId = wrapper.dataset.instanceId || '0';
            this.cases = [];
            this.currentSlide = 0;
            this.slidesToShow = 3;
            this.slidesDesktop = 3;
            this.slidesTablet = 2;
            this.slidesMobile = 1;
            this.showArrows = true;
            this.showDots = true;
            this.autoplay = false;
            this.autoplaySpeed = 5000;
            this.showLabels = 1;
            this.autoplayTimer = null;
            this.slideWidth = 0;
            this.gap = 20;

            // Modal state
            this.currentCase = null;
            this.currentCaseIdx = 0;
            this.currentViewIdx = 0;
            this.categoryTree = {};
            this.lastFocused = null;
            this.videoKey = null;

            // Filter state
            this.allCases = [];
            this.activeFilter = 'all';

            this.init();
        }

        init() {
            // Get data from the global carousel data object
            var dataKey = 'ekwaBagCarousel_' + this.instanceId;
            var data = window[dataKey];

            if (!data) {
                console.warn('EKWA Carousel: data not found for instance', this.instanceId);
                return;
            }

            this.cases = data.cases || [];
            this.categoryTree = data.categories || {};
            this.slidesDesktop = parseInt(data.slidesToShow) || 3;
            this.slidesTablet = parseInt(data.slidesTablet) || 2;
            this.slidesMobile = parseInt(data.slidesMobile) || 1;
            this.showArrows = data.showArrows !== '0' && data.showArrows !== false;
            this.showDots = data.showDots !== '0' && data.showDots !== false;
            this.autoplay = data.autoplay === '1' || data.autoplay === true;
            this.autoplaySpeed = parseInt(data.autoplaySpeed) || 5000;
            this.showLabels = data.showLabels !== undefined ? parseInt(data.showLabels) : 1;
            this.showCategoryFilter = data.showCategoryFilter === '1' || data.showCategoryFilter === true;
            this.customTemplateEnabled = data.customTemplateEnabled === '1' || data.customTemplateEnabled === true;
            this.customCardTemplate = data.customCardTemplate || '';

            // Set initial responsive slides count
            this.updateSlidesToShow();

            // Store all cases for filtering
            this.allCases = this.cases.slice();

            this.cacheElements();

            // No cases: the template prints an empty-state message and no
            // track, so there is nothing to wire up.
            if (!this.elTrack) {
                return;
            }

            // Render category filter tabs if enabled
            if (this.showCategoryFilter) {
                this.renderCategoryFilter();
            }

            this.render();
            this.bindEvents();

            if (this.autoplay && this.cases.length > this.slidesToShow) {
                this.startAutoplay();
            }
        }

        /**
         * Determine how many slides to show based on viewport width
         */
        updateSlidesToShow() {
            var w = window.innerWidth;
            if (w <= 600) {
                this.slidesToShow = this.slidesMobile;
            } else if (w <= 1024) {
                this.slidesToShow = this.slidesTablet;
            } else {
                this.slidesToShow = this.slidesDesktop;
            }
            // What the settings ask for at this width, before it is capped:
            // fewer cases than this means nothing has to slide.
            this.slidesConfigured = Math.max(1, this.slidesToShow);

            // Never show more slides than we have cases
            if (this.slidesToShow > this.cases.length) {
                this.slidesToShow = this.cases.length;
            }
        }

        cacheElements() {
            this.elTrack = qs('.ekwa-bag-carousel-track', this.wrapper);
            this.elViewport = qs('.ekwa-bag-carousel-viewport', this.wrapper);
            this.elContainer = qs('.ekwa-bag-carousel-container', this.wrapper);
            this.elPrev = qs('.ekwa-bag-carousel-arrow.prev', this.wrapper);
            this.elNext = qs('.ekwa-bag-carousel-arrow.next', this.wrapper);
            this.elDots = qs('.ekwa-bag-carousel-dots', this.wrapper);
            this.elModal = qs('.ekwa-bag-carousel-modal', this.wrapper);
            this.elFilterTabs = qs('.ekwa-bag-carousel-filter-tabs', this.wrapper);

            this.portalModal();

            this.elModalBody = this.elModal ? qs('.ekwa-bag-carousel-modal-body', this.elModal) : null;
            this.elModalVideo = this.elModal ? qs('.ekwa-bag-carousel-modal-video', this.elModal) : null;

            // Markup from before 1.6.1 (a page cache can still serve it)
            // has no video section; add one after the thumbnails.
            if (!this.elModalVideo && this.elModalBody) {
                this.elModalVideo = document.createElement('div');
                this.elModalVideo.className = 'ekwa-bag-carousel-modal-video';
                this.elModalVideo.style.display = 'none';
                this.elModalVideo.innerHTML = '<div class="ekwa-bag-carousel-modal-video-label">Video</div>' +
                    '<div class="ekwa-bag-carousel-modal-video-frame"></div>';
                this.elModalBody.appendChild(this.elModalVideo);
            }
            this.elModalVideoFrame = this.elModalVideo ? qs('.ekwa-bag-carousel-modal-video-frame', this.elModalVideo) : null;
        }

        /**
         * Move the popup out to <body>, as the gallery does with its own.
         *
         * Inside the page a theme container with its own stacking context
         * (a z-index, transform or filter) can leave a sticky header on top
         * of the popup, however high the popup's z-index is.
         * .ekwa-bag-carousel-modal-portal gives it back the colours and
         * reset it no longer inherits from the carousel wrapper.
         */
        portalModal() {
            if (!this.elModal || this.elModal.parentNode === document.body) {
                return;
            }

            this.elModal.classList.add('ekwa-bag-carousel-modal-portal');
            this.elModal.setAttribute('data-instance-id', this.instanceId);
            document.body.appendChild(this.elModal);
        }

        renderCategoryFilter() {
            if (!this.elFilterTabs) return;

            var self = this;

            // Build category counts from all cases
            var catCounts = {};
            var totalCount = this.allCases.length;

            this.allCases.forEach(function(c) {
                // Use the categories the case belongs to
                var terms = [];
                if (c.mainCat && c.mainCat !== 'uncategorized') terms.push(c.mainCat);
                if (c.subCat) terms.push(c.subCat);

                terms.forEach(function(slug) {
                    catCounts[slug] = (catCounts[slug] || 0) + 1;
                });
            });

            // Build tabs: "All" first, then categories that have cases
            var html = '<button class="ekwa-bag-carousel-filter-tab active" data-filter="all">All <span class="ekwa-bag-carousel-filter-count">' + totalCount + '</span></button>';

            // Gather unique leaf categories (subcategories, or parent cats with no subcategory assignments)
            var displayedCats = {};
            this.allCases.forEach(function(c) {
                // Prefer subcategory if present, otherwise use main category
                var catSlug = c.subCat || c.mainCat;
                if (catSlug && catSlug !== 'uncategorized' && !displayedCats[catSlug]) {
                    // Find label from category tree
                    var label = catSlug;
                    var count = 0;

                    // Count cases that match this specific category
                    self.allCases.forEach(function(cs) {
                        if (cs.subCat === catSlug || (!cs.subCat && cs.mainCat === catSlug)) {
                            count++;
                        }
                    });

                    // Resolve label from categoryTree
                    for (var parentKey in self.categoryTree) {
                        var cat = self.categoryTree[parentKey];
                        if (parentKey === catSlug) {
                            label = cat.label;
                            break;
                        }
                        if (cat.subCats) {
                            var sub = cat.subCats.find(function(s) { return s.key === catSlug; });
                            if (sub) {
                                label = sub.label;
                                break;
                            }
                        }
                    }

                    displayedCats[catSlug] = { label: label, count: count };
                }
            });

            for (var slug in displayedCats) {
                var cat = displayedCats[slug];
                html += '<button class="ekwa-bag-carousel-filter-tab" data-filter="' + this.escAttr(slug) + '">' +
                    this.escHtml(cat.label) + ' <span class="ekwa-bag-carousel-filter-count">' + cat.count + '</span></button>';
            }

            this.elFilterTabs.innerHTML = html;
            this.elFilterTabs.style.display = '';

            // Bind filter tab clicks
            this.elFilterTabs.addEventListener('click', function(e) {
                var tab = e.target.closest('.ekwa-bag-carousel-filter-tab');
                if (!tab) return;

                var filter = tab.dataset.filter;
                self.activeFilter = filter;

                // Update active state
                qsa('.ekwa-bag-carousel-filter-tab', self.elFilterTabs).forEach(function(t) {
                    t.classList.toggle('active', t === tab);
                });

                // Filter cases and re-render
                self.filterCases(filter);
            });
        }

        filterCases(filter) {
            var self = this;

            if (filter === 'all') {
                this.cases = this.allCases.slice();
            } else {
                this.cases = this.allCases.filter(function(c) {
                    return c.subCat === filter || (!c.subCat && c.mainCat === filter);
                });
            }

            // Reset slide position
            this.currentSlide = 0;
            this.updateSlidesToShow();
            this.render();
            this.stopAutoplay();
            if (this.autoplay && this.cases.length > this.slidesToShow) {
                this.startAutoplay();
            }
        }

        render() {
            if (this.cases.length === 0) return;

            // A lone case gets a featured card that shows the whole photo
            this.isSingle = this.cases.length === 1;

            this.renderSlides();
            this.updateSlideWidths();
            this.renderDots();
            this.updateArrows();
        }

        renderSlides() {
            var self = this;
            var html = '';

            this.cases.forEach(function(c, idx) {
                var set = c.sets[0];
                var isCombined = set.isCombined || false;
                var innerHtml;

                if (self.customTemplateEnabled && self.customCardTemplate) {
                    innerHtml = self.renderCustomTemplate(c, set, isCombined);
                } else {
                    innerHtml = self.renderDefaultSlide(c, set, isCombined);
                }

                html +=
                    '<div class="ekwa-bag-carousel-slide" data-id="' + parseInt(c.id, 10) + '" data-index="' + idx + '"' +
                        ' role="button" tabindex="0" aria-label="' + self.escAttr(c.title ? 'View case: ' + c.title : 'View before and after case') + '">' +
                        innerHtml +
                    '</div>';
            });

            this.elTrack.innerHTML = html;
        }

        renderCustomTemplate(c, set, isCombined) {
            var self = this;
            var tpl = this.customCardTemplate;
            var beforeImgTag = '';
            var afterImgTag = '';
            var combinedImgTag = '';
            var beforeUrl = set.before || '';
            var afterUrl = set.after || '';

            if (isCombined) {
                var bwh = (set.beforeWidth && set.beforeHeight) ? ' width="' + parseInt(set.beforeWidth) + '" height="' + parseInt(set.beforeHeight) + '"' : '';
                combinedImgTag = '<img src="' + this.escUrl(beforeUrl) + '" alt="' + this.escAttr(set.beforeAlt || 'Before & After') + '"' + bwh + '>';
                beforeImgTag = combinedImgTag;
                afterImgTag = '';
            } else {
                var bwh2 = (set.beforeWidth && set.beforeHeight) ? ' width="' + parseInt(set.beforeWidth) + '" height="' + parseInt(set.beforeHeight) + '"' : '';
                var awh = (set.afterWidth && set.afterHeight) ? ' width="' + parseInt(set.afterWidth) + '" height="' + parseInt(set.afterHeight) + '"' : '';
                beforeImgTag = '<img src="' + this.escUrl(beforeUrl) + '" alt="' + this.escAttr(set.beforeAlt || 'Before') + '"' + bwh2 + '>';
                afterImgTag = '<img src="' + this.escUrl(afterUrl) + '" alt="' + this.escAttr(set.afterAlt || 'After') + '"' + awh + '>';
                combinedImgTag = beforeImgTag;
            }

            // Resolve category labels
            var categoryLabel = '';
            var subCategoryLabel = '';
            if (this.categoryTree[c.mainCat]) {
                categoryLabel = this.categoryTree[c.mainCat].label || '';
                var subCats = this.categoryTree[c.mainCat].subCats || [];
                var subObj = subCats.find(function(s) { return s.key === c.subCat; });
                subCategoryLabel = subObj ? subObj.label : '';
            }

            tpl = tpl.replace(/\{\{before_image\}\}/g, function() { return beforeImgTag; });
            tpl = tpl.replace(/\{\{after_image\}\}/g, function() { return afterImgTag; });
            tpl = tpl.replace(/\{\{combined_image\}\}/g, function() { return combinedImgTag; });
            tpl = tpl.replace(/\{\{before_image_url\}\}/g, function() { return self.escUrl(beforeUrl); });
            tpl = tpl.replace(/\{\{after_image_url\}\}/g, function() { return self.escUrl(afterUrl); });
            tpl = tpl.replace(/\{\{combined_image_url\}\}/g, function() { return self.escUrl(beforeUrl); });
            tpl = tpl.replace(/\{\{title\}\}/g, function() { return self.escHtml(c.title); });
            tpl = tpl.replace(/\{\{description\}\}/g, function() { return self.escHtml(c.desc || ''); });
            tpl = tpl.replace(/\{\{view_count\}\}/g, c.sets.length);
            tpl = tpl.replace(/\{\{category\}\}/g, function() { return self.escHtml(categoryLabel); });
            tpl = tpl.replace(/\{\{subcategory\}\}/g, function() { return self.escHtml(subCategoryLabel); });

            return tpl;
        }

        // Safe inside quoted attributes too: innerHTML serialisation alone
        // leaves quotes as they are.
        escAttr(str) {
            return this.escHtml(str).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        escHtml(str) {
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(str === null || str === undefined ? '' : String(str)));
            return div.innerHTML;
        }

        // escAttr() that also refuses script-bearing URL schemes
        escUrl(str) {
            var url = String(str === null || str === undefined ? '' : str).trim();
            return /^(javascript|vbscript):/i.test(url) ? '' : this.escAttr(url);
        }

        renderDefaultSlide(c, set, isCombined) {
            var self = this;

            var slideImagesHtml;
            if (isCombined) {
                var beforeLabel = self.showLabels ? '<span class="ekwa-bag-carousel-slide-label left">Before</span>' : '';
                var afterLabel = self.showLabels ? '<span class="ekwa-bag-carousel-slide-label right">After</span>' : '';
                var bWH = (set.beforeWidth && set.beforeHeight) ? ' width="' + parseInt(set.beforeWidth) + '" height="' + parseInt(set.beforeHeight) + '"' : '';
                // Stacked pairs put Before on top and After underneath
                var layoutClass = set.combinedLayout === 'vertical'
                    ? ' ekwa-bag-carousel-combined-v'
                    : ' ekwa-bag-carousel-combined-h';
                slideImagesHtml =
                    '<div class="ekwa-bag-carousel-slide-images ekwa-bag-carousel-combined' + layoutClass + '">' +
                        '<div class="ekwa-bag-carousel-slide-img combined">' +
                            '<img src="' + self.escUrl(set.before) + '" alt="' + self.escAttr(set.beforeAlt || 'Before & After') + '"' + bWH + '>' +
                            beforeLabel + afterLabel +
                        '</div>' +
                    '</div>';
            } else {
                var bLabel = self.showLabels ? '<span class="ekwa-bag-carousel-slide-label">Before</span>' : '';
                var aLabel = self.showLabels ? '<span class="ekwa-bag-carousel-slide-label">After</span>' : '';
                var bWH2 = (set.beforeWidth && set.beforeHeight) ? ' width="' + parseInt(set.beforeWidth) + '" height="' + parseInt(set.beforeHeight) + '"' : '';
                var aWH = (set.afterWidth && set.afterHeight) ? ' width="' + parseInt(set.afterWidth) + '" height="' + parseInt(set.afterHeight) + '"' : '';
                slideImagesHtml = 
                    '<div class="ekwa-bag-carousel-slide-images">' +
                        '<div class="ekwa-bag-carousel-slide-img">' +
                            '<img src="' + self.escUrl(set.before) + '" alt="' + self.escAttr(set.beforeAlt || 'Before') + '"' + bWH2 + '>' +
                            bLabel +
                        '</div>' +
                        '<div class="ekwa-bag-carousel-separator"></div>' +
                        '<div class="ekwa-bag-carousel-slide-img after">' +
                            '<img src="' + self.escUrl(set.after) + '" alt="' + self.escAttr(set.afterAlt || 'After') + '"' + aWH + '>' +
                            aLabel +
                        '</div>' +
                    '</div>';
            }

            // The featured single card has room for the description
            var descHtml = (self.isSingle && c.desc && String(c.desc).trim() !== '')
                ? '<p class="ekwa-bag-carousel-slide-desc">' + self.escHtml(c.desc) + '</p>'
                : '';

            return slideImagesHtml +
                '<div class="ekwa-bag-carousel-slide-content">' +
                    '<h3 class="ekwa-bag-carousel-slide-title">' + self.escHtml(c.title) + '</h3>' +
                    descHtml +
                    '<div class="ekwa-bag-carousel-slide-meta">' +
                        '<span class="ekwa-bag-carousel-slide-views"><i class="fas fa-layer-group"></i> ' + c.sets.length + ' views</span>' +
                        '<span class="ekwa-bag-carousel-slide-action">View <i class="fas fa-arrow-right"></i></span>' +
                    '</div>' +
                '</div>';
        }

        updateSlideWidths() {
            var slides = qsa('.ekwa-bag-carousel-slide', this.elTrack);
            if (!slides.length || !this.elViewport) return;

            // Static: every case already fits, so there is nothing to slide.
            // The classes go on before measuring - they drop the arrow gutters,
            // which changes the viewport width.
            var isStatic = this.cases.length <= this.slidesConfigured;
            var isCustom = this.customTemplateEnabled && !!this.customCardTemplate;
            var featured = this.isSingle && !isCustom;

            this.wrapper.classList.toggle('ekwa-bag-carousel-static', isStatic);
            this.wrapper.classList.toggle('ekwa-bag-carousel-single', featured);

            // Viewport is the actual visible area (inside container padding)
            var viewportWidth = this.elViewport.offsetWidth;

            var gap = this.gap;
            // Static cards keep the width they would have in a full row, so
            // two cases on a three-up carousel are not stretched to halves.
            var slidesToShow = isStatic ? this.slidesConfigured : this.slidesToShow;
            var totalGap = gap * (slidesToShow - 1);
            // Use Math.floor to prevent fractional pixels causing overflow
            var slideWidth = Math.floor((viewportWidth - totalGap) / slidesToShow);

            if (featured) {
                slideWidth = this.featuredWidth(this.cases[0].sets[0], viewportWidth);
            }

            slides.forEach(function(slide) {
                slide.style.width = slideWidth + 'px';
                slide.style.minWidth = slideWidth + 'px';
                slide.style.maxWidth = slideWidth + 'px';
            });

            this.slideWidth = slideWidth;

            // Clamp currentSlide to valid range after breakpoint change
            var maxSlide = Math.max(0, this.cases.length - this.slidesToShow);
            if (this.currentSlide > maxSlide) {
                this.currentSlide = maxSlide;
            }

            this.goToSlide(this.currentSlide, false);
        }

        /**
         * Width of the featured single card: wide enough to show the whole
         * photo at the target height, never wider than the carousel or
         * 960px and never narrower than 320px. A before/after pair sits side
         * by side above 600px and stacked below, as the CSS does.
         */
        featuredWidth(set, viewportWidth) {
            var maxW = Math.min(viewportWidth, 960);
            var minW = Math.min(viewportWidth, 320);
            var targetH = Math.min(520, Math.round(window.innerHeight * 0.65));

            this.wrapper.style.setProperty('--ekwa-bag-single-h', targetH + 'px');

            var w = set ? parseFloat(set.beforeWidth) : 0;
            var h = set ? parseFloat(set.beforeHeight) : 0;
            if (!w || !h || !isFinite(w) || !isFinite(h)) {
                return Math.min(maxW, 720);
            }

            // Images are never scaled up past their own size
            var imgH = Math.min(targetH, h);
            var width = imgH * (w / h);

            if (!set.isCombined) {
                if (window.innerWidth <= 600) {
                    return maxW;
                }
                width = width * 2 + 2; // two photos and the separator
            }

            return Math.round(Math.max(minW, Math.min(maxW, width)));
        }

        renderDots() {
            if (!this.showDots || !this.elDots) return;

            var totalDots = Math.max(1, this.cases.length - this.slidesToShow + 1);
            var html = '';

            for (var i = 0; i < totalDots; i++) {
                html += '<button type="button" class="ekwa-bag-carousel-dot' + (i === this.currentSlide ? ' active' : '') + '" data-dot="' + i + '"' +
                    ' aria-label="Go to slide ' + (i + 1) + '"></button>';
            }

            this.elDots.innerHTML = html;
        }

        updateArrows() {
            if (!this.showArrows) return;

            var maxSlide = Math.max(0, this.cases.length - this.slidesToShow);
            if (this.elPrev) this.elPrev.disabled = this.currentSlide <= 0;
            if (this.elNext) this.elNext.disabled = this.currentSlide >= maxSlide;
        }

        updateDots() {
            if (!this.showDots || !this.elDots) return;

            qsa('.ekwa-bag-carousel-dot', this.elDots).forEach(function(dot, i) {
                dot.classList.toggle('active', i === this.currentSlide);
            }.bind(this));
        }

        goToSlide(index, animate) {
            var maxSlide = Math.max(0, this.cases.length - this.slidesToShow);
            this.currentSlide = Math.max(0, Math.min(index, maxSlide));

            var offset = this.currentSlide * (this.slideWidth + this.gap);

            if (animate === false) {
                this.elTrack.style.transition = 'none';
            } else {
                this.elTrack.style.transition = 'transform 0.4s ease';
            }

            this.elTrack.style.transform = 'translateX(-' + offset + 'px)';

            this.updateArrows();
            this.updateDots();
        }

        nextSlide() {
            var maxSlide = Math.max(0, this.cases.length - this.slidesToShow);
            if (this.currentSlide < maxSlide) {
                this.goToSlide(this.currentSlide + 1);
            } else if (this.autoplay) {
                this.goToSlide(0);
            }
        }

        prevSlide() {
            if (this.currentSlide > 0) {
                this.goToSlide(this.currentSlide - 1);
            }
        }

        startAutoplay() {
            var self = this;
            this.autoplayTimer = setInterval(function() {
                self.nextSlide();
            }, this.autoplaySpeed);
        }

        stopAutoplay() {
            if (this.autoplayTimer) {
                clearInterval(this.autoplayTimer);
                this.autoplayTimer = null;
            }
        }

        bindEvents() {
            var self = this;

            // Arrow clicks
            if (this.elPrev) {
                this.elPrev.addEventListener('click', function() {
                    self.prevSlide();
                    self.stopAutoplay();
                });
            }

            if (this.elNext) {
                this.elNext.addEventListener('click', function() {
                    self.nextSlide();
                    self.stopAutoplay();
                });
            }

            // Dot clicks
            if (this.elDots) {
                this.elDots.addEventListener('click', function(e) {
                    var dot = e.target.closest('.ekwa-bag-carousel-dot');
                    if (dot) {
                        self.goToSlide(parseInt(dot.dataset.dot));
                        self.stopAutoplay();
                    }
                });
            }

            // Slide clicks -> open modal
            this.elTrack.addEventListener('click', function(e) {
                var slide = e.target.closest('.ekwa-bag-carousel-slide');
                if (slide) {
                    var id = parseInt(slide.dataset.id);
                    self.openModal(id);
                }
            });

            // Enter / Space on a focused slide opens it too
            this.elTrack.addEventListener('keydown', function(e) {
                if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
                var slide = e.target.closest ? e.target.closest('.ekwa-bag-carousel-slide') : null;
                if (!slide || e.target !== slide) return;
                e.preventDefault();
                self.openModal(parseInt(slide.dataset.id, 10));
            });

            // Tabbing to a slide that is off to one side slides it into view
            this.elTrack.addEventListener('focusin', function(e) {
                var slide = e.target.closest ? e.target.closest('.ekwa-bag-carousel-slide') : null;
                if (!slide) return;

                var idx = parseInt(slide.dataset.index, 10) || 0;
                if (idx < self.currentSlide) {
                    self.goToSlide(idx);
                } else if (idx >= self.currentSlide + self.slidesToShow) {
                    self.goToSlide(idx - self.slidesToShow + 1);
                }

                // Autoplay would carry a keyboard user's slide away
                var keyboard = false;
                try { keyboard = slide.matches(':focus-visible'); } catch (err) { keyboard = false; }
                if (keyboard) self.stopAutoplay();
            });

            // The browser scrolls the clipped viewport to show a focused
            // slide; the track's transform does the positioning instead.
            if (this.elViewport) {
                this.elViewport.addEventListener('scroll', function() {
                    if (self.elViewport.scrollLeft !== 0) {
                        self.elViewport.scrollLeft = 0;
                    }
                });
            }

            // Modal events
            if (this.elModal) {
                var closeBtn = qs('.ekwa-bag-carousel-modal-close', this.elModal);
                var backdrop = qs('.ekwa-bag-carousel-modal-backdrop', this.elModal);
                var prevBtn = qs('.ekwa-bag-carousel-modal-nav-btn.prev', this.elModal);
                var nextBtn = qs('.ekwa-bag-carousel-modal-nav-btn.next', this.elModal);

                if (closeBtn) closeBtn.addEventListener('click', function() { self.closeModal(); });
                if (backdrop) backdrop.addEventListener('click', function() { self.closeModal(); });
                if (prevBtn) prevBtn.addEventListener('click', function() { self.navCase(-1); });
                if (nextBtn) nextBtn.addEventListener('click', function() { self.navCase(1); });
            }

            // Keyboard events
            document.addEventListener('keydown', function(e) {
                if (!self.elModal || !self.elModal.classList.contains('active')) return;

                // The arrow keys seek a focused video player rather than
                // jumping to the next case.
                var inPlayer = !!(e.target && e.target.closest && e.target.closest('.ekwa-bag-carousel-modal-video'));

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

            // Resize handler - recalculate responsive breakpoints
            var resizeTimeout;
            window.addEventListener('resize', function() {
                clearTimeout(resizeTimeout);
                resizeTimeout = setTimeout(function() {
                    var prevSlidesToShow = self.slidesToShow;
                    self.updateSlidesToShow();

                    // If breakpoint changed, re-render dots
                    if (prevSlidesToShow !== self.slidesToShow) {
                        self.renderDots();
                    }

                    self.updateSlideWidths();
                }, 150);
            });

            // Touch/swipe support
            var startX = 0, moveX = 0, isDragging = false;
            this.elTrack.addEventListener('touchstart', function(e) {
                startX = e.touches[0].clientX;
                isDragging = true;
                self.stopAutoplay();
            }, { passive: true });

            this.elTrack.addEventListener('touchmove', function(e) {
                if (!isDragging) return;
                moveX = e.touches[0].clientX - startX;
            }, { passive: true });

            this.elTrack.addEventListener('touchend', function() {
                if (!isDragging) return;
                isDragging = false;

                if (Math.abs(moveX) > 50) {
                    if (moveX < 0) {
                        self.nextSlide();
                    } else {
                        self.prevSlide();
                    }
                }
                moveX = 0;
            });
        }

        // ===== Modal Methods =====

        openModal(id) {
            var idx = this.cases.findIndex(function(c) { return c.id === id; });

            if (idx === -1 || !this.elModal) return;

            this.currentCaseIdx = idx;
            this.currentCase = this.cases[idx];
            this.currentViewIdx = 0;
            this.lastFocused = document.activeElement;

            this.elModal.classList.add('active');
            this.elModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            this.resetModalScroll();
            this.updateModal();

            var closeBtn = qs('.ekwa-bag-carousel-modal-close', this.elModal);
            if (closeBtn) closeBtn.focus();
        }

        closeModal() {
            if (!this.elModal) return;

            this.clearModalVideo();
            this.elModal.classList.remove('active');
            this.elModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';

            if (this.lastFocused && typeof this.lastFocused.focus === 'function') {
                this.lastFocused.focus();
            }
            this.lastFocused = null;
        }

        // Keeps Tab inside the open popup
        trapFocus(e) {
            var content = qs('.ekwa-bag-carousel-modal-content', this.elModal);
            if (!content) return;

            var focusable = Array.prototype.slice.call(qsa(FOCUSABLE, content)).filter(function(el) {
                return el.offsetParent !== null;
            });
            if (!focusable.length) return;

            var first = focusable[0];
            var last = focusable[focusable.length - 1];

            if (!content.contains(document.activeElement)) {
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
            var c = this.currentCase;
            if (!c) return;

            var view = c.sets[this.currentViewIdx];
            if (!view) return;
            var isCombined = view.isCombined || false;

            // Breadcrumb
            var mainCatLabel = '';
            var subCatLabel = '';
            if (this.categoryTree[c.mainCat]) {
                mainCatLabel = this.categoryTree[c.mainCat].label || '';
                var subCats = this.categoryTree[c.mainCat].subCats || [];
                var subObj = subCats.find(function(s) { return s.key === c.subCat; });
                subCatLabel = subObj ? subObj.label : '';
            }

            var breadcrumb = qs('.ekwa-bag-carousel-modal-breadcrumb', this.elModal);
            var title = qs('.ekwa-bag-carousel-modal-title', this.elModal);
            var desc = qs('.ekwa-bag-carousel-modal-desc', this.elModal);
            var images = qs('.ekwa-bag-carousel-modal-images', this.elModal);
            var beforeImg = qs('.ekwa-bag-carousel-modal-before', this.elModal);
            var afterImg = qs('.ekwa-bag-carousel-modal-after', this.elModal);
            var viewCount = qs('.ekwa-bag-carousel-modal-view-count', this.elModal);
            var currentNum = qs('.ekwa-bag-carousel-modal-current-num', this.elModal);
            var totalNum = qs('.ekwa-bag-carousel-modal-total-num', this.elModal);
            var thumbsEl = qs('.ekwa-bag-carousel-modal-thumbs', this.elModal);
            var prevBtn = qs('.ekwa-bag-carousel-modal-nav-btn.prev', this.elModal);
            var nextBtn = qs('.ekwa-bag-carousel-modal-nav-btn.next', this.elModal);

            if (breadcrumb) breadcrumb.textContent = mainCatLabel + (subCatLabel ? ' \u203A ' + subCatLabel : '');
            if (title) title.textContent = c.title;
            if (desc) {
                var hasDesc = c.desc && String(c.desc).trim() !== '';
                desc.innerHTML = hasDesc ? '<p>' + this.escHtml(c.desc) + '</p>' : '';
                desc.style.display = hasDesc ? '' : 'none';
            }

            // Handle combined vs separate images
            if (images) {
                images.classList.toggle('ekwa-bag-carousel-combined-modal', isCombined);
                images.classList.toggle('ekwa-bag-carousel-no-labels', !this.showLabels);
            }
            if (beforeImg) {
                beforeImg.src = view.before;
                beforeImg.alt = view.beforeAlt || (isCombined ? 'Combined Before/After' : 'Before');
            }
            if (afterImg && !isCombined) {
                afterImg.src = view.after;
                afterImg.alt = view.afterAlt || 'After';
            }

            if (viewCount) viewCount.textContent = c.sets.length;
            if (currentNum) currentNum.textContent = this.currentCaseIdx + 1;
            if (totalNum) totalNum.textContent = this.cases.length;

            // Thumbnails
            if (thumbsEl) {
                var thumbsHtml = '';
                c.sets.forEach(function(s, i) {
                    var thumbCombined = s.isCombined || false;
                    var active = i === self.currentViewIdx;
                    var open = '<button type="button" class="ekwa-bag-carousel-modal-thumb' +
                        (thumbCombined ? ' ekwa-bag-carousel-modal-combined-thumb' : '') + (active ? ' active' : '') + '"' +
                        ' data-idx="' + i + '" aria-label="View ' + (i + 1) + '" aria-pressed="' + (active ? 'true' : 'false') + '">';

                    if (thumbCombined) {
                        var tbWH = (s.beforeWidth && s.beforeHeight) ? ' width="' + parseInt(s.beforeWidth) + '" height="' + parseInt(s.beforeHeight) + '"' : '';
                        thumbsHtml += open +
                            '<img src="' + self.escUrl(s.before) + '" alt="' + self.escAttr(s.beforeAlt || 'View') + '"' + tbWH + '>' +
                            '</button>';
                    } else {
                        var tbBWH = (s.beforeWidth && s.beforeHeight) ? ' width="' + parseInt(s.beforeWidth) + '" height="' + parseInt(s.beforeHeight) + '"' : '';
                        var tbAWH = (s.afterWidth && s.afterHeight) ? ' width="' + parseInt(s.afterWidth) + '" height="' + parseInt(s.afterHeight) + '"' : '';
                        thumbsHtml += open +
                            '<img src="' + self.escUrl(s.before) + '" alt="' + self.escAttr(s.beforeAlt || 'Before') + '"' + tbBWH + '>' +
                            '<img src="' + self.escUrl(s.after) + '" alt="' + self.escAttr(s.afterAlt || 'After') + '"' + tbAWH + '>' +
                            '</button>';
                    }
                });
                thumbsEl.innerHTML = thumbsHtml;

                // Bind thumbnail clicks. The strip is rebuilt, so focus goes
                // back to the thumbnail that was picked.
                qsa('.ekwa-bag-carousel-modal-thumb', thumbsEl).forEach(function(thumb) {
                    thumb.addEventListener('click', function() {
                        var idx = parseInt(this.dataset.idx, 10) || 0;
                        self.currentViewIdx = idx;
                        self.updateModal();

                        var picked = qs('.ekwa-bag-carousel-modal-thumb[data-idx="' + idx + '"]', thumbsEl);
                        if (picked) picked.focus();
                    });
                });
            }

            // Nav buttons
            if (prevBtn) prevBtn.disabled = this.currentCaseIdx === 0;
            if (nextBtn) nextBtn.disabled = this.currentCaseIdx === this.cases.length - 1;

            this.renderModalVideo();
        }

        // ===== Case video: shown in the popup itself, under the thumbnails =====

        // Builds the player for the current case, or hides the section when
        // the case has none. Switching between a case's photo sets keeps the
        // same player, so a video that is playing carries on.
        renderModalVideo() {
            if (!this.elModalVideo || !this.elModalVideoFrame) return;

            var c = this.currentCase;
            var video = c && c.video;
            if (!video || !video.src) {
                this.clearModalVideo();
                return;
            }

            var key = c.id + '|' + video.src;
            if (this.videoKey !== key) {
                if (video.type === 'file') {
                    this.elModalVideoFrame.innerHTML = '<video src="' + this.escUrl(video.src) + '" controls playsinline preload="metadata"></video>';
                } else {
                    this.elModalVideoFrame.innerHTML = '<iframe src="' + this.escUrl(video.src) + '"' +
                        ' title="' + this.escAttr(c.title ? 'Video: ' + c.title : 'Case video') + '"' +
                        ' loading="lazy" allow="autoplay; fullscreen; picture-in-picture; encrypted-media"' +
                        ' allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
                }
                this.videoKey = key;
            }

            this.elModalVideo.style.display = '';
        }

        // Emptying the frame is what stops the playback
        clearModalVideo() {
            if (this.elModalVideoFrame) this.elModalVideoFrame.innerHTML = '';
            if (this.elModalVideo) this.elModalVideo.style.display = 'none';
            this.videoKey = null;
        }

        // Back to the photos - the popup may have been scrolled to the video
        resetModalScroll() {
            if (this.elModalBody) this.elModalBody.scrollTop = 0;
        }

        navCase(dir) {
            var next = this.currentCaseIdx + dir;
            if (next < 0 || next >= this.cases.length) return;

            this.currentCaseIdx = next;
            this.currentCase = this.cases[next];
            this.currentViewIdx = 0;
            this.resetModalScroll();
            this.updateModal();
        }
    }

    // Initialize all carousel instances when DOM is ready
    function initCarousels() {
        var wrappers = qsa('.ekwa-bag-carousel-wrapper');
        wrappers.forEach(function(wrapper) {
            if (wrapper.dataset.ekwaInit === '1') return;
            wrapper.dataset.ekwaInit = '1';
            new EKWACategoryCarousel(wrapper);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCarousels);
    } else {
        initCarousels();
    }

    // Expose for carousels injected after page load (AJAX / page builders)
    window.ekwaBagInitCarousels = initCarousels;

})();
