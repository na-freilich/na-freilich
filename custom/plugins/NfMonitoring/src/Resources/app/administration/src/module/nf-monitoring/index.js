import './acl';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

Shopware.Component.register('nf-monitoring-list', () => import('./page/nf-monitoring-list'));

Shopware.Module.register('nf-monitoring', {
    type: 'plugin',
    name: 'nf-monitoring',
    title: 'nf-monitoring.general.title',
    description: 'nf-monitoring.general.description',
    color: 'var(--sw-color-module-neutral-default)',
    icon: 'regular-server',
    entity: 'nf_monitored_site',

    routes: {
        index: {
            component: 'nf-monitoring-list',
            path: 'index',
            meta: {
                parentPath: 'sw.settings.index.system',
                privilege: 'nf_monitored_site.viewer',
            },
        },
    },

    settingsItem: {
        group: 'system',
        to: 'nf.monitoring.index',
        icon: 'regular-server',
        privilege: 'nf_monitored_site.viewer',
    },
});
