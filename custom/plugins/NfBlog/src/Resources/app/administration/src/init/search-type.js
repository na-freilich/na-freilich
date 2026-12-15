/**
 * Registers the blog entities as search types, so the search bars on the
 * list pages show a proper placeholder. Only posts appear in the global
 * search type selection; categories and authors are list-only.
 */
const SEARCH_TYPES = {
    nf_blog_post: {
        entityName: 'nf_blog_post',
        placeholderSnippet: 'nf-blog.post.list.placeholderSearchBar',
        listingRoute: 'nf.blog.post.list',
    },
    nf_blog_category: {
        entityName: 'nf_blog_category',
        placeholderSnippet: 'nf-blog.category.list.placeholderSearchBar',
        listingRoute: 'nf.blog.category.list',
        hideOnGlobalSearchBar: true,
    },
    nf_blog_author: {
        entityName: 'nf_blog_author',
        placeholderSnippet: 'nf-blog.author.list.placeholderSearchBar',
        listingRoute: 'nf.blog.author.list',
        hideOnGlobalSearchBar: true,
    },
};

try {
    const searchTypeService = Shopware.Service('searchTypeService');

    if (searchTypeService && typeof searchTypeService.upsertType === 'function') {
        Object.entries(SEARCH_TYPES).forEach(([name, configuration]) => {
            searchTypeService.upsertType(name, configuration);
        });
    }
} catch (error) {
    console.warn('[NfBlog] Could not register search types.', error);
}
