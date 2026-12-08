import template from './sw-cms-el-order-survey.html.twig';
import './sw-cms-el-order-survey.scss';

Shopware.Component.register('sw-cms-el-order-survey', {
    template,

    mixins: ['cms-element'],

    created() {
        this.createdComponent();
    },

    computed: {
        questions() {
            const questions = this.element?.config?.questions?.value;
            return Array.isArray(questions) ? questions : [];
        },
    },

    methods: {
        createdComponent() {
            this.initElementConfig('order-survey');
        },
    },
});
