import template from './sw-cms-el-nf-blog-listing.html.twig';
import './sw-cms-el-nf-blog-listing.scss';

const { Mixin } = Shopware;

/**
 * Editor placeholder: shows mock cards that follow the chosen layout options.
 */
export default {
    template,

    mixins: [
        Mixin.getByName('cms-element'),
    ],

    computed: {
        config() {
            return this.element?.config ?? {};
        },

        layout() {
            return this.config.layout?.value ?? 'grid';
        },

        columns() {
            const columns = Number(this.config.columns?.value) || 3;

            return this.layout === 'list' ? 1 : columns;
        },

        mockCount() {
            if (this.layout === 'list') {
                return 3;
            }

            const limit = Number(this.config.limit?.value) || 0;
            const max = this.layout === 'slider' ? this.columns : this.columns * 2;

            return limit > 0 ? Math.min(limit, max) : max;
        },

        hasFilters() {
            return !!(this.config.filterCategories?.value
                || this.config.filterTags?.value
                || this.config.filterAuthors?.value);
        },

        showImage() {
            return this.config.imageDisplay?.value !== 'none';
        },

        headingTag() {
            const level = this.config.headingLevel?.value;

            return /^h[1-6]$/.test(level) ? level : 'h3';
        },

        gridStyle() {
            return { gridTemplateColumns: `repeat(${this.columns}, minmax(0, 1fr))` };
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.initElementConfig('nf-blog-listing');
        },
    },
};
