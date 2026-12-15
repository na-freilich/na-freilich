import component from './component';
import config from './config';
import preview from './preview';

Shopware.Component.register('sw-cms-el-nf-blog-post-part', component);
Shopware.Component.register('sw-cms-el-config-nf-blog-post-part', config);
Shopware.Component.register('sw-cms-el-preview-nf-blog-post-part', preview);

/**
 * Renders one part of the current blog post (title, image, content, …) inside
 * a CMS detail layout. All config values are static (see ARCHITECTURE.md, section 6).
 */
Shopware.Service('cmsService').registerCmsElement({
    name: 'nf-blog-post-part',
    label: 'sw-cms.elements.nf-blog-post-part.label',
    component: 'sw-cms-el-nf-blog-post-part',
    configComponent: 'sw-cms-el-config-nf-blog-post-part',
    previewComponent: 'sw-cms-el-preview-nf-blog-post-part',
    defaultConfig: {
        part: { source: 'static', value: 'title' },
        headingLevel: { source: 'static', value: 'h1' },
        imageSource: { source: 'static', value: 'cover' },
        imageDisplay: { source: 'static', value: 'cover' },
        imageMinHeight: { source: 'static', value: 360 },
        metaShowDate: { source: 'static', value: true },
        metaShowAuthor: { source: 'static', value: true },
        metaShowCategories: { source: 'static', value: true },
        metaShowTags: { source: 'static', value: true },
        metaShowReadingTime: { source: 'static', value: true },
        authorShowAvatar: { source: 'static', value: true },
        authorShowBio: { source: 'static', value: true },
        productBoxLayout: { source: 'static', value: 'standard' },
        productDisplayMode: { source: 'static', value: 'standard' },
        productMinWidth: { source: 'static', value: 260 },
        galleryColumns: { source: 'static', value: 4 },
        galleryShowCaptions: { source: 'static', value: true },
        relatedLimit: { source: 'static', value: 3 },
    },
});
