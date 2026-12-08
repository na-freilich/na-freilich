import template from './nf-post-purchase-answer-list.html.twig';
import './nf-post-purchase-answer-list.scss';

const { Mixin, Data: { Criteria } } = Shopware;

export default {
    template,

    inject: ['repositoryFactory', 'acl'],

    mixins: [
        Mixin.getByName('notification'),
    ],

    data() {
        return {
            items: [],
            total: 0,
            page: 1,
            limit: 25,
            isLoading: false,
            isDeleting: false,
            selected: null,
            itemToDelete: null,
        };
    },

    metaInfo() {
        return {
            title: this.$createTitle(),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('nf_post_purchase_answer');
        },

        columns() {
            return [
                {
                    property: 'createdAt',
                    label: this.$t('nf-post-purchase-answer.list.createdAt'),
                    primary: true,
                },
                {
                    property: 'order.orderNumber',
                    label: this.$t('nf-post-purchase-answer.list.orderNumber'),
                },
                {
                    property: 'customer.customerNumber',
                    label: this.$t('nf-post-purchase-answer.list.customer'),
                },
            ];
        },

        dateFilter() {
            return Shopware.Filter.getByName('date');
        },

        canDelete() {
            return this.acl.can('nf_post_purchase_answer.deleter')
                || this.acl.can('nf_post_purchase_answer:delete');
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.isLoading = true;
            const criteria = new Criteria(this.page, this.limit);
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));
            criteria.addAssociation('order');
            criteria.addAssociation('customer');

            this.repository.search(criteria).then((result) => {
                this.items = result;
                this.total = result.total;
            }).catch(() => {
                this.createNotificationError({
                    message: this.$t('nf-post-purchase-answer.list.loadError'),
                });
            }).finally(() => {
                this.isLoading = false;
            });
        },

        onPageChange({ page, limit }) {
            this.page = page;
            this.limit = limit;
            this.load();
        },

        openDetail(item) {
            this.selected = item;
        },

        closeDetail() {
            this.selected = null;
        },

        orderRoute(item) {
            if (!item.orderId) {
                return null;
            }
            return {
                name: 'sw.order.detail',
                params: { id: item.orderId },
            };
        },

        customerRoute(item) {
            const customerId = item.customerId || item.customer?.id;
            if (!customerId) {
                return null;
            }
            return {
                name: 'sw.customer.detail',
                params: { id: customerId },
            };
        },

        askDelete(item) {
            if (!this.canDelete || !item) {
                return;
            }
            this.itemToDelete = item;
        },

        cancelDelete() {
            this.itemToDelete = null;
        },

        async confirmDelete() {
            if (!this.canDelete || !this.itemToDelete) {
                return;
            }

            this.isDeleting = true;
            try {
                await this.repository.delete(this.itemToDelete.id);
                this.createNotificationSuccess({
                    message: this.$t('nf-post-purchase-answer.list.deleteSuccess'),
                });
                this.itemToDelete = null;
                this.closeDetail();
                this.load();
            } catch (e) {
                this.createNotificationError({
                    message: this.$t('nf-post-purchase-answer.list.deleteError'),
                });
            } finally {
                this.isDeleting = false;
            }
        },
    },
};
