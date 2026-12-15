<?php declare(strict_types=1);

namespace NaFreilich\Blog\Cms;

use NaFreilich\Blog\Cms\Struct\PostPartStruct;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use NaFreilich\Blog\Service\RelatedPostLoader;
use NaFreilich\Blog\Storefront\Page\BlogPostPageLoader;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;

/**
 * Renders one part of the current blog post inside a shopping experience layout
 * (title, image, content, gallery, products, ...). The post is provided by the BlogPostPageLoader.
 */
class PostPartCmsElementResolver extends AbstractCmsElementResolver
{
    public const TYPE = 'nf-blog-post-part';

    public function __construct(private readonly RelatedPostLoader $relatedPostLoader)
    {
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $post = $resolverContext->getRequest()->attributes->get(BlogPostPageLoader::POST_ATTRIBUTE);
        if (!$post instanceof PostEntity) {
            $slot->setData(new PostPartStruct(null));

            return;
        }

        $config = $slot->getFieldConfig();
        $related = null;
        if ($config->get('part')?->getStringValue() === 'related') {
            $limit = $config->get('relatedLimit')?->getIntValue() ?? 3;
            $related = $this->relatedPostLoader->load($post, $resolverContext->getSalesChannelContext(), $limit);
        }

        $slot->setData(new PostPartStruct($post, $related));
    }
}
