import template from './nf-blog-category-list.html.twig';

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
            categories: null,
            isLoading: true,
            sortBy: 'position',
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
        categoryRepository() {
            return this.repositoryFactory.create('nf_blog_category');
        },

        categoryColumns() {
            return [
                {
                    property: 'name',
                    dataIndex: 'name',
                    label: 'nf-blog.category.list.columnName',
                    routerLink: 'nf.blog.category.detail',
                    allowResize: true,
                    primary: true,
                    inlineEdit: 'string',
                },
                {
                    property: 'position',
                    dataIndex: 'position',
                    label: 'nf-blog.category.list.columnPosition',
                    allowResize: true,
                    inlineEdit: 'number',
                    align: 'right',
                },
                {
                    property: 'salesChannel.name',
                    dataIndex: 'salesChannel.name',
                    label: 'nf-blog.category.list.columnSalesChannel',
                    allowResize: true,
                    sortable: false,
                },
                {
                    property: 'customerGroup.name',
                    dataIndex: 'customerGroup.name',
                    label: 'nf-blog.category.list.columnCustomerGroup',
                    allowResize: true,
                    sortable: false,
                },
                {
                    property: 'onlyLoggedIn',
                    dataIndex: 'onlyLoggedIn',
                    label: 'nf-blog.category.list.columnOnlyLoggedIn',
                    inlineEdit: 'boolean',
                    align: 'center',
                    allowResize: true,
                },
                {
                    property: 'inFeed',
                    dataIndex: 'inFeed',
                    label: 'nf-blog.category.list.columnInFeed',
                    inlineEdit: 'boolean',
                    align: 'center',
                    allowResize: true,
                },
            ];
        },

        categoryCriteria() {
            const criteria = new Criteria(this.page, this.limit);

            criteria.setTerm(this.term);
            criteria.addAssociation('salesChannel');
            criteria.addAssociation('customerGroup');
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
                const result = await this.categoryRepository.search(this.categoryCriteria);
                this.categories = result;
                this.total = result.total;
            } catch {
                this.createNotificationError({
                    message: this.$tc('global.notification.notificationLoadingDataErrorMessage'),
                });
            } finally {
                this.isLoading = false;
            }

            return this.categories;
        },

        updateTotal({ total }) {
            this.total = total;
        },
    },
};
