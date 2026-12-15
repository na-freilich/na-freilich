<?php declare(strict_types=1);

namespace NaFreilich\Blog\Seo;

use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Content\Seo\SeoUrlRoute\SeoUrlMapping;
use Shopware\Core\Content\Seo\SeoUrlRoute\SeoUrlRouteConfig;
use Shopware\Core\Content\Seo\SeoUrlRoute\SeoUrlRouteInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

/**
 * SEO URLs for blog posts. Template variables: post (incl. mainCategory and author).
 */
class PostSeoUrlRoute implements SeoUrlRouteInterface
{
    public const ROUTE_NAME = 'frontend.nf_blog.post';
    public const DEFAULT_TEMPLATE = 'blog/{{ post.translated.slug }}';

    public function __construct(private readonly PostDefinition $definition)
    {
    }

    public function getConfig(): SeoUrlRouteConfig
    {
        return new SeoUrlRouteConfig($this->definition, self::ROUTE_NAME, self::DEFAULT_TEMPLATE);
    }

    public function prepareCriteria(Criteria $criteria, SalesChannelEntity $salesChannel): void
    {
        $criteria->addAssociations(['mainCategory', 'author']);
    }

    public function getMapping(Entity $entity, ?SalesChannelEntity $salesChannel): SeoUrlMapping
    {
        if (!$entity instanceof PostEntity) {
            throw new \InvalidArgumentException(sprintf('Expected %s, got %s', PostEntity::class, $entity::class));
        }

        return new SeoUrlMapping(
            $entity,
            ['postId' => $entity->getId()],
            ['post' => $entity->jsonSerialize()]
        );
    }
}
