import template from './sw-cms-el-config-nf-blog-listing.html.twig';
import './sw-cms-el-config-nf-blog-listing.scss';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

const SNIPPET = 'sw-cms.elements.nf-blog-listing.config';

export default {
    template,

    inject: ['repositoryFactory'],

    emits: ['element-update'],

    mixins: [
        Mixin.getByName('cms-element'),
    ],

    computed: {
        tagRepository() {
            return this.repositoryFactory.create('tag');
        },

        postRepository() {
            return this.repositoryFactory.create('nf_blog_post');
        },

        postCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addSorting(Criteria.sort('publishedAt', 'DESC'));

            return criteria;
        },

        isCustomLayout() {
            return this.element.config.layout.value === 'custom';
        },

        layoutOptions() {
            return this.options('layout', ['grid', 'news', 'magazine', 'list', 'slider', 'custom']);
        },

        columnOptions() {
            return [2, 3, 4].map((value) => ({
                value,
                label: this.$tc(`${SNIPPET}.columnsValue`, 0, { count: value }),
            }));
        },

        sortingOptions() {
            return this.options('sorting', ['newest', 'oldest', 'title']);
        },

        imageDisplayOptions() {
            return this.options('imageDisplay', ['cover', 'contain', 'none']);
        },

        headingLevelOptions() {
            return ['h2', 'h3', 'h4', 'h5', 'h6'].map((value) => ({ value, label: value.toUpperCase() }));
        },
    },

    watch: {
        'element.config': {
            deep: true,
            handler() {
                this.$emit('element-update', this.element);
            },
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.initElementConfig('nf-blog-listing');
        },

        options(key, values) {
            return values.map((value) => ({
                value,
                label: this.$tc(`${SNIPPET}.${key}Options.${value}`),
            }));
        },

        idsValue(key) {
            return Array.isArray(this.element.config[key].value) ? this.element.config[key].value : [];
        },

        onIdsChange(key, ids) {
            this.element.config[key].value = ids?.length ? ids : null;
        },
    },
};
