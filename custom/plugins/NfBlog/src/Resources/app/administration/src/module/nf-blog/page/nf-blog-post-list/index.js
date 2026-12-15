import template from './nf-blog-post-list.html.twig';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('listing'),
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            posts: null,
            isLoading: true,
            sortBy: 'publishedAt',
            sortDirection: 'DESC',
            total: 0,
            searchConfigEntity: 'nf_blog_post',
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        postRepository() {
            return this.repositoryFactory.create('nf_blog_post');
        },

        postColumns() {
            return [
                {
                    property: 'title',
                    dataIndex: 'title',
                    label: 'nf-blog.post.list.columnTitle',
                    routerLink: 'nf.blog.post.detail',
                    allowResize: true,
                    primary: true,
                },
                {
                    property: 'publishedAt',
                    dataIndex: 'publishedAt',
                    label: 'nf-blog.post.list.columnPublishedAt',
                    allowResize: true,
                },
                {
                    property: 'mainCategory.name',
                    dataIndex: 'mainCategory.name',
                    label: 'nf-blog.post.list.columnMainCategory',
                    allowResize: true,
                    sortable: false,
                },
                {
                    property: 'author.name',
                    dataIndex: 'author.name',
                    label: 'nf-blog.post.list.columnAuthor',
                    allowResize: true,
                    sortable: false,
                },
                {
                    property: 'active',
                    dataIndex: 'active',
                    label: 'nf-blog.post.list.columnActive',
                    inlineEdit: 'boolean',
                    align: 'center',
                    allowResize: true,
                },
                {
                    property: 'sticky',
                    dataIndex: 'sticky',
                    label: 'nf-blog.post.list.columnSticky',
                    inlineEdit: 'boolean',
                    align: 'center',
                    allowResize: true,
                },
            ];
        },

        postCriteria() {
            const criteria = new Criteria(this.page, this.limit);

            criteria.setTerm(this.term);
            criteria.addAssociation('mainCategory');
            criteria.addAssociation('author');
            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));

            return criteria;
        },
    },

    methods: {
        onChangeLanguage(languageId) {
            this.getList(languageId);
        },

        async getList() {
            this.isLoading = true;

            const criteria = await this.addQueryScores(this.term, this.postCriteria);

            if (!this.entitySearchable) {
                this.isLoading = false;
                this.total = 0;

                return false;
            }

            if (this.freshSearchTerm) {
                criteria.resetSorting();
            }

            try {
                const result = await this.postRepository.search(criteria);
                this.posts = result;
                this.total = result.total;
            } catch {
                this.createNotificationError({
                    message: this.$tc('global.notification.notificationLoadingDataErrorMessage'),
                });
            } finally {
                this.isLoading = false;
            }

            return this.posts;
        },

        updateTotal({ total }) {
            this.total = total;
        },

        formatDate(value) {
            if (!value) {
                return '–';
            }

            return Shopware.Utils.format.date(value, {
                hour: '2-digit',
                minute: '2-digit',
            });
        },

        async onDuplicate(post) {
            this.isLoading = true;

            const suffix = Shopware.Utils.createId().slice(0, 6);

            try {
                const { id } = await this.postRepository.clone(post.id, {
                    overwrites: {
                        title: `${post.translated?.title || post.title || ''} ${this.$tc('nf-blog.post.list.copySuffix')}`.trim(),
                        slug: `${post.translated?.slug || post.slug || 'post'}-${suffix}`,
                        active: false,
                    },
                });

                this.createNotificationSuccess({
                    message: this.$tc('nf-blog.post.list.notificationDuplicateSuccess'),
                });

                this.$router.push({ name: 'nf.blog.post.detail', params: { id } });
            } catch {
                this.isLoading = false;
                this.createNotificationError({
                    message: this.$tc('nf-blog.post.list.notificationDuplicateError'),
                });
            }
        },
    },
};
