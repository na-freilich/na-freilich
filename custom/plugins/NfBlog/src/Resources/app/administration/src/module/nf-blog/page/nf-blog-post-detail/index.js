import template from './nf-blog-post-detail.html.twig';
import './nf-blog-post-detail.scss';
import slugify from '../../service/slugify';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;
const { mapPropertyErrors } = Shopware.Component.getComponentHelper();

const META_TITLE_RECOMMENDED = 60;
const META_DESCRIPTION_RECOMMENDED = 160;

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('placeholder'),
        Mixin.getByName('notification'),
        Mixin.getByName('discard-detail-page-changes')('post'),
    ],

    shortcuts: {
        'SYSTEMKEY+S': 'onSave',
        ESCAPE: 'onCancel',
    },

    props: {
        postId: {
            type: String,
            required: false,
            default: null,
        },
    },

    data() {
        return {
            post: null,
            customFieldSets: [],
            isLoading: false,
            isSaveSuccessful: false,
            activeTab: 'general',
            // true while the slug should follow the title automatically
            slugFollowsTitle: false,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(this.identifier),
        };
    },

    computed: {
        identifier() {
            return this.placeholder(this.post, 'title');
        },

        isCreateMode() {
            return !this.postId;
        },

        isPostLoading() {
            return this.isLoading || this.post === null;
        },

        canEdit() {
            return this.isCreateMode ? this.acl.can('nf_blog.creator') : this.acl.can('nf_blog.editor');
        },

        postRepository() {
            return this.repositoryFactory.create('nf_blog_post');
        },

        customFieldSetRepository() {
            return this.repositoryFactory.create('custom_field_set');
        },

        postCriteria() {
            const criteria = new Criteria(1, 1);

            criteria.addAssociation('cover');
            criteria.addAssociation('teaserMedia');
            criteria.addAssociation('categories');
            criteria.addAssociation('tags');
            criteria.addAssociation('author');
            criteria.addAssociation('mainCategory');
            criteria.addAssociation('productStream');
            criteria.getAssociation('products').addAssociation('options.group');

            criteria.getAssociation('sections')
                .addSorting(Criteria.sort('position', 'ASC'))
                .addAssociation('media');

            criteria.getAssociation('gallery')
                .addSorting(Criteria.sort('position', 'ASC'))
                .addAssociation('media');

            return criteria;
        },

        customFieldSetCriteria() {
            const criteria = new Criteria(1, null);
            criteria.addFilter(Criteria.equals('relations.entityName', 'nf_blog_post'));
            criteria.getAssociation('customFields').addSorting(Criteria.sort('config.customFieldPosition', 'ASC', true));

            return criteria;
        },

        inheritanceContext() {
            return { ...Shopware.Context.api, inheritance: true };
        },

        productCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addAssociation('options.group');

            return criteria;
        },

        tabItems() {
            const items = [
                { name: 'general', label: this.$tc('nf-blog.post.detail.tabGeneral') },
                { name: 'sections', label: this.$tc('nf-blog.post.detail.tabSections') },
                { name: 'gallery', label: this.$tc('nf-blog.post.detail.tabGallery') },
                { name: 'products', label: this.$tc('nf-blog.post.detail.tabProducts') },
                { name: 'extra', label: this.$tc('nf-blog.post.detail.tabExtraContent') },
                { name: 'seo', label: this.$tc('nf-blog.post.detail.tabSeo') },
            ];

            if (this.customFieldSets.length > 0) {
                items.push({ name: 'customFields', label: this.$tc('nf-blog.post.detail.tabCustomFields') });
            }

            return items;
        },

        productAssignmentOptions() {
            return [
                { value: 'manual', label: this.$tc('nf-blog.post.detail.productAssignmentManual') },
                { value: 'stream', label: this.$tc('nf-blog.post.detail.productAssignmentStream') },
            ];
        },

        seoUrlTemplate() {
            return 'blog/{{ post.translated.slug }}';
        },

        coverUploadTag() {
            return `nf-blog-post-cover--${this.post.id}`;
        },

        teaserUploadTag() {
            return `nf-blog-post-teaser--${this.post.id}`;
        },

        metaTitleCounter() {
            return this.$tc('nf-blog.post.detail.charCounter', 0, {
                count: (this.post?.metaTitle || '').length,
                max: META_TITLE_RECOMMENDED,
            });
        },

        metaDescriptionCounter() {
            return this.$tc('nf-blog.post.detail.charCounter', 0, {
                count: (this.post?.metaDescription || '').length,
                max: META_DESCRIPTION_RECOMMENDED,
            });
        },

        isMetaTitleTooLong() {
            return (this.post?.metaTitle || '').length > META_TITLE_RECOMMENDED;
        },

        isMetaDescriptionTooLong() {
            return (this.post?.metaDescription || '').length > META_DESCRIPTION_RECOMMENDED;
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

        ...mapPropertyErrors('post', ['title', 'slug']),
    },

    watch: {
        postId() {
            this.createdComponent();
        },
    },

    created() {
        this.createdComponent();
    },

    methods: {
        createdComponent() {
            this.loadCustomFieldSets();

            if (this.postId) {
                this.loadPost();
            }
        },

        async loadPost() {
            this.isLoading = true;

            try {
                this.post = await this.postRepository.get(this.postId, this.inheritanceContext, this.postCriteria);
                this.slugFollowsTitle = !this.post?.slug;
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

        onTabChange(name) {
            this.activeTab = name;
        },

        onTitleInput(value) {
            this.post.title = value;

            if (this.slugFollowsTitle) {
                this.post.slug = slugify(value);
            }
        },

        onSlugInput(value) {
            this.post.slug = value;
            // an emptied slug starts following the title again
            this.slugFollowsTitle = !value;
        },

        onSlugBlur() {
            if (this.post.slug) {
                this.post.slug = slugify(this.post.slug);
            } else if (this.post.title) {
                this.post.slug = slugify(this.post.title);
            }
        },

        onCategoriesChange(collection) {
            this.post.categories = collection;
        },

        onTagsChange(collection) {
            this.post.tags = collection;
        },

        onProductsChange(collection) {
            this.post.products = collection;
        },

        abortOnLanguageChange() {
            return this.postRepository.hasChanges(this.post);
        },

        saveOnLanguageChange() {
            return this.onSave();
        },

        onChangeLanguage() {
            this.loadPost();
        },

        validate() {
            const { visibleFrom, visibleUntil } = this.post;

            if (visibleFrom && visibleUntil && new Date(visibleUntil) < new Date(visibleFrom)) {
                this.createNotificationError({
                    message: this.$tc('nf-blog.post.detail.errorVisibilityRange'),
                });

                return false;
            }

            if (!this.post.slug && this.post.title) {
                this.post.slug = slugify(this.post.title);
            }

            return true;
        },

        async onSave() {
            if (!this.canEdit || !this.validate()) {
                return Promise.resolve();
            }

            this.isLoading = true;
            this.isSaveSuccessful = false;

            try {
                await this.postRepository.save(this.post);
                this.isSaveSuccessful = true;

                if (this.isCreateMode) {
                    this.$router.push({ name: 'nf.blog.post.detail', params: { id: this.post.id } });
                    return Promise.resolve();
                }

                await this.loadPost();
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

        onSaveFinish() {
            this.isSaveSuccessful = false;
        },

        onCancel() {
            this.$router.push({ name: 'nf.blog.post.list' });
        },
    },
};
