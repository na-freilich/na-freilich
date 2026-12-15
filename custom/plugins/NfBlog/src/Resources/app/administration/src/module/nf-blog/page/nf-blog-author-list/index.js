import template from './nf-blog-author-list.html.twig';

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
            authors: null,
            isLoading: true,
            sortBy: 'name',
            sortDirection: 'ASC',
            total: 0,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        authorRepository() {
            return this.repositoryFactory.create('nf_blog_author');
        },

        authorColumns() {
            return [
                {
                    property: 'name',
                    dataIndex: 'name',
                    label: 'nf-blog.author.list.columnName',
                    routerLink: 'nf.blog.author.detail',
                    allowResize: true,
                    primary: true,
                    inlineEdit: 'string',
                },
                {
                    property: 'jobTitle',
                    dataIndex: 'jobTitle',
                    label: 'nf-blog.author.list.columnJobTitle',
                    allowResize: true,
                    inlineEdit: 'string',
                },
                {
                    property: 'websiteUrl',
                    dataIndex: 'websiteUrl',
                    label: 'nf-blog.author.list.columnWebsiteUrl',
                    allowResize: true,
                },
            ];
        },

        authorCriteria() {
            const criteria = new Criteria(this.page, this.limit);

            criteria.setTerm(this.term);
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

            try {
                const result = await this.authorRepository.search(this.authorCriteria);
                this.authors = result;
                this.total = result.total;
            } catch {
                this.createNotificationError({
                    message: this.$tc('global.notification.notificationLoadingDataErrorMessage'),
                });
            } finally {
                this.isLoading = false;
            }

            return this.authors;
        },

        updateTotal({ total }) {
            this.total = total;
        },
    },
};
