import template from './nf-blog-navigation-tabs.html.twig';
import './nf-blog-navigation-tabs.scss';

/**
 * Tab bar shown on top of the list pages (posts, categories, authors) and the migration.
 */
export default {
    template,

    inject: ['acl'],

    props: {
        active: {
            type: String,
            required: true,
        },
    },

    computed: {
        tabItems() {
            const items = [
                { name: 'post', label: this.$tc('nf-blog.general.tabPosts') },
                { name: 'category', label: this.$tc('nf-blog.general.tabCategories') },
                { name: 'author', label: this.$tc('nf-blog.general.tabAuthors') },
            ];

            // importing creates posts, categories and authors
            if (this.acl.can('nf_blog.creator')) {
                items.push({ name: 'migration', label: this.$tc('nf-blog.general.tabMigration') });
            }

            return items;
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
