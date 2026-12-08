import Plugin from 'src/plugin-system/plugin.class';
import HttpClient from 'src/service/http-client.service';

export default class PostPurchaseSurveyPlugin extends Plugin {
    static options = {
        submitUrl: '',
        formSelector: '.js-post-purchase-survey-form',
        successSelector: '.js-survey-success',
        errorSelector: '.js-survey-error',
        submitSelector: '.js-survey-submit',
    };

    init() {
        this._form = this.el.querySelector(this.options.formSelector);
        if (!this._form) {
            return;
        }

        this._client = new HttpClient();
        this._form.addEventListener('submit', this._onSubmit.bind(this));
    }

    _onSubmit(event) {
        event.preventDefault();

        const submitButton = this.el.querySelector(this.options.submitSelector);
        if (submitButton) {
            submitButton.disabled = true;
        }

        this._client.post(
            this.options.submitUrl || this._form.getAttribute('action'),
            new FormData(this._form),
            (response) => this._onResponse(response, submitButton),
        );
    }

    _onResponse(response, submitButton) {
        let data = {};
        try {
            data = JSON.parse(response);
        } catch (e) {
            data = {};
        }

        if (data.success) {
            this._form.classList.add('d-none');
            const success = this.el.querySelector(this.options.successSelector);
            if (success) {
                success.classList.remove('d-none');
            }
            return;
        }

        if (submitButton) {
            submitButton.disabled = false;
        }

        const error = this.el.querySelector(this.options.errorSelector);
        if (!error) {
            return;
        }
        error.classList.remove('d-none');
        error.textContent = this._errorText(data.message);
    }

    _errorText(message) {
        if (message === 'duplicate') {
            return this._form.dataset.duplicateMessage || '';
        }

        return this._form.dataset.errorMessage || '';
    }
}
