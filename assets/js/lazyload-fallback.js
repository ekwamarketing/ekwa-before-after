/**
 * EKWA Before After Gallery - lazysizes-compatible fallback loader
 *
 * The gallery outputs lazysizes markup (class="lazyload" + data-src). Themes
 * that already ship lazysizes handle that themselves, so this file bows out
 * when window.lazySizes exists. Otherwise it provides the same behaviour with
 * IntersectionObserver: data-src/data-srcset are swapped in when the image
 * approaches the viewport and the element gets the .lazyloaded class.
 */
(function() {
    'use strict';

    if (window.lazySizes || window.ekwaBagLazyload) {
        return;
    }

    var SELECTOR = 'img.lazyload[data-src], img.lazyload[data-srcset], iframe.lazyload[data-src]';
    var scheduled = false;

    function reveal(el) {
        var src = el.getAttribute('data-src');
        var srcset = el.getAttribute('data-srcset');

        if (srcset) {
            el.setAttribute('srcset', srcset);
            el.removeAttribute('data-srcset');
        }
        if (src) {
            el.setAttribute('src', src);
            el.removeAttribute('data-src');
        }

        el.classList.remove('lazyload');
        el.classList.add('lazyloaded');
    }

    var observer = null;

    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    reveal(entry.target);
                }
            });
        }, {
            // Start fetching before the image is actually on screen
            rootMargin: '300px 0px',
            threshold: 0.01
        });
    }

    function scan(root) {
        var nodes = (root || document).querySelectorAll(SELECTOR);

        Array.prototype.forEach.call(nodes, function(el) {
            if (el.getAttribute('data-ekwa-lazy') === '1') {
                return;
            }
            el.setAttribute('data-ekwa-lazy', '1');

            if (observer) {
                observer.observe(el);
            } else {
                reveal(el); // No IntersectionObserver: load everything
            }
        });
    }

    function scheduleScan() {
        if (scheduled) {
            return;
        }
        scheduled = true;
        window.requestAnimationFrame(function() {
            scheduled = false;
            scan();
        });
    }

    scan();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scan);
    }

    // Gallery cards are rendered after load, so watch for new lazy images
    if (window.MutationObserver) {
        new MutationObserver(scheduleScan).observe(document.documentElement, {
            childList: true,
            subtree: true
        });
    }

    window.ekwaBagLazyload = { scan: scan, reveal: reveal };
})();
