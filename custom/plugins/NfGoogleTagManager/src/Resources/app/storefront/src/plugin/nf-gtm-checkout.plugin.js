import Plugin from 'src/plugin-system/plugin.class';

export default class NfGtmCheckoutPlugin extends Plugin {
    init() {
        this._checkoutItems = JSON.parse(this.el.dataset.nfCheckoutItems || '[]');
        this._checkoutValue = parseFloat(this.el.dataset.nfCheckoutValue || 0);
        this._currency = document.documentElement.dataset.nfCurrency || 'EUR';

        this._maybeBeginCheckout();
        this._registerEvents();
    }

    _maybeBeginCheckout() {
        if (this.el.dataset.nfBeginCheckout !== '1') {
            return;
        }

        const token = this.el.dataset.nfCartToken || '';
        if (token === '') {
            return;
        }

        const key = `nf_gtm_begin_checkout_${token}`;
        try {
            if (window.sessionStorage.getItem(key) === '1') {
                return;
            }
            window.sessionStorage.setItem(key, '1');
        } catch (e) {
            if (this.el.dataset.nfGtmBeginSent === '1') {
                return;
            }
            this.el.dataset.nfGtmBeginSent = '1';
        }

        this._pushToDataLayer('begin_checkout', {});
    }

    _registerEvents() {
        if (this.el.dataset.nfCheckoutSteps !== '1') {
            return;
        }

        const shippingForm = document.getElementById('changeShippingForm');
        if (shippingForm) {
            shippingForm.addEventListener('submit', this._onShippingSubmit.bind(this), true);
        }

        const paymentForm = document.getElementById('changePaymentForm');
        if (paymentForm) {
            paymentForm.addEventListener('submit', this._onPaymentSubmit.bind(this), true);
        }
    }

    _onShippingSubmit(event) {
        this._onCheckoutStepSubmit(event, 'add_shipping_info', {
            shipping_tier: this._checkedLabel('changeShippingForm'),
        }, 'nfGtmShippingSent');
    }

    _onPaymentSubmit(event) {
        this._onCheckoutStepSubmit(event, 'add_payment_info', {
            payment_type: this._checkedLabel('changePaymentForm'),
        }, 'nfGtmPaymentSent');
    }

    _onCheckoutStepSubmit(event, eventName, additionalParams, sentFlag) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset[sentFlag] === '1') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        form.dataset[sentFlag] = '1';

        this._pushToDataLayer(eventName, additionalParams, () => {
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
                return;
            }
            form.submit();
        });
    }

    _checkedLabel(formId) {
        const form = document.getElementById(formId);
        const radio = form ? form.querySelector('input[type="radio"]:checked') : null;
        if (!radio) {
            return 'Unknown';
        }

        const group = radio.closest('.form-check');
        const labelEl = group ? group.querySelector('.form-check-label') : null;

        return labelEl ? labelEl.innerText.trim() : 'Unknown';
    }

    _pushToDataLayer(eventName, additionalParams, done) {
        const payload = {
            event: eventName,
            ecommerce: {
                currency: this._currency,
                value: this._checkoutValue,
                items: this._checkoutItems,
                ...additionalParams,
            },
        };

        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ ecommerce: null });

        if (typeof done === 'function') {
            let finished = false;
            const finish = () => {
                if (finished) {
                    return;
                }
                finished = true;
                done();
            };

            if (window.google_tag_manager) {
                payload.eventCallback = finish;
                payload.eventTimeout = 1000;
                window.setTimeout(finish, 1200);
            } else {
                window.setTimeout(finish, 0);
            }
        }

        window.dataLayer.push(payload);
        this._log(`Event ${eventName} successfully sent`, additionalParams);
    }

    _log(message, data = null) {
        const configEl = document.getElementById('nf-gtm-config');
        const isDebugEnabled = configEl ? configEl.getAttribute('data-debug') === '1' : false;

        if (isDebugEnabled) {
            if (data) {
                console.log(`[GTM DEBUG] ${message}`, data);
            } else {
                console.log(`[GTM DEBUG] ${message}`);
            }
        }
    }
}
