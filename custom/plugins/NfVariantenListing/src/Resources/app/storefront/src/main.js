/*!
 * NfVariantenListing storefront script – na freilich GmbH
 * Vanilla JS, no imports, no dependencies. Works as webpack entry (main.js) and as the
 * prebuilt file (dist/storefront/js/nf-varianten-listing/nf-varianten-listing.js) – both files contain identical code.
 *
 * Everything runs via event delegation on document, so product boxes loaded later
 * (listing pagination, filters, sliders, AJAX reload) work without re-initialisation.
 *
 *  - Image switch on hover:   [data-nf-vl-option] containing <template class="nf-vl-hover-image">
 *  - Touch: first tap shows the image, second tap opens the variant (without quick buy)
 *  - Quick buy:               radio / select change reloads the box for the chosen variant
 *  - Popup:                   [data-nf-vl-popup] opens the box with all options above the original box
 *
 * Events on document: nfVariantenListing:beforeLoad, :loaded, :popupOpen, :popupClose (detail: { box, ... })
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }
    if (window.NfVariantenListing) {
        return;
    }

    var SEL = {
        box: '.product-box',
        body: '.card-body',
        form: '[data-nf-vl-form]',
        config: 'script.nf-vl-config',
        option: '[data-nf-vl-option]',
        select: '[data-nf-vl-select]',
        popupButton: '[data-nf-vl-popup]',
        image: '.product-image-wrapper img',
        hoverTemplate: 'template.nf-vl-hover-image',
        quantity: '.nf-vl-quantity'
    };
    var LOADING_CLASS = 'nf-vl-is-loading';
    var RESTORE_DELAY = 350;

    var state = {
        popup: null,
        restoreTimer: null,
        primed: null
    };

    /* ---------- helpers ---------- */

    function closestBox(el) {
        return el && el.closest ? el.closest(SEL.box) : null;
    }

    function getConfig(box) {
        if (!box) {
            return null;
        }
        var el = box.querySelector(SEL.config);
        if (!el) {
            return null;
        }
        try {
            return JSON.parse(el.textContent);
        } catch (e) {
            return null;
        }
    }

    function emit(name, detail) {
        var event;
        try {
            event = new CustomEvent('nfVariantenListing:' + name, { detail: detail });
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('nfVariantenListing:' + name, false, false, detail);
        }
        document.dispatchEvent(event);
    }

    function isTouch() {
        return window.matchMedia && window.matchMedia('(hover: none)').matches;
    }

    function buildUrl(cfg, extra) {
        var params = new URLSearchParams();
        params.set('productId', cfg.productId);
        if (cfg.parentId) {
            params.set('parentId', cfg.parentId);
        }
        params.set('layout', cfg.layout || 'standard');
        params.set('displayMode', cfg.displayMode || 'standard');
        if (cfg.nav) {
            params.set('nav', cfg.nav);
        }
        Object.keys(extra).forEach(function (key) {
            var value = extra[key];
            if (value === undefined || value === null) {
                return;
            }
            params.set(key, typeof value === 'object' ? JSON.stringify(value) : String(value));
        });

        return cfg.url + (cfg.url.indexOf('?') === -1 ? '?' : '&') + params.toString();
    }

    function fetchBox(url) {
        return fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.text();
        }).then(function (html) {
            var tpl = document.createElement('template');
            tpl.innerHTML = html;
            var box = tpl.content.querySelector(SEL.box);
            if (!box) {
                throw new Error('No product box in response');
            }
            return box;
        });
    }

    function initShopwarePlugins() {
        var manager = window.PluginManager;
        if (!manager || typeof manager.initializePlugins !== 'function') {
            return;
        }
        try {
            var result = manager.initializePlugins();
            if (result && typeof result.catch === 'function') {
                result.catch(function (e) { console.error(e); });
            }
        } catch (e) {
            console.error(e);
        }
    }

    function setLoading(box, loading) {
        box.classList.toggle(LOADING_CLASS, loading);
        box.setAttribute('aria-busy', loading ? 'true' : 'false');
    }

    function currentSelection(box, cfg) {
        var selection = {};
        if (cfg.selection && !Array.isArray(cfg.selection)) {
            Object.keys(cfg.selection).forEach(function (key) {
                selection[key] = cfg.selection[key];
            });
        }
        box.querySelectorAll(SEL.form + ' input[type="radio"]:checked, ' + SEL.form + ' select').forEach(function (input) {
            if (input.name && input.value && input.value !== '__more') {
                selection[input.name] = input.value;
            }
        });
        return selection;
    }

    function showError(box, cfg) {
        var body = box.querySelector(SEL.body) || box;
        var old = body.querySelector('.nf-vl-error');
        if (old) {
            old.remove();
        }
        var el = document.createElement('div');
        el.className = 'nf-vl-error';
        el.setAttribute('role', 'alert');
        el.textContent = (cfg && cfg.errorLabel) || 'Error';
        body.appendChild(el);
        window.setTimeout(function () { el.remove(); }, 4000);
    }

    /* ---------- quick buy: switch variant inside the box ---------- */

    function switchVariant(box, groupId, optionId) {
        var cfg = getConfig(box);
        if (!cfg || box.classList.contains(LOADING_CLASS)) {
            return;
        }

        var selection = currentSelection(box, cfg);
        selection[groupId] = optionId;

        var quantity = box.querySelector(SEL.quantity);
        var oldQuantity = quantity ? quantity.value : null;
        var url = buildUrl(cfg, {
            options: selection,
            switched: groupId,
            expanded: cfg.expanded ? 1 : 0,
            pinned: cfg.pinned && cfg.pinned.length ? cfg.pinned : null
        });

        setLoading(box, true);
        emit('beforeLoad', { box: box, url: url, selection: selection });

        fetchBox(url).then(function (newBox) {
            var body = box.querySelector(SEL.body);
            var newBody = newBox.querySelector(SEL.body);
            if (body && newBody) {
                body.innerHTML = newBody.innerHTML;
            } else {
                box.innerHTML = newBox.innerHTML;
            }
            restoreQuantity(box, cfg, oldQuantity);
            initShopwarePlugins();
            emit('loaded', { box: box, url: url });
        }).catch(function (error) {
            console.warn('[NfVariantenListing] reload failed', error);
            showError(box, cfg);
        }).then(function () {
            setLoading(box, false);
        });
    }

    function restoreQuantity(box, oldCfg, value) {
        if (value === null) {
            return;
        }
        var cfg = getConfig(box);
        var select = box.querySelector(SEL.quantity);
        if (!cfg || !select) {
            return;
        }
        if (cfg.minPurchase === oldCfg.minPurchase && cfg.maxPurchase === oldCfg.maxPurchase && cfg.purchaseSteps === oldCfg.purchaseSteps) {
            if (select.querySelector('option[value="' + value + '"]')) {
                select.value = value;
            }
        }
    }

    /* ---------- image switch ---------- */

    function showHoverImage(option) {
        var template = option.querySelector(SEL.hoverTemplate);
        var box = closestBox(option);
        if (!template || !box) {
            return;
        }
        var img = box.querySelector(SEL.image);
        var source = template.content ? template.content.querySelector('img') : null;
        if (!img || !source) {
            return;
        }

        window.clearTimeout(state.restoreTimer);

        if (!img.hasAttribute('data-nf-vl-original')) {
            img.setAttribute('data-nf-vl-original', JSON.stringify({
                src: img.getAttribute('src'),
                srcset: img.getAttribute('srcset'),
                sizes: img.getAttribute('sizes')
            }));
        }

        ['srcset', 'sizes'].forEach(function (attr) {
            if (source.hasAttribute(attr)) {
                img.setAttribute(attr, source.getAttribute(attr));
            } else {
                img.removeAttribute(attr);
            }
        });
        img.setAttribute('src', source.getAttribute('src'));
        img.classList.add('nf-vl-hover-active');
    }

    function restoreImage(box) {
        if (!box) {
            return;
        }
        var img = box.querySelector(SEL.image + '[data-nf-vl-original]');
        if (!img) {
            return;
        }
        var original;
        try {
            original = JSON.parse(img.getAttribute('data-nf-vl-original'));
        } catch (e) {
            return;
        }
        ['srcset', 'sizes'].forEach(function (attr) {
            if (original[attr]) {
                img.setAttribute(attr, original[attr]);
            } else {
                img.removeAttribute(attr);
            }
        });
        if (original.src) {
            img.setAttribute('src', original.src);
        }
        img.removeAttribute('data-nf-vl-original');
        img.classList.remove('nf-vl-hover-active');
    }

    function scheduleRestore(box) {
        window.clearTimeout(state.restoreTimer);
        state.restoreTimer = window.setTimeout(function () {
            restoreImage(box);
        }, RESTORE_DELAY);
    }

    document.addEventListener('mouseover', function (event) {
        if (isTouch()) {
            return;
        }
        var option = event.target.closest ? event.target.closest(SEL.option) : null;
        if (option && !(event.relatedTarget && option.contains(event.relatedTarget))) {
            showHoverImage(option);
        }
    });

    document.addEventListener('mouseout', function (event) {
        if (isTouch()) {
            return;
        }
        var form = event.target.closest ? event.target.closest(SEL.form) : null;
        if (form && !(event.relatedTarget && form.contains(event.relatedTarget))) {
            scheduleRestore(closestBox(form));
        }
    });

    /* ---------- popup ---------- */

    function openPopup(box) {
        var cfg = getConfig(box);
        if (!cfg || box.classList.contains(LOADING_CLASS)) {
            return;
        }
        closePopup();

        var quantity = box.querySelector(SEL.quantity);
        var url = buildUrl(cfg, { options: currentSelection(box, cfg), expanded: 1 });

        setLoading(box, true);
        emit('beforeLoad', { box: box, url: url, popup: true });

        fetchBox(url).then(function (popupBox) {
            var backdrop = document.createElement('div');
            backdrop.className = 'nf-vl-backdrop';

            popupBox.classList.add('nf-vl-popup');
            popupBox.setAttribute('role', 'dialog');
            popupBox.setAttribute('aria-modal', 'true');

            var close = document.createElement('button');
            close.type = 'button';
            close.className = 'nf-vl-popup-close';
            close.setAttribute('aria-label', cfg.closeLabel || 'Close');
            close.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.41 12l5.3-5.29a1 1 0 1 0-1.42-1.42L12 10.59l-5.29-5.3a1 1 0 0 0-1.42 1.42l5.3 5.29-5.3 5.29a1 1 0 1 0 1.42 1.42l5.29-5.3 5.29 5.3a1 1 0 0 0 1.42-1.42z"/></svg>';
            popupBox.appendChild(close);

            document.body.appendChild(backdrop);
            document.body.appendChild(popupBox);
            document.body.classList.add('nf-vl-popup-open');

            var popupQuantity = popupBox.querySelector(SEL.quantity);
            if (quantity && popupQuantity && popupQuantity.querySelector('option[value="' + quantity.value + '"]')) {
                popupQuantity.value = quantity.value;
            }

            var onKey = function (e) {
                if (e.key === 'Escape') {
                    closePopup();
                }
            };
            var onResize = function () {
                positionPopup();
            };
            var onSubmit = function (e) {
                if (e.target.closest && e.target.closest('[data-add-to-cart]')) {
                    window.setTimeout(closePopup, 150);
                }
            };

            close.addEventListener('click', closePopup);
            backdrop.addEventListener('click', closePopup);
            document.addEventListener('keyup', onKey);
            window.addEventListener('resize', onResize, { passive: true });
            popupBox.addEventListener('submit', onSubmit, true);

            state.popup = {
                anchor: box,
                el: popupBox,
                backdrop: backdrop,
                cleanup: function () {
                    document.removeEventListener('keyup', onKey);
                    window.removeEventListener('resize', onResize);
                }
            };

            positionPopup();
            initShopwarePlugins();
            close.focus({ preventScroll: true });

            var rect = popupBox.getBoundingClientRect();
            if (rect.top < 0 || rect.top > window.innerHeight - 100) {
                window.scrollTo({ top: rect.top + window.pageYOffset - 60, behavior: 'smooth' });
            }

            emit('popupOpen', { box: box, popup: popupBox });
        }).catch(function (error) {
            console.warn('[NfVariantenListing] popup failed', error);
            showError(box, cfg);
        }).then(function () {
            setLoading(box, false);
        });
    }

    function positionPopup() {
        var popup = state.popup;
        if (!popup) {
            return;
        }
        var rect = popup.anchor.getBoundingClientRect();
        if (!rect.width) {
            closePopup();
            return;
        }
        var viewport = document.documentElement.clientWidth;
        var width = Math.max(rect.width, Math.min(300, viewport - 20));
        var left = rect.left + window.pageXOffset - (width - rect.width) / 2;
        left = Math.max(10 + window.pageXOffset, Math.min(left, window.pageXOffset + viewport - width - 10));

        popup.el.style.width = width + 'px';
        popup.el.style.left = left + 'px';
        popup.el.style.top = (rect.top + window.pageYOffset) + 'px';
        popup.el.style.minHeight = rect.height + 'px';
    }

    function closePopup() {
        var popup = state.popup;
        if (!popup) {
            return;
        }
        state.popup = null;
        popup.cleanup();
        popup.el.remove();
        popup.backdrop.remove();
        document.body.classList.remove('nf-vl-popup-open');
        emit('popupClose', { box: popup.anchor });
    }

    /* ---------- clicks & changes ---------- */

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target.closest) {
            return;
        }

        var popupButton = target.closest(SEL.popupButton);
        if (popupButton) {
            event.preventDefault();
            var popupBox = closestBox(popupButton);
            if (popupBox && popupBox.classList.contains('nf-vl-popup')) {
                return;
            }
            openPopup(popupBox);
            return;
        }

        var option = target.closest(SEL.option);
        if (!option) {
            return;
        }
        var box = closestBox(option);
        var cfg = getConfig(box);
        if (!cfg) {
            return;
        }

        if (option.tagName === 'A') {
            // without quick buy: touch devices show the image first, second tap navigates
            if (cfg.switchImageOnTouch && isTouch() && option.querySelector(SEL.hoverTemplate) && state.primed !== option) {
                event.preventDefault();
                if (state.primed) {
                    state.primed.classList.remove('is-primed');
                }
                state.primed = option;
                option.classList.add('is-primed');
                showHoverImage(option);
            }
            return;
        }

        // quick buy label: clicking the already selected option again opens the detail page
        if (target.tagName === 'INPUT') {
            return;
        }
        var input = option.querySelector('input');
        if (input && input.checked && cfg.detailLinkOnSecondClick && !box.classList.contains(LOADING_CLASS) && option.getAttribute('data-url')) {
            event.preventDefault();
            window.location.href = option.getAttribute('data-url');
        }
    });

    document.addEventListener('focusin', function (event) {
        var select = event.target.closest ? event.target.closest(SEL.select) : null;
        if (select) {
            select.setAttribute('data-previous', select.value);
        }
    });

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!target.closest || !target.closest(SEL.form)) {
            return;
        }
        var box = closestBox(target);
        var cfg = getConfig(box);
        if (!cfg) {
            return;
        }

        if (target.matches(SEL.select)) {
            var selected = target.options[target.selectedIndex];
            if (!cfg.quickBuy) {
                var url = selected ? selected.getAttribute('data-url') : null;
                if (url) {
                    window.location.href = url;
                }
                return;
            }
            if (target.value === '__more') {
                target.value = target.getAttribute('data-previous') || '';
                if (!box.classList.contains('nf-vl-popup')) {
                    openPopup(box);
                }
                return;
            }
            if (target.value) {
                switchVariant(box, target.name, target.value);
            }
            return;
        }

        if (cfg.quickBuy && target.type === 'radio' && target.checked) {
            switchVariant(box, target.name, target.value);
        }
    });

    window.NfVariantenListing = {
        version: '1.0.0',
        switchVariant: switchVariant,
        openPopup: openPopup,
        closePopup: closePopup
    };
})();
