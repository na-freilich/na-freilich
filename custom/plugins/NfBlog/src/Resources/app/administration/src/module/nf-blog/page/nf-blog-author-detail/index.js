import template from './nf-blog-author-detail.html.twig';
import './nf-blog-author-detail.scss';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;
const { mapPropertyErrors } = Shopware.Component.getComponentHelper();

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('placeholder'),
        Mixin.getByName('notification'),
        Mixin.getByName('discard-detail-page-changes')('author'),
    ],

    shortcuts: {
        'SYSTEMKEY+S': 'onSave',
        ESCAPE: 'onCancel',
    },

    props: {
        authorId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            author: null,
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
            return this.placeholder(this.author, 'name');
        },

        isCreateMode() {
            return !this.authorId;
        },

        isAuthorLoading() {
            return this.isLoading || this.author === null;
        },

        canEdit() {
            return this.isCreateMode ? this.acl.can('nf_blog.creator') : this.acl.can('nf_blog.editor');
        },

        authorRepository() {
            return this.repositoryFactory.create('nf_blog_author');
        },

        customFieldSetRepository() {
            return this.repositoryFactory.create('custom_field_set');
        },

        customFieldSetCriteria() {
            const criteria = new Criteria(1, null);
            criteria.addFilter(Criteria.equals('relations.entityName', 'nf_blog_author'));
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

        ...mapPropertyErrors('author', ['name']),
    },

    watch: {
        authorId() {
            this.createdComponent();
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.loadCustomFieldSets();

            if (this.authorId) {
                this.loadAuthor();
            }
        },

        async loadAuthor() {
            this.isLoading = true;

            try {
                this.author = await this.authorRepository.get(this.authorId);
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
            return this.authorRepository.hasChanges(this.author);
        },

        saveOnLanguageChange() {
            return this.onSave();
        },

        onChangeLanguage() {
            this.loadAuthor();
        },

        uploadTag() {
            return `nf-blog-author-avatar--${this.author.id}`;
        },

        async onSave() {
            if (!this.canEdit) {
                return Promise.resolve();
            }

            this.isLoading = true;
            this.isSaveSuccessful = false;

            try {
                await this.authorRepository.save(this.author);
                this.isSaveSuccessful = true;

                if (this.isCreateMode) {
                    this.$router.push({ name: 'nf.blog.author.detail', params: { id: this.author.id } });
                    return Promise.resolve();
                }

                await this.loadAuthor();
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
            this.$router.push({ name: 'nf.blog.author.list' });
        },
    },
};
