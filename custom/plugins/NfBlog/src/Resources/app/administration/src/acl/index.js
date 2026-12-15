/**
 * Permissions for the blog module (Settings → Users & permissions → Roles).
 * One key `nf_blog` covers posts, categories and authors including all
 * translation and mapping entities.
 */
const privilegesService = Shopware.Service('privileges');

const BLOG_ENTITIES = [
    'nf_blog_post',
    'nf_blog_post_translation',
    'nf_blog_category',
    'nf_blog_category_translation',
    'nf_blog_author',
    'nf_blog_author_translation',
    'nf_blog_post_section',
    'nf_blog_post_section_translation',
    'nf_blog_post_media',
    'nf_blog_post_category',
    'nf_blog_post_product',
    'nf_blog_post_tag',
];

/** Entities that are only referenced (selects, media, custom fields). */
const REFERENCED_ENTITIES = [
    'media',
    'media_folder',
    'media_default_folder',
    'media_thumbnail_size',
    'tag',
    'product',
    'product_visibility',
    'property_group',
    'property_group_option',
    'product_stream',
    'sales_channel',
    'customer_group',
    'cms_page',
    'category',
    'custom_field_set',
    'custom_field',
    'custom_field_set_relation',
];

/** Child entities that are created/removed while editing a post. */
const CHILD_ENTITIES = [
    'nf_blog_post_translation',
    'nf_blog_category_translation',
    'nf_blog_author_translation',
    'nf_blog_post_section',
    'nf_blog_post_section_translation',
    'nf_blog_post_media',
    'nf_blog_post_category',
    'nf_blog_post_product',
    'nf_blog_post_tag',
];

const forEntities = (entities, operations) => entities.flatMap((entity) => {
    return operations.map((operation) => `${entity}:${operation}`);
});

privilegesService.addPrivilegeMappingEntry({
    category: 'permissions',
    parent: 'content',
    key: 'nf_blog',
    roles: {
        viewer: {
            privileges: [
                ...forEntities(BLOG_ENTITIES, ['read']),
                ...forEntities(REFERENCED_ENTITIES, ['read']),
                'user_config:read',
                'user_config:create',
                'user_config:update',
            ],
            dependencies: [],
        },
        editor: {
            privileges: [
                'nf_blog_post:update',
                'nf_blog_category:update',
                'nf_blog_author:update',
                ...forEntities(CHILD_ENTITIES, ['create', 'update', 'delete']),
                // tags can be created inline in the tag field
                'tag:create',
                // uploading cover, teaser, gallery and section images
                privilegesService.getPrivileges('media.creator'),
            ],
            dependencies: [
                'nf_blog.viewer',
            ],
        },
        creator: {
            privileges: [
                'nf_blog_post:create',
                'nf_blog_category:create',
                'nf_blog_author:create',
                'media:create',
                privilegesService.getPrivileges('media.creator'),
            ],
            dependencies: [
                'nf_blog.viewer',
                'nf_blog.editor',
            ],
        },
        deleter: {
            privileges: [
                'nf_blog_post:delete',
                'nf_blog_category:delete',
                'nf_blog_author:delete',
                ...forEntities(CHILD_ENTITIES, ['delete']),
            ],
            dependencies: [
                'nf_blog.viewer',
            ],
        },
    },
});
