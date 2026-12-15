import defaultSearchConfiguration from './default-search-configuration';

import NfBlogNavigationTabs from './component/nf-blog-navigation-tabs';
import NfBlogMediaField from './component/nf-blog-media-field';
import NfBlogPostSections from './component/nf-blog-post-sections';
import NfBlogPostGallery from './component/nf-blog-post-gallery';

import NfBlogPostList from './page/nf-blog-post-list';
import NfBlogPostDetail from './page/nf-blog-post-detail';
import NfBlogPostCreate from './page/nf-blog-post-create';
import NfBlogCategoryList from './page/nf-blog-category-list';
import NfBlogCategoryDetail from './page/nf-blog-category-detail';
import NfBlogCategoryCreate from './page/nf-blog-category-create';
import NfBlogAuthorList from './page/nf-blog-author-list';
import NfBlogAuthorDetail from './page/nf-blog-author-detail';
import NfBlogAuthorCreate from './page/nf-blog-author-create';
import NfBlogMigration from './page/nf-blog-migration';

import './service/nf-blog-migration.api.service';

const { Component, Module } = Shopware;

Component.register('nf-blog-navigation-tabs', NfBlogNavigationTabs);
Component.register('nf-blog-media-field', NfBlogMediaField);
Component.register('nf-blog-post-sections', NfBlogPostSections);
Component.register('nf-blog-post-gallery', NfBlogPostGallery);

Component.register('nf-blog-post-list', NfBlogPostList);
Component.register('nf-blog-post-detail', NfBlogPostDetail);
Component.extend('nf-blog-post-create', 'nf-blog-post-detail', NfBlogPostCreate);
Component.register('nf-blog-category-list', NfBlogCategoryList);
Component.register('nf-blog-category-detail', NfBlogCategoryDetail);
Component.extend('nf-blog-category-create', 'nf-blog-category-detail', NfBlogCategoryCreate);
Component.register('nf-blog-author-list', NfBlogAuthorList);
Component.register('nf-blog-author-detail', NfBlogAuthorDetail);
Component.extend('nf-blog-author-create', 'nf-blog-author-detail', NfBlogAuthorCreate);
Component.register('nf-blog-migration', NfBlogMigration);

const idProp = (propName) => ({
    default(route) {
        return { [propName]: route.params.id };
    },
});

Module.register('nf-blog', {
    type: 'plugin',
    name: 'nf-blog',
    title: 'nf-blog.general.mainMenuItemGeneral',
    description: 'nf-blog.general.descriptionTextModule',
    version: '1.0.0',
    targetVersion: '1.0.0',
    color: '#ff68b4',
    icon: 'regular-content',
    entity: 'nf_blog_post',
    entityDisplayProperty: 'title',

    // Route names become "nf.blog.<key>", e.g. "nf.blog.post.list".
    routes: {
        'post.list': {
            component: 'nf-blog-post-list',
            path: 'post/list',
            meta: {
                privilege: 'nf_blog.viewer',
            },
        },
        'post.create': {
            component: 'nf-blog-post-create',
            path: 'post/create',
            meta: {
                parentPath: 'nf.blog.post.list',
                privilege: 'nf_blog.creator',
            },
        },
        'post.detail': {
            component: 'nf-blog-post-detail',
            path: 'post/detail/:id',
            meta: {
                parentPath: 'nf.blog.post.list',
                privilege: 'nf_blog.viewer',
            },
            props: idProp('postId'),
        },

        'category.list': {
            component: 'nf-blog-category-list',
            path: 'category/list',
            meta: {
                privilege: 'nf_blog.viewer',
            },
        },
        'category.create': {
            component: 'nf-blog-category-create',
            path: 'category/create',
            meta: {
                parentPath: 'nf.blog.category.list',
                privilege: 'nf_blog.creator',
            },
        },
        'category.detail': {
            component: 'nf-blog-category-detail',
            path: 'category/detail/:id',
            meta: {
                parentPath: 'nf.blog.category.list',
                privilege: 'nf_blog.viewer',
            },
            props: idProp('categoryId'),
        },

        'author.list': {
            component: 'nf-blog-author-list',
            path: 'author/list',
            meta: {
                privilege: 'nf_blog.viewer',
            },
        },
        'author.create': {
            component: 'nf-blog-author-create',
            path: 'author/create',
            meta: {
                parentPath: 'nf.blog.author.list',
                privilege: 'nf_blog.creator',
            },
        },
        'author.detail': {
            component: 'nf-blog-author-detail',
            path: 'author/detail/:id',
            meta: {
                parentPath: 'nf.blog.author.list',
                privilege: 'nf_blog.viewer',
            },
            props: idProp('authorId'),
        },

        // Import from other blog plugins; named "list" so the tab bar can link it like the other tabs.
        'migration.list': {
            component: 'nf-blog-migration',
            path: 'migration',
            meta: {
                privilege: 'nf_blog.creator',
            },
        },

        // The global admin search links results via `routes.detail` of the module
        // owning the entity. This alias ("nf.blog.detail") opens the post detail page.
        detail: {
            component: 'nf-blog-post-detail',
            path: 'post/open/:id',
            meta: {
                parentPath: 'nf.blog.post.list',
                privilege: 'nf_blog.viewer',
            },
            props: idProp('postId'),
        },
    },

    navigation: [
        {
            id: 'nf-blog',
            label: 'nf-blog.general.mainMenuItemGeneral',
            path: 'nf.blog.post.list',
            parent: 'sw-content',
            privilege: 'nf_blog.viewer',
            color: '#ff68b4',
            position: 100,
        },
    ],

    defaultSearchConfiguration,
});
