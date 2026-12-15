/*!
 * NfBlog storefront script – na freilich GmbH
 * Vanilla JS, no imports, no dependencies. Works as webpack entry (main.js) and as the
 * prebuilt file (dist/storefront/js/nf-blog/nf-blog.js) – both files contain identical code.
 *
 * Features (all via event delegation on document):
 *  - Lightbox for galleries:       [data-nf-blog-lightbox] > a[data-nf-blog-lightbox-item]
 *  - Slider prev/next buttons:     [data-nf-blog-slider] with [data-nf-blog-slider-track]
 *  - Copy-link button:             [data-nf-blog-copy]
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }
    if (window.NfBlogStorefront) {
        return;
    }
    window.NfBlogStorefront = { version: '1.0.0' };

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function closest(el, selector) {
        if (!el || el.nodeType !== 1) {
            el = el && el.parentElement;
        }
        return el && el.closest ? el.closest(selector) : null;
    }

    function parseJson(value, fallback) {
        if (!value) {
            return fallback;
        }
        try {
            return JSON.parse(value);
        } catch (e) {
            return fallback;
        }
    }

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    /* ------------------------------------------------------------------ *
     * Fallback styles – only injected when the theme SCSS was not compiled
     * (base.scss sets the custom property --nf-blog-styles on :root).
     * ------------------------------------------------------------------ */
    function ensureStyles() {
        var marker = '';
        try {
            marker = window.getComputedStyle(document.documentElement).getPropertyValue('--nf-blog-styles');
        } catch (e) {
            marker = '';
        }
        if ((marker && marker.trim() !== '') || document.getElementById('nf-blog-fallback-styles')) {
            return;
        }
        var css = '' +
            '.nf-blog-lightbox{position:fixed;inset:0;z-index:2000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.9);color:#fff;padding:3rem 3.5rem}' +
            '.nf-blog-lightbox[hidden]{display:none}' +
            '.nf-blog-lightbox-figure{margin:0;max-width:100%;max-height:100%;display:flex;flex-direction:column;align-items:center}' +
            '.nf-blog-lightbox-image{max-width:100%;max-height:calc(100vh - 8rem);object-fit:contain}' +
            '.nf-blog-lightbox-caption{margin-top:.75rem;text-align:center;font-size:.9rem}' +
            '.nf-blog-lightbox-counter{position:absolute;top:1rem;left:1rem;font-size:.875rem}' +
            '.nf-blog-lightbox-btn{position:absolute;border:0;background:rgba(255,255,255,.15);color:#fff;width:2.75rem;height:2.75rem;border-radius:50%;font-size:1.5rem;line-height:1;cursor:pointer}' +
            '.nf-blog-lightbox-btn:focus-visible{outline:2px solid #fff;outline-offset:2px}' +
            '.nf-blog-lightbox-close{top:1rem;right:1rem}' +
            '.nf-blog-lightbox-prev{left:.5rem;top:50%;transform:translateY(-50%)}' +
            '.nf-blog-lightbox-next{right:.5rem;top:50%;transform:translateY(-50%)}' +
            '.nf-blog-lightbox-btn[hidden]{display:none}' +
            'html.nf-blog-lightbox-open{overflow:hidden}';
        var style = document.createElement('style');
        style.id = 'nf-blog-fallback-styles';
        style.appendChild(document.createTextNode(css));
        document.head.appendChild(style);
    }

    /* ------------------------------------------------------------------ *
     * Lightbox
     * ------------------------------------------------------------------ */
    var lightbox = {
        root: null,
        img: null,
        caption: null,
        counter: null,
        btnClose: null,
        btnPrev: null,
        btnNext: null,
        items: [],
        index: 0,
        labels: {},
        trigger: null,
        touchX: null
    };

    var defaultLabels = {
        dialog: 'Image gallery',
        close: 'Close',
        prev: 'Previous image',
        next: 'Next image',
        counter: '%current% / %total%'
    };

    function createButton(className, text) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'nf-blog-lightbox-btn ' + className;
        btn.innerHTML = '<span aria-hidden="true">' + text + '</span>';
        return btn;
    }

    function buildLightbox() {
        if (lightbox.root) {
            return;
        }
        ensureStyles();

        var root = document.createElement('div');
        root.className = 'nf-blog-lightbox';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('tabindex', '-1');
        root.hidden = true;

        var counter = document.createElement('p');
        counter.className = 'nf-blog-lightbox-counter';
        counter.setAttribute('aria-live', 'polite');

        var figure = document.createElement('figure');
        figure.className = 'nf-blog-lightbox-figure';
        var img = document.createElement('img');
        img.className = 'nf-blog-lightbox-image';
        img.alt = '';
        var caption = document.createElement('figcaption');
        caption.className = 'nf-blog-lightbox-caption';
        figure.appendChild(img);
        figure.appendChild(caption);

        var btnClose = createButton('nf-blog-lightbox-close', '&times;');
        var btnPrev = createButton('nf-blog-lightbox-prev', '&lsaquo;');
        var btnNext = createButton('nf-blog-lightbox-next', '&rsaquo;');

        root.appendChild(counter);
        root.appendChild(figure);
        root.appendChild(btnPrev);
        root.appendChild(btnNext);
        root.appendChild(btnClose);
        document.body.appendChild(root);

        btnClose.addEventListener('click', closeLightbox);
        btnPrev.addEventListener('click', function () { showItem(lightbox.index - 1); });
        btnNext.addEventListener('click', function () { showItem(lightbox.index + 1); });

        // click on the backdrop (not on the image or buttons) closes
        root.addEventListener('click', function (event) {
            if (event.target === root || event.target === figure) {
                closeLightbox();
            }
        });

        root.addEventListener('keydown', onLightboxKeydown);

        root.addEventListener('touchstart', function (event) {
            if (event.touches && event.touches.length === 1) {
                lightbox.touchX = event.touches[0].clientX;
            }
        }, { passive: true });
        root.addEventListener('touchend', function (event) {
            if (lightbox.touchX === null || !event.changedTouches || !event.changedTouches.length) {
                return;
            }
            var dx = event.changedTouches[0].clientX - lightbox.touchX;
            lightbox.touchX = null;
            if (Math.abs(dx) > 50) {
                showItem(lightbox.index + (dx < 0 ? 1 : -1));
            }
        });

        lightbox.root = root;
        lightbox.img = img;
        lightbox.caption = caption;
        lightbox.counter = counter;
        lightbox.btnClose = btnClose;
        lightbox.btnPrev = btnPrev;
        lightbox.btnNext = btnNext;
    }

    function applyLabels() {
        var l = lightbox.labels;
        lightbox.root.setAttribute('aria-label', l.dialog);
        lightbox.btnClose.setAttribute('aria-label', l.close);
        lightbox.btnPrev.setAttribute('aria-label', l.prev);
        lightbox.btnNext.setAttribute('aria-label', l.next);
    }

    function showItem(index) {
        var total = lightbox.items.length;
        if (!total) {
            return;
        }
        // wrap around
        lightbox.index = (index + total) % total;
        var item = lightbox.items[lightbox.index];

        lightbox.img.src = item.getAttribute('href');
        lightbox.img.alt = item.getAttribute('data-alt') || '';
        var caption = item.getAttribute('data-caption') || '';
        lightbox.caption.textContent = caption;
        lightbox.caption.hidden = caption === '';

        lightbox.counter.textContent = String(lightbox.labels.counter)
            .replace('%current%', String(lightbox.index + 1))
            .replace('%total%', String(total));
        lightbox.counter.hidden = total < 2;
        lightbox.btnPrev.hidden = total < 2;
        lightbox.btnNext.hidden = total < 2;
    }

    function openLightbox(gallery, trigger) {
        buildLightbox();
        var labels = parseJson(gallery.getAttribute('data-nf-blog-lightbox-labels'), {});
        lightbox.labels = {};
        Object.keys(defaultLabels).forEach(function (key) {
            lightbox.labels[key] = labels[key] || defaultLabels[key];
        });
        applyLabels();

        lightbox.items = Array.prototype.slice.call(gallery.querySelectorAll('[data-nf-blog-lightbox-item]'));
        lightbox.trigger = trigger;

        showItem(Math.max(0, lightbox.items.indexOf(trigger)));
        lightbox.root.hidden = false;
        document.documentElement.classList.add('nf-blog-lightbox-open');
        lightbox.btnClose.focus();
    }

    function closeLightbox() {
        if (!lightbox.root || lightbox.root.hidden) {
            return;
        }
        lightbox.root.hidden = true;
        lightbox.img.removeAttribute('src');
        document.documentElement.classList.remove('nf-blog-lightbox-open');
        if (lightbox.trigger && typeof lightbox.trigger.focus === 'function') {
            lightbox.trigger.focus();
        }
        lightbox.trigger = null;
    }

    function getFocusable() {
        return Array.prototype.slice.call(lightbox.root.querySelectorAll('button')).filter(function (btn) {
            return !btn.hidden && !btn.disabled;
        });
    }

    function onLightboxKeydown(event) {
        var key = event.key;
        if (key === 'Escape' || key === 'Esc') {
            event.preventDefault();
            closeLightbox();
        } else if (key === 'ArrowLeft' || key === 'Left') {
            event.preventDefault();
            showItem(lightbox.index - 1);
        } else if (key === 'ArrowRight' || key === 'Right') {
            event.preventDefault();
            showItem(lightbox.index + 1);
        } else if (key === 'Tab') {
            // focus trap
            var focusable = getFocusable();
            if (!focusable.length) {
                event.preventDefault();
                return;
            }
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            var active = document.activeElement;
            if (event.shiftKey && (active === first || active === lightbox.root)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first.focus();
            } else if (focusable.indexOf(active) === -1) {
                event.preventDefault();
                first.focus();
            }
        }
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        var trigger = closest(event.target, '[data-nf-blog-lightbox-item]');
        if (!trigger) {
            return;
        }
        var gallery = closest(trigger, '[data-nf-blog-lightbox]');
        if (!gallery) {
            return;
        }
        event.preventDefault();
        openLightbox(gallery, trigger);
    });

    // Keep focus inside an open lightbox
    document.addEventListener('focusin', function (event) {
        if (lightbox.root && !lightbox.root.hidden && !lightbox.root.contains(event.target)) {
            lightbox.btnClose.focus();
        }
    });

    /* ------------------------------------------------------------------ *
     * Slider (CSS scroll-snap track, buttons scroll by the visible width)
     * ------------------------------------------------------------------ */
    function updateSlider(slider) {
        var track = slider.querySelector('[data-nf-blog-slider-track]');
        if (!track) {
            return;
        }
        var prev = slider.querySelector('[data-nf-blog-slider-prev]');
        var next = slider.querySelector('[data-nf-blog-slider-next]');
        var controls = slider.querySelector('[data-nf-blog-slider-controls]');
        var maxScroll = track.scrollWidth - track.clientWidth;
        var scrollable = maxScroll > 2;

        if (controls) {
            controls.hidden = !scrollable;
        }
        if (prev) {
            prev.disabled = !scrollable || track.scrollLeft <= 2;
        }
        if (next) {
            next.disabled = !scrollable || track.scrollLeft >= maxScroll - 2;
        }
    }

    function updateAllSliders() {
        var sliders = document.querySelectorAll('[data-nf-blog-slider]');
        for (var i = 0; i < sliders.length; i++) {
            updateSlider(sliders[i]);
        }
    }

    document.addEventListener('click', function (event) {
        var button = closest(event.target, '[data-nf-blog-slider-prev], [data-nf-blog-slider-next]');
        if (!button) {
            return;
        }
        var slider = closest(button, '[data-nf-blog-slider]');
        var track = slider && slider.querySelector('[data-nf-blog-slider-track]');
        if (!track) {
            return;
        }
        event.preventDefault();
        var direction = button.hasAttribute('data-nf-blog-slider-prev') ? -1 : 1;
        var distance = track.clientWidth * direction;
        if (typeof track.scrollBy === 'function') {
            track.scrollBy({ left: distance, behavior: reducedMotion ? 'auto' : 'smooth' });
        } else {
            track.scrollLeft += distance;
        }
    });

    // scroll does not bubble – listen in the capture phase
    var scrollTimer = null;
    document.addEventListener('scroll', function (event) {
        var target = event.target;
        if (!target || target.nodeType !== 1 || !target.hasAttribute('data-nf-blog-slider-track')) {
            return;
        }
        if (scrollTimer) {
            window.clearTimeout(scrollTimer);
        }
        scrollTimer = window.setTimeout(function () {
            var slider = closest(target, '[data-nf-blog-slider]');
            if (slider) {
                updateSlider(slider);
            }
        }, 60);
    }, true);

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        if (resizeTimer) {
            window.clearTimeout(resizeTimer);
        }
        resizeTimer = window.setTimeout(updateAllSliders, 150);
    });
    window.addEventListener('load', updateAllSliders);

    /* ------------------------------------------------------------------ *
     * Copy link
     * ------------------------------------------------------------------ */
    function fallbackCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(area);
        return ok;
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).then(function () { return true; }, function () {
                return fallbackCopy(text);
            });
        }
        return Promise.resolve(fallbackCopy(text));
    }

    function revealCopyButtons() {
        var buttons = document.querySelectorAll('[data-nf-blog-copy][hidden]');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].hidden = false;
        }
    }

    document.addEventListener('click', function (event) {
        var button = closest(event.target, '[data-nf-blog-copy]');
        if (!button) {
            return;
        }
        event.preventDefault();
        var url = button.getAttribute('data-nf-blog-copy-url') || window.location.href;
        var container = closest(button, '[data-nf-blog-share]') || button.parentNode;
        var status = container ? container.querySelector('[data-nf-blog-copy-status]') : null;

        copyText(url).then(function (ok) {
            var message = ok
                ? (button.getAttribute('data-nf-blog-copy-success') || 'Copied')
                : (button.getAttribute('data-nf-blog-copy-error') || 'Copy failed');
            if (status) {
                status.textContent = '';
                // re-set after a tick so screen readers announce repeated messages
                window.setTimeout(function () { status.textContent = message; }, 50);
            }
            button.classList.toggle('is-copied', ok);
            button.setAttribute('data-nf-blog-copy-state', ok ? 'success' : 'error');
            window.setTimeout(function () {
                button.classList.remove('is-copied');
                button.removeAttribute('data-nf-blog-copy-state');
            }, 2500);
        });
    });

    /* ------------------------------------------------------------------ *
     * Init
     * ------------------------------------------------------------------ */
    function init() {
        revealCopyButtons();
        updateAllSliders();
    }

    onReady(init);

    // Content loaded later (e.g. CMS AJAX, offcanvas tabs) – re-run the cheap init on DOM changes
    if (typeof window.MutationObserver === 'function') {
        var initTimer = null;
        onReady(function () {
            new window.MutationObserver(function () {
                if (initTimer) {
                    window.clearTimeout(initTimer);
                }
                initTimer = window.setTimeout(init, 100);
            }).observe(document.body, { childList: true, subtree: true });
        });
    }
})();
