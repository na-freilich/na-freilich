import Plugin from 'src/plugin-system/plugin.class';

export default class NfGtmTrackingPlugin extends Plugin {
    init() {
        this._registerEvents();
        this._bindAddToCartPlugins();
        this._bindOffCanvas();

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', this._initWishlistTracking.bind(this));
        } else {
            this._initWishlistTracking();
        }
    }

    _registerEvents() {
        document.addEventListener('submit', this._onFormSubmit.bind(this), true);
        document.addEventListener('submit', this._onRemoveSubmit.bind(this), true);
        document.addEventListener('submit', this._onQuantitySubmit.bind(this), true);
        document.addEventListener('change', this._onQuantityChange.bind(this), true);
        document.addEventListener('click', this._onSelectItemClick.bind(this));
    }

    _bindAddToCartPlugins() {
        const instances = window.PluginManager.getPluginInstances('AddToCart') || [];
        instances.forEach((instance) => {
            if (!instance.$emitter || instance.el.dataset.nfGtmAddBound === '1') {
                return;
            }
            instance.el.dataset.nfGtmAddBound = '1';
            instance.$emitter.subscribe('beforeFormSubmit', () => {
                const form = instance.el && instance.el.tagName === 'FORM'
                    ? instance.el
                    : instance.el.closest('form');
                if (form) {
                    this._pushAddToCart(form);
                }
            });
        });
    }

    _bindOffCanvas() {
        const instances = window.PluginManager.getPluginInstances('OffCanvasCart') || [];
        instances.forEach((instance) => {
            if (!instance.$emitter || instance.el.dataset.nfGtmOffcanvasBound === '1') {
                return;
            }
            instance.el.dataset.nfGtmOffcanvasBound = '1';
            instance.$emitter.subscribe('offCanvasOpened', () => {
                window.setTimeout(() => this._pushOffCanvasCart(), 0);
            });
        });
    }

    _onFormSubmit(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-add-to-cart')) {
            return;
        }

        this._pushAddToCart(form);
    }

    _pushAddToCart(form) {
        if (!this._flag('add') || form.dataset.nfGtmAddTracked === '1') {
            return;
        }

        const item = this._itemFromForm(form);
        if (!item) {
            return;
        }

        form.dataset.nfGtmAddTracked = '1';
        window.setTimeout(() => {
            delete form.dataset.nfGtmAddTracked;
        }, 500);

        const quantityInput = form.querySelector('input[name^="lineItems"][name$="[quantity]"]');
        const quantity = quantityInput ? parseInt(quantityInput.value, 10) : (item.quantity || 1);
        item.quantity = Number.isNaN(quantity) ? 1 : quantity;
        this._setListIndex(form, item);

        const price = parseFloat(item.price) || 0;
        this._pushEcommerce('add_to_cart', price * item.quantity, [item]);
        this._log('The add_to_cart push event was successfully executed', item);
    }

    _onSelectItemClick(event) {
        if (!this._flag('select')) {
            return;
        }

        const link = event.target.closest('a');
        if (!link || link.closest('form[data-add-to-cart]')) {
            return;
        }

        if (link.classList.contains('product-detail-configurator-option') || link.closest('.product-detail-configurator')) {
            return;
        }

        const box = link.closest('.product-box, [data-product-information]');
        const item = this._itemFromBox(box);
        if (!item) {
            return;
        }

        this._setListIndex(box, item);
        const price = parseFloat(item.price) || 0;
        this._pushEcommerce('select_item', price, [item]);
        this._log('select_item push successful', item);
    }

    _pushOffCanvasCart() {
        const offCanvasDataEl = document.getElementById('js-nf-gtm-offcanvas-data');
        if (!offCanvasDataEl) {
            return;
        }

        if (this._skipNextViewCart) {
            this._skipNextViewCart = false;
            return;
        }

        if (window.nfGtmLastOffCanvasTime && (Date.now() - window.nfGtmLastOffCanvasTime < 1000)) {
            return;
        }
        window.nfGtmLastOffCanvasTime = Date.now();

        const items = this._parseItem(offCanvasDataEl.dataset.nfCartItems);
        const cartValue = parseFloat(offCanvasDataEl.dataset.nfCartValue);
        if (!Array.isArray(items) || items.length === 0) {
            return;
        }

        this._pushEcommerce('view_cart', cartValue, items);
        this._log('view_cart push event (Off-Canvas) successfully executed', items);
    }

    _onQuantitySubmit(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        this._trackQuantityDelta(form);
    }

    _onQuantityChange(event) {
        const field = event.target;
        if (!(field instanceof HTMLInputElement) && !(field instanceof HTMLSelectElement)) {
            return;
        }

        const form = field.form || field.closest('form');
        if (!form) {
            return;
        }

        if (!field.classList.contains('js-offcanvas-cart-change-quantity')
            && !field.classList.contains('js-offcanvas-cart-change-quantity-number')
            && !this._isQuantityForm(form)
        ) {
            return;
        }

        this._trackQuantityDelta(form, field);
    }

    _trackQuantityDelta(form, field) {
        if (!this._isQuantityForm(form) || form.dataset.nfGtmQtyTracked === '1') {
            return;
        }

        const item = this._removeItem(form);
        if (!item) {
            return;
        }

        const quantityInput = field
            || form.querySelector('.js-offcanvas-cart-change-quantity, .js-offcanvas-cart-change-quantity-number, [name="quantity"], input[name$="[quantity]"], select[name$="[quantity]"]');
        const newQuantity = quantityInput ? parseInt(quantityInput.value, 10) : NaN;
        const oldQuantity = parseInt(item.quantity, 10) || 1;
        if (Number.isNaN(newQuantity) || newQuantity === oldQuantity) {
            return;
        }

        form.dataset.nfGtmQtyTracked = '1';
        window.setTimeout(() => {
            delete form.dataset.nfGtmQtyTracked;
        }, 500);

        const delta = newQuantity - oldQuantity;
        const tracked = { ...item, quantity: Math.abs(delta) };
        this._skipNextViewCart = true;

        if (delta > 0 && this._flag('add')) {
            const price = parseFloat(tracked.price) || 0;
            this._pushEcommerce('add_to_cart', price * tracked.quantity, [tracked]);
            this._log('The add_to_cart push event was successfully executed', tracked);
            return;
        }

        if (delta < 0 && this._flag('remove')) {
            this._pushRemove(tracked);
        }
    }

    _isQuantityForm(form) {
        const action = form.getAttribute('action') || '';

        return action.indexOf('/checkout/line-item/change-quantity') !== -1
            || !!form.querySelector('.js-offcanvas-cart-change-quantity, .js-offcanvas-cart-change-quantity-number');
    }

    _onRemoveSubmit(event) {
        if (!this._flag('remove')) {
            return;
        }

        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !this._isRemoveForm(form)) {
            return;
        }

        const item = this._removeItem(form);
        if (!item) {
            return;
        }

        const ajax = form.classList.contains('js-offcanvas-cart-remove-product');
        if (ajax || !window.google_tag_manager) {
            this._pushRemove(item);
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        this._pushRemove(item, () => form.submit());
    }

    _pushRemove(item, done) {
        const price = parseFloat(item.price) || 0;
        const quantity = parseInt(item.quantity, 10) || 1;
        const payload = this._ecommercePayload('remove_from_cart', price * quantity, [item]);

        if (typeof done === 'function') {
            let finished = false;
            const finish = () => {
                if (finished) {
                    return;
                }
                finished = true;
                done();
            };
            payload.eventCallback = finish;
            payload.eventTimeout = 1000;
            window.setTimeout(finish, 1200);
        }

        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ ecommerce: null });
        window.dataLayer.push(payload);
        this._log('remove_from_cart push successful', item);
    }

    _isRemoveForm(form) {
        const action = form.getAttribute('action') || '';

        return action.indexOf('/checkout/line-item/delete') !== -1
            || form.classList.contains('js-offcanvas-cart-remove-product');
    }

    _removeItem(form) {
        const scope = form.closest('.line-item') || form.closest('li') || form;
        const input = scope.querySelector('.js-nf-gtm-track-item')
            || scope.querySelector('[data-nf-gtm-item]');
        if (!input) {
            return null;
        }

        const raw = input.dataset.nfGtmItem || input.getAttribute('data-nf-gtm-item');

        return raw ? this._parseItem(raw) : null;
    }

    _itemFromForm(form) {
        const box = form.closest('.product-box, [data-product-information]');
        const fromMarker = this._itemFromMarker(form, box);
        if (fromMarker) {
            return fromMarker;
        }

        const fromBox = this._itemFromProductInformation(box);
        if (fromBox) {
            return fromBox;
        }

        if (!box) {
            const fromViewItem = this._itemFromDataLayer('view_item');
            if (fromViewItem) {
                return fromViewItem;
            }
        }

        return this._itemFromDetailPage(form);
    }

    _itemFromBox(box) {
        if (!box) {
            return null;
        }

        const fromMarker = this._itemFromMarker(null, box);
        if (fromMarker) {
            return fromMarker;
        }

        return this._itemFromProductInformation(box);
    }

    _itemFromMarker(form, box) {
        const input = (form ? form.querySelector('.js-nf-gtm-track-item') : null)
            || (box ? box.querySelector('.js-nf-gtm-track-item') : null);
        if (!input || !input.dataset.nfGtmItem) {
            return null;
        }

        return this._parseItem(input.dataset.nfGtmItem);
    }

    _itemFromProductInformation(box) {
        if (!box || !box.dataset.productInformation) {
            return null;
        }

        let info;
        try {
            info = JSON.parse(box.dataset.productInformation);
        } catch (e) {
            return null;
        }

        if (!info || typeof info !== 'object') {
            return null;
        }

        const itemId = String(info.sku || info.id || '').trim();
        const itemName = String(info.name || '').trim();
        if (itemId === '' && itemName === '') {
            return null;
        }

        const item = {
            item_id: itemId || itemName,
            item_name: itemName || itemId,
            price: typeof info.price === 'number' ? info.price : (parseFloat(info.price) || 0),
            quantity: 1,
        };
        if (info.brand) {
            item.item_brand = String(info.brand);
        }

        return item;
    }

    _itemFromDataLayer(eventName) {
        const dataLayer = window.dataLayer || [];
        for (let i = dataLayer.length - 1; i >= 0; i--) {
            const entry = dataLayer[i];
            const item = entry && entry.event === eventName && entry.ecommerce && Array.isArray(entry.ecommerce.items)
                ? entry.ecommerce.items[0]
                : null;
            if (item && typeof item === 'object') {
                return { ...item };
            }
        }

        return null;
    }

    _itemFromDetailPage(form) {
        const nameInput = form.querySelector('input[name="product-name"]');
        const nameEl = document.querySelector('h1.product-detail-name, .product-detail-name');
        const skuEl = document.querySelector('[itemprop="sku"], .product-detail-ordernumber');
        const priceEl = document.querySelector('.product-detail-price');
        const itemName = (nameInput && nameInput.value.trim())
            || (nameEl ? nameEl.innerText.trim() : '');
        let itemId = '';
        if (skuEl) {
            itemId = (skuEl.getAttribute('content') || skuEl.innerText || '').trim();
            itemId = itemId.replace(/^.*?:\s*/, '');
        }
        if (itemId === '') {
            const referenced = form.querySelector('input[name^="lineItems"][name$="[referencedId]"]');
            itemId = referenced && referenced.value ? referenced.value.trim() : '';
        }
        if (itemName === '' && itemId === '') {
            return null;
        }

        return {
            item_id: itemId || itemName,
            item_name: itemName || itemId,
            price: this._parseDisplayedPrice(priceEl ? priceEl.innerText : ''),
            quantity: 1,
        };
    }

    _parseDisplayedPrice(text) {
        if (!text) {
            return 0;
        }

        const normalized = text.replace(/[^\d,.\-]/g, '').replace(/\.(?=.*[,.])/g, '').replace(',', '.');

        return parseFloat(normalized) || 0;
    }

    _setListIndex(element, item) {
        if (!element || item.index) {
            return;
        }

        const box = element.closest
            ? (element.matches('.product-box, [data-product-information]')
                ? element
                : element.closest('.product-box, [data-product-information]'))
            : null;
        if (!box) {
            return;
        }

        const listing = box.closest('.cms-element-product-listing, .cms-element-product-slider') || box.parentElement;
        if (!listing) {
            return;
        }

        const boxes = Array.from(listing.querySelectorAll('.product-box, [data-product-information]'));
        const index = boxes.indexOf(box);
        if (index >= 0) {
            item.index = index + 1;
        }
    }

    _pushEcommerce(eventName, value, items) {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ ecommerce: null });
        window.dataLayer.push(this._ecommercePayload(eventName, value, items));
    }

    _ecommercePayload(eventName, value, items) {
        return {
            event: eventName,
            ecommerce: {
                currency: document.documentElement.dataset.nfCurrency || 'EUR',
                value: parseFloat((Number(value) || 0).toFixed(2)),
                items: items,
            },
        };
    }

    _parseItem(raw) {
        try {
            return JSON.parse(raw);
        } catch (e) {
            console.error('GTM: item parsing error', e);
            return null;
        }
    }

    _flag(name) {
        const configEl = document.getElementById('nf-gtm-config');
        if (!configEl) {
            return false;
        }

        return configEl.getAttribute(`data-${name}-active`) === '1';
    }

    _initWishlistTracking() {
        const wishlistBasketElement = document.querySelector('#wishlist-basket');
        if (!wishlistBasketElement) {
            return;
        }

        const wishlistStorage = window.PluginManager.getPluginInstanceFromElement(wishlistBasketElement, 'WishlistStorage');
        if (!wishlistStorage || !wishlistStorage.$emitter) {
            return;
        }

        wishlistStorage.$emitter.subscribe('Wishlist/onProductAdded', (data) => {
            if (data && data.detail.productId) {
                this._trackWishlistAction(data.detail.productId);
            }
        });
    }

    _trackWishlistAction(productId) {
        try {
            const wishlistBtn = document.querySelector(`.js-nf-gtm-wishlist-btn[data-nf-gtm-id="${productId}"]`);
            const productBox = wishlistBtn ? wishlistBtn.closest('.product-box, [data-product-information]') : null;
            const marker = productBox ? productBox.querySelector('.js-nf-gtm-track-item') : null;
            const parsed = marker && marker.dataset.nfGtmItem ? this._parseItem(marker.dataset.nfGtmItem) : null;

            if (parsed) {
                parsed.quantity = 1;
                const price = parseFloat(parsed.price) || 0;
                this._pushEcommerce('add_to_wishlist', price, [parsed]);
                this._log('Add to wishlist push notification sent successfully', parsed);
                return;
            }
            let itemName = productId;
            let productNumber = wishlistBtn ? wishlistBtn.dataset.nfGtmSku || productId : productId;
            let price = 0;

            if (wishlistBtn) {
                const productBox = wishlistBtn.closest('.product-box');
                const listingName = productBox ? productBox.querySelector('.product-name') : null;
                const pdpH1 = document.querySelector('.product-detail-name');

                if (pdpH1 && wishlistBtn.closest('.is-ctl-product')) {
                    itemName = pdpH1.innerText.trim();
                    if (!productNumber) {
                        const skuEl = document.querySelector('[itemprop="sku"]');
                        productNumber = skuEl ? skuEl.innerText.trim() : '';
                    }
                } else if (listingName) {
                    itemName = listingName.innerText.trim();
                }

                const priceEl = productBox ? productBox.querySelector('.product-price') : document.querySelector('.product-detail-price');
                if (priceEl) {
                    const priceText = priceEl.innerText.replace(/[^\d.,]/g, '').replace(',', '.');
                    price = parseFloat(priceText) || 0;
                }
            }

            const wishlistData = {
                item_id: productNumber,
                item_name: itemName,
                price: price,
                quantity: 1,
            };

            this._pushEcommerce('add_to_wishlist', price, [wishlistData]);
            this._log('Add to wishlist push notification sent successfully', wishlistData);
        } catch (e) {
            console.error('GTM: wishlist tracking error', e);
        }
    }

    _log(message, data = null) {
        const configEl = document.getElementById('nf-gtm-config');
        const isDebugEnabled = configEl ? configEl.getAttribute('data-debug') === '1' : false;

        if (!isDebugEnabled) {
            return;
        }

        if (data) {
            console.log(`[GTM DEBUG] ${message}`, data);
            return;
        }

        console.log(`[GTM DEBUG] ${message}`);
    }
}
