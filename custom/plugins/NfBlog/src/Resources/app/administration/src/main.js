/**
 * NfBlog – Administration entry point.
 *
 * Order matters: snippets and ACL first, then services/registrations,
 * then the module and the CMS elements/blocks.
 */
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';

import './acl';
import './init/custom-field-entities';
import './init/search-type';

import './module/nf-blog';

import './module/sw-cms/elements/nf-blog-listing';
import './module/sw-cms/elements/nf-blog-post-part';
import './module/sw-cms/blocks/nf-blog/nf-blog-listing';
import './module/sw-cms/blocks/nf-blog/nf-blog-post-part';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);
