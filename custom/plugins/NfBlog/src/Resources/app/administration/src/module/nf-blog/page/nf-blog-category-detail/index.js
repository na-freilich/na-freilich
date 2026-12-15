import template from './nf-blog-category-detail.html.twig';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;
const { mapPropertyErrors } = Shopware.Component.getComponentHelper();

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('placeholder'),
        Mixin.getByName('notification'),
        Mixin.getByName('discard-detail-page-changes')('category'),
    ],

    shortcuts: {
        'SYSTEMKEY+S': 'onSave',
        ESCAPE: 'onCancel',
    },

    props: {
        categoryId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            category: null,
            customFieldSets: [],
            isLoading: false,
            isSaveSuccessful: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.identifier),
        };
    },

    computed: {
        identifier() {
            return this.placeholder(this.category, 'name');
        },

        isCreateMode() {
            return !this.categoryId;
        },

        isCategoryLoading() {
            return this.isLoading || this.category === null;
        },

        canEdit() {
            return this.isCreateMode ? this.acl.can('nf_blog.creator') : this.acl.can('nf_blog.editor');
        },

        categoryRepository() {
            return this.repositoryFactory.create('nf_blog_category');
        },

        customFieldSetRepository() {
            return this.repositoryFactory.create('custom_field_set');
        },

        customFieldSetCriteria() {
            const criteria = new Criteria(1, null);
            criteria.addFilter(Criteria.equals('relations.entityName', 'nf_blog_category'));
            criteria.getAssociation('customFields').addSorting(Criteria.sort('config.customFieldPosition', 'ASC', true));

            return criteria;
        },

        tooltipSave() {
            if (this.canEdit) {
                return {
                    message: `${this.$device.getSystemKey()} + S`,
                    appearance: 'light',
                };
            }

            return {
                showDelay: 300,
                message: this.$tc('sw-privileges.tooltip.warning'),
                showOnDisabledElements: true,
            };
        },

        tooltipCancel() {
            return {
                message: 'ESC',
                appearance: 'light',
            };
        },

        ...mapPropertyErrors('category', ['name']),
    },

    watch: {
        categoryId() {
            this.createdComponent();
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.loadCustomFieldSets();

            if (this.categoryId) {
                this.loadCategory();
            }
        },

        async loadCategory() {
            this.isLoading = true;

            try {
                this.category = await this.categoryRepository.get(this.categoryId);
            } catch {
                this.createNotificationError({
                    message: this.$tc('global.notification.notificationLoadingDataErrorMessage'),
                });
            } finally {
                this.isLoading = false;
            }
        },

        async loadCustomFieldSets() {
            try {
                this.customFieldSets = await this.customFieldSetRepository.search(this.customFieldSetCriteria);
            } catch {
                this.customFieldSets = [];
            }
        },

        abortOnLanguageChange() {
            return this.categoryRepository.hasChanges(this.category);
        },

        saveOnLanguageChange() {
            return this.onSave();
        },

        onChangeLanguage() {
            this.loadCategory();
        },

        async onSave() {
            if (!this.canEdit) {
                return Promise.resolve();
            }

            this.isLoading = true;
            this.isSaveSuccessful = false;

            try {
                await this.categoryRepository.save(this.category);
                this.isSaveSuccessful = true;

                if (this.isCreateMode) {
                    this.$router.push({ name: 'nf.blog.category.detail', params: { id: this.category.id } });
                    return Promise.resolve();
                }

                await this.loadCategory();
            } catch (error) {
                this.createNotificationError({
                    message: this.$tc('global.notification.notificationSaveErrorMessageRequiredFieldsInvalid'),
                });

                return Promise.reject(error);
            } finally {
                this.isLoading = false;
            }

            return Promise.resolve();
        },

        onCancel() {
            this.$router.push({ name: 'nf.blog.category.list' });
        },
    },
};
