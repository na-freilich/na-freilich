Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'settings',
    key: 'nf_monitored_site',
    roles: {
        viewer: {
            privileges: ['nf_monitored_site:read', 'nf_monitored_site_check:read'],
            dependencies: [],
        },
        editor: {
            privileges: ['nf_monitored_site:update', 'nf_monitored_site_check:create'],
            dependencies: ['nf_monitored_site.viewer'],
        },
        creator: {
            privileges: ['nf_monitored_site:create'],
            dependencies: ['nf_monitored_site.viewer', 'nf_monitored_site.editor'],
        },
        deleter: {
            privileges: ['nf_monitored_site:delete', 'nf_monitored_site_check:delete'],
            dependencies: ['nf_monitored_site.viewer'],
        },
    },
});
