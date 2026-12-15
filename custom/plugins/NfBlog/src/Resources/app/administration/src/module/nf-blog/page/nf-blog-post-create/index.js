/**
 * Create page – extends nf-blog-post-detail and only replaces the data loading.
 */
export default {
    computed: {
        isCreateMode() {
            return true;
        },
    },

    methods: {
        createdComponent() {
            // New entities are always created in the system default language.
            Shopware.Store.get('context').resetLanguageToDefault();

            this.loadCustomFieldSets();

            const post = this.postRepository.create(Shopware.Context.api);
            post.active = true;
            post.sticky = false;
            post.noIndex = false;
            post.publishedAt = new Date().toISOString();
            post.productAssignmentType = 'manual';

            this.post = post;
            this.slugFollowsTitle = true;
        },

        onChangeLanguage() {
            // no persisted entity yet – nothing to reload
        },
    },
};
