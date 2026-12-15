import component from './component';
import preview from './preview';

Shopware.Component.register('sw-cms-block-nf-blog-post-part', component);
Shopware.Component.register('sw-cms-preview-nf-blog-post-part', preview);

/**
 * Block category "nf-blog": the 6.7 CMS sidebar adds every category found in the
 * block registry automatically; its label comes from
 * "apps.sw-cms.detail.label.blockCategory.nf-blog" (see snippets).
 */
Shopware.Service('cmsService').registerCmsBlock({
    name: 'nf-blog-post-part',
    label: 'sw-cms.blocks.nf-blog-post-part.label',
    category: 'nf-blog',
    component: 'sw-cms-block-nf-blog-post-part',
    previewComponent: 'sw-cms-preview-nf-blog-post-part',
    defaultConfig: {
        marginBottom: '20px',
        marginTop: '20px',
        marginLeft: '20px',
        marginRight: '20px',
        sizingMode: 'boxed',
    },
    slots: {
        content: 'nf-blog-post-part',
    },
});
