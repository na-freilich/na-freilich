import template from './sw-cms-el-nf-blog-post-part.html.twig';
import './sw-cms-el-nf-blog-post-part.scss';

const { Mixin } = Shopware;

/**
 * Editor placeholder: shows a representative mock of the selected part.
 * In the editor there is no post (element.data.post is null), so everything is mocked.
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

        part() {
            return this.config.part?.value ?? 'title';
        },

        partLabel() {
            return this.$tc(`sw-cms.elements.nf-blog-post-part.config.partOptions.${this.part}`);
        },

        headingTag() {
            const level = this.config.headingLevel?.value;

            return /^h[1-6]$/.test(level) ? level : 'h1';
        },

        imageStyle() {
            const minHeight = Number(this.config.imageMinHeight?.value) || 0;

            return { minHeight: `${Math.min(Math.max(minHeight, 80), 480)}px` };
        },

        galleryStyle() {
            const columns = Number(this.config.galleryColumns?.value) || 4;

            return { gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` };
        },

        productStyle() {
            const minWidth = Number(this.config.productMinWidth?.value) || 260;

            return { gridTemplateColumns: `repeat(auto-fill, minmax(${Math.min(minWidth, 400)}px, 1fr))` };
        },

        metaItems() {
            const items = [
                ['metaShowDate', 'metaDate'],
                ['metaShowAuthor', 'metaAuthor'],
                ['metaShowCategories', 'metaCategories'],
                ['metaShowTags', 'metaTags'],
                ['metaShowReadingTime', 'metaReadingTime'],
            ];

            return items
                .filter(([key]) => this.config[key]?.value)
                .map(([, snippet]) => this.$tc(`sw-cms.elements.nf-blog-post-part.preview.${snippet}`));
        },

        relatedCount() {
            return Math.min(Math.max(Number(this.config.relatedLimit?.value) || 3, 1), 4);
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.initElementConfig('nf-blog-post-part');
        },
    },
};
