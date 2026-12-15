<?php declare(strict_types=1);

namespace NaFreilich\Blog\Subscriber;

use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Every response that renders blog content carries the tag "nf-blog" (listing, detail, feed,
 * product pages with blog posts). Any change to blog data invalidates exactly these responses.
 */
class CacheInvalidationSubscriber implements EventSubscriberInterface
{
    public const CACHE_TAG = 'nf-blog';

    private const ENTITIES = [
        'nf_blog_post',
        'nf_blog_post_translation',
        'nf_blog_post_category',
        'nf_blog_post_product',
        'nf_blog_post_tag',
        'nf_blog_post_section',
        'nf_blog_post_section_translation',
        'nf_blog_post_media',
        'nf_blog_category',
        'nf_blog_category_translation',
        'nf_blog_author',
        'nf_blog_author_translation',
    ];

    public function __construct(private readonly CacheInvalidator $cacheInvalidator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [EntityWrittenContainerEvent::class => 'onEntityWritten'];
    }

    public function onEntityWritten(EntityWrittenContainerEvent $event): void
    {
        foreach (self::ENTITIES as $entity) {
            if ($event->getEventByEntityName($entity) !== null) {
                $this->cacheInvalidator->invalidate([self::CACHE_TAG]);

                return;
            }
        }
    }
}
