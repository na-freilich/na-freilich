import template from './sw-cms-el-config-nf-blog-post-part.html.twig';
import './sw-cms-el-config-nf-blog-post-part.scss';

const { Mixin } = Shopware;

const SNIPPET = 'sw-cms.elements.nf-blog-post-part.config';

const PARTS = [
    'title',
    'teaser',
    'image',
    'meta',
    'content',
    'extraContent',
    'sections',
    'gallery',
    'products',
    'author',
    'tags',
    'share',
    'related',
];

/** Parts that render a heading and therefore use `headingLevel`. */
const PARTS_WITH_HEADING = ['title', 'sections', 'gallery', 'products', 'author', 'related'];

export default {
    template,

    emits: ['element-update'],

    mixins: [
        Mixin.getByName('cms-element'),
    ],

    computed: {
        part() {
            return this.element.config.part.value;
        },

        showHeadingLevel() {
            return PARTS_WITH_HEADING.includes(this.part);
        },

        headingLevelHelpText() {
            return this.part === 'title'
                ? this.$tc(`${SNIPPET}.helpTextHeadingLevelTitle`)
                : this.$tc(`${SNIPPET}.helpTextHeadingLevelSection`);
        },

        partOptions() {
            return this.options('part', PARTS);
        },

        headingLevelOptions() {
            return ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].map((value) => ({ value, label: value.toUpperCase() }));
        },

        imageSourceOptions() {
            return this.options('imageSource', ['cover', 'teaser']);
        },

        imageDisplayOptions() {
            return this.options('imageDisplay', ['cover', 'contain', 'natural']);
        },

        productBoxLayoutOptions() {
            return this.options('productBoxLayout', ['standard', 'image', 'minimal']);
        },

        productDisplayModeOptions() {
            return this.options('productDisplayMode', ['standard', 'cover', 'contain']);
        },

        galleryColumnOptions() {
            return [2, 3, 4, 5, 6].map((value) => ({
                value,
                label: this.$tc(`${SNIPPET}.galleryColumnsValue`, 0, { count: value }),
            }));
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
            this.initElementConfig('nf-blog-post-part');
        },

        options(key, values) {
            return values.map((value) => ({
                value,
                label: this.$tc(`${SNIPPET}.${key}Options.${value}`),
            }));
        },
    },
};
