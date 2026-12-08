import template from './sw-cms-el-config-order-survey.html.twig';
import './sw-cms-el-config-order-survey.scss';

Shopware.Component.register('sw-cms-el-config-order-survey', {
    template,

    mixins: ['cms-element'],

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.initElementConfig('order-survey');
            this.ensureDefaults();
        },

        defaultQuestions() {
            return [
                { id: Shopware.Utils.createId(), text: this.$tc('sw-cms.elements.order-survey.question1'), placeholder: '' },
                { id: Shopware.Utils.createId(), text: this.$tc('sw-cms.elements.order-survey.question2'), placeholder: '' },
                { id: Shopware.Utils.createId(), text: this.$tc('sw-cms.elements.order-survey.question3'), placeholder: '' },
            ];
        },

        ensureDefaults() {
            if (this.element?.config?.title && !this.element.config.title.value) {
                this.element.config.title.value = this.$tc('sw-cms.elements.order-survey.titleDefault');
            }
            if (this.element?.config?.description && !this.element.config.description.value) {
                this.element.config.description.value = this.$tc('sw-cms.elements.order-survey.descriptionDefault');
            }
            if (this.element?.config?.buttonText && !this.element.config.buttonText.value) {
                this.element.config.buttonText.value = this.$tc('sw-cms.elements.order-survey.buttonDefault');
            }
            if (this.element?.config?.successText && !this.element.config.successText.value) {
                this.element.config.successText.value = this.$tc('sw-cms.elements.order-survey.successDefault');
            }
            if (!Array.isArray(this.element.config.questions.value)) {
                this.element.config.questions.value = this.defaultQuestions();
            }
        },

        addQuestion() {
            if (!Array.isArray(this.element.config.questions.value)) {
                this.element.config.questions.value = [];
            }
            this.element.config.questions.value.push({
                id: Shopware.Utils.createId(),
                text: '',
                placeholder: '',
            });
        },

        removeQuestion(index) {
            this.element.config.questions.value.splice(index, 1);
        },

        moveQuestion(index, offset) {
            const questions = this.element.config.questions.value;
            const target = index + offset;
            if (target < 0 || target >= questions.length) {
                return;
            }
            const [item] = questions.splice(index, 1);
            questions.splice(target, 0, item);
        },
    },
});
