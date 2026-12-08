import './acl';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

Shopware.Component.register('nf-post-purchase-answer-list', () => import('./page/nf-post-purchase-answer-list'));

Shopware.Module.register('nf-post-purchase-answer', {
    type: 'plugin',
    name: 'nf-post-purchase-answer',
    title: 'nf-post-purchase-answer.general.title',
    description: 'nf-post-purchase-answer.general.description',
    color: '#ff3d58',
    icon: 'regular-comments',
    entity: 'nf_post_purchase_answer',

    snippets: {
        'de-DE': deDE,
        'en-GB': enGB,
    },

    routes: {
        index: {
            component: 'nf-post-purchase-answer-list',
            path: 'index',
            meta: {
                privilege: 'nf_post_purchase_answer.viewer',
            },
        },
    },

    navigation: [{
        id: 'nf-post-purchase-answer',
        label: 'nf-post-purchase-answer.general.menu',
        color: '#ff3d58',
        path: 'nf.post.purchase.answer.index',
        icon: 'regular-comments',
        parent: 'sw-marketing',
        privilege: 'nf_post_purchase_answer.viewer',
        position: 90,
    }],
});
