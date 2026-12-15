/**
 * Create page – extends nf-blog-category-detail and only replaces the data loading.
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

            const category = this.categoryRepository.create(Shopware.Context.api);
            category.position = 0;
            category.onlyLoggedIn = false;
            category.inFeed = true;

            this.category = category;
        },

        onChangeLanguage() {
            // no persisted entity yet – nothing to reload
        },
    },
};
