Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'marketing',
    key: 'nf_post_purchase_answer',
    roles: {
        viewer: {
            privileges: [
                'nf_post_purchase_answer:read',
                'order:read',
                'customer:read',
                'sales_channel:read',
            ],
            dependencies: [],
        },
        deleter: {
            privileges: ['nf_post_purchase_answer:delete'],
            dependencies: ['nf_post_purchase_answer.viewer'],
        },
    },
});
