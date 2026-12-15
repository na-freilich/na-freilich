import template from './nf-blog-navigation-tabs.html.twig';
import './nf-blog-navigation-tabs.scss';

/**
 * Tab bar shown on top of the three list pages (posts, categories, authors).
 */
export default {
    template,

    props: {
        active: {
            type: String,
            required: true,
        },
    },

    computed: {
        tabItems() {
            return [
                { name: 'post', label: this.$tc('nf-blog.general.tabPosts') },
                { name: 'category', label: this.$tc('nf-blog.general.tabCategories') },
                { name: 'author', label: this.$tc('nf-blog.general.tabAuthors') },
            ];
        },
    },

    methods: {
        onTabChange(name) {
            if (name === this.active) {
                return;
            }

            this.$router.push({ name: `nf.blog.${name}.list` });
        },
    },
};
