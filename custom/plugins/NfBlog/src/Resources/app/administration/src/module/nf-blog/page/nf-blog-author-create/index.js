/**
 * Create page – extends nf-blog-author-detail and only replaces the data loading.
 */
export default {
    computed: {
        isCreateMode() {
            return true;
        },
    },

    methods: {
        createdComponent() {
            Shopware.Store.get('context').resetLanguageToDefault();

            this.loadCustomFieldSets();

            this.author = this.authorRepository.create(Shopware.Context.api);
        },

        onChangeLanguage() {
            // no persisted entity yet – nothing to reload
        },
    },
};
