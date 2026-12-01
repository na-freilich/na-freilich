import template from './nf-wishlist-analysis-index.html.twig';
import './nf-wishlist-analysis-index.scss';

const { Mixin } = Shopware;

export default {
    template,

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            activeTab: 'overview',
            isLoading: false,
            filledWishlists: 0,
            averageProducts: 0,
            products: [],
            productTotal: 0,
            productPage: 1,
            productLimit: 10,
            customers: [],
            customerTotal: 0,
            customerPage: 1,
            customerLimit: 10,
            customerTerm: '',
            termTimeout: null,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        tabs() {
            return [
                { name: 'overview', label: this.$t('nf-wishlist-analysis.page.overview') },
                { name: 'customers', label: this.$t('nf-wishlist-analysis.page.customers') },
            ];
        },

        productColumns() {
            return [
                {
                    property: 'productNumber',
                    label: this.$t('nf-wishlist-analysis.page.productNumber'),
                    primary: true,
                    sortable: false,
                },
                {
                    property: 'count',
                    label: this.$t('nf-wishlist-analysis.page.count'),
                    sortable: false,
                },
            ];
        },

        paginationSteps() {
            return [10];
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },

        customerColumns() {
            return [
                {
                    property: 'customerNumber',
                    label: this.$t('nf-wishlist-analysis.page.customerNumber'),
                    primary: true,
                    sortable: false,
                },
                {
                    property: 'addedAt',
                    label: this.$t('nf-wishlist-analysis.page.addedAt'),
                    sortable: false,
                },
                {
                    property: 'updatedAt',
                    label: this.$t('nf-wishlist-analysis.page.updatedAt'),
                    sortable: false,
                },
                {
                    property: 'productNumbers',
                    label: this.$t('nf-wishlist-analysis.page.productNumbers'),
                    sortable: false,
                },
            ];
        },
    },

    created() {
        this.loadOverview();
    },

    methods: {
        apiClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },

        apiHeaders() {
            return {
                Accept: 'application/json',
                Authorization: `Bearer ${Shopware.Context.api.authToken.access}`,
            };
        },

        onTab(tab) {
            this.activeTab = typeof tab === 'string' ? tab : tab?.name;
            if (this.activeTab === 'customers') {
                this.loadCustomers();
            }
        },

        onRefresh() {
            if (this.activeTab === 'customers') {
                this.loadCustomers();
                return;
            }

            this.loadOverview();
        },

        onProductPageChange({ page, limit }) {
            this.productPage = page;
            this.productLimit = limit;
            this.loadOverview();
        },

        onCustomerPageChange({ page, limit }) {
            this.customerPage = page;
            this.customerLimit = limit;
            this.loadCustomers();
        },

        onCustomerSearch(value) {
            this.customerTerm = value;
            clearTimeout(this.termTimeout);
            this.termTimeout = setTimeout(() => {
                this.customerPage = 1;
                this.loadCustomers();
            }, 300);
        },

        loadOverview() {
            this.isLoading = true;

            return this.apiClient().get('/_action/nf-wishlist-analysis/overview', {
                params: {
                    page: this.productPage,
                    limit: this.productLimit,
                },
                headers: this.apiHeaders(),
            }).then((response) => {
                const payload = response.data || {};
                this.filledWishlists = payload.filledWishlists ?? 0;
                this.averageProducts = payload.averageProducts ?? 0;
                this.products = payload.products?.items ?? [];
                this.productTotal = payload.products?.total ?? 0;
            }).catch((error) => {
                this.createNotificationError({
                    message: error?.response?.data?.message || this.$t('nf-wishlist-analysis.page.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        loadCustomers() {
            this.isLoading = true;

            return this.apiClient().get('/_action/nf-wishlist-analysis/customers', {
                params: {
                    page: this.customerPage,
                    limit: this.customerLimit,
                    term: this.customerTerm,
                },
                headers: this.apiHeaders(),
            }).then((response) => {
                const payload = response.data || {};
                this.customers = payload.items ?? [];
                this.customerTotal = payload.total ?? 0;
            }).catch((error) => {
                this.createNotificationError({
                    message: error?.response?.data?.message || this.$t('nf-wishlist-analysis.page.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        customerDetailRoute(customerId) {
            return { name: 'sw.customer.detail', params: { id: customerId } };
        },

        productDetailRoute(productId) {
            return { name: 'sw.product.detail', params: { id: productId } };
        },
    },
};
