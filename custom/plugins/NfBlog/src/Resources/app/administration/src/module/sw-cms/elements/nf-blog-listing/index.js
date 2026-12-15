import component from './component';
import config from './config';
import preview from './preview';

Shopware.Component.register('sw-cms-el-nf-blog-listing', component);
Shopware.Component.register('sw-cms-el-config-nf-blog-listing', config);
Shopware.Component.register('sw-cms-el-preview-nf-blog-listing', preview);

/**
 * Blog listing element. All config values are static (see ARCHITECTURE.md, section 6).
 */
Shopware.Service('cmsService').registerCmsElement({
    name: 'nf-blog-listing',
    label: 'sw-cms.elements.nf-blog-listing.label',
    component: 'sw-cms-el-nf-blog-listing',
    configComponent: 'sw-cms-el-config-nf-blog-listing',
    previewComponent: 'sw-cms-el-preview-nf-blog-listing',
    defaultConfig: {
        layout: { source: 'static', value: 'grid' },
        customTemplate: { source: 'static', value: '' },
        columns: { source: 'static', value: 3 },
        limit: { source: 'static', value: 9 },
        pagination: { source: 'static', value: true },
        sorting: { source: 'static', value: 'newest' },
        categoryId: { source: 'static', value: null },
        authorId: { source: 'static', value: null },
        tagIds: { source: 'static', value: null },
        postIds: { source: 'static', value: null },
        filterCategories: { source: 'static', value: true },
        filterTags: { source: 'static', value: false },
        filterAuthors: { source: 'static', value: false },
        imageDisplay: { source: 'static', value: 'cover' },
        headingLevel: { source: 'static', value: 'h3' },
        showTeaser: { source: 'static', value: true },
        showMeta: { source: 'static', value: true },
    },
});
