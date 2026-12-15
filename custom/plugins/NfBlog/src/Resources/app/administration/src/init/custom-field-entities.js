/**
 * Makes the blog entities selectable in Settings → Custom fields
 * ("Assignment" of a custom field set).
 */
const BLOG_CUSTOM_FIELD_ENTITIES = ['nf_blog_post', 'nf_blog_category', 'nf_blog_author'];

try {
    const customFieldService = Shopware.Service('customFieldDataProviderService');

    if (customFieldService && typeof customFieldService.addEntityName === 'function') {
        const knownEntities = typeof customFieldService.getEntityNames === 'function'
            ? customFieldService.getEntityNames()
            : [];

        BLOG_CUSTOM_FIELD_ENTITIES
            .filter((entityName) => !knownEntities.includes(entityName))
            .forEach((entityName) => customFieldService.addEntityName(entityName));
    }
} catch (error) {
    // The service is part of the core; if it is ever missing we just skip the registration.
    console.warn('[NfBlog] Could not register custom field entities.', error);
}
