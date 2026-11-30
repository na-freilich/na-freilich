import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

Shopware.Component.register('nf-wishlist-analysis-index', () => import('./page/nf-wishlist-analysis-index'));

Shopware.Module.register('nf-wishlist-analysis', {
    type: 'plugin',
    name: 'nf-wishlist-analysis',
    title: 'nf-wishlist-analysis.general.title',
    description: 'nf-wishlist-analysis.general.description',
    color: '#ff3d58',
    icon: 'regular-heart',

    snippets: {
        'de-DE': deDE,
        'en-GB': enGB,
    },

    routes: {
        index: {
            component: 'nf-wishlist-analysis-index',
            path: 'index',
        },
    },

    navigation: [{
        id: 'nf-wishlist-analysis',
        label: 'nf-wishlist-analysis.general.menu',
        color: '#ff3d58',
        path: 'nf.wishlist.analysis.index',
        icon: 'regular-heart',
        parent: 'sw-marketing',
        position: 80,
    }],
});
