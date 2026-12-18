# 1.0.3
- Listing: new CMS layouts “News cards” (date, category, “Read more”) and “Magazine cards” (rounded image, outline button)
- Requires Shopware >=6.7.3 <6.8.0

# 1.0.2
- Post page: new built-in “editorial” layout (text on the left, cover image on the right)

# 1.0.1
- Migration: new tab "Migration" in the blog module imports posts, categories and authors from NetzpBlog6 (Netzperfekt Blog), including sections, gallery, products, tags, custom fields and SEO URLs
- Migration: shopping experience listing and post-part elements of NetzpBlog6 are converted to the matching blog elements (theme elements stay unchanged)
- Migration: the tab shows what is in the source, what is already imported and the result of the last import; "Refresh" checks whether there is something new to import
- Migration: also available on the command line with `bin/console nf-blog:migrate`

# 1.0.0
- Initial release: posts, categories, authors, tags, sections, gallery, scheduling, product assignment (manual or dynamic product group), shopping experience elements (listing and post parts), SEO URLs, sitemap, RSS feed, structured data, storefront search, product page tab, Store API
