<?php declare(strict_types=1);

namespace NaFreilich\Blog\Subscriber;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Service\BlogConfig;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Shows the posts a product (or its parent) is assigned to on the product detail page.
 */
class ProductPageSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'nfBlogPosts';
    private const LIMIT = 12;

    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly BlogConfig $config,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ProductPageLoadedEvent::class => 'onProductPageLoaded'];
    }

    public function onProductPageLoaded(ProductPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        if (!$this->config->bool('showOnProductPage', $context->getSalesChannelId(), true)) {
            return;
        }

        // posts may be shown on the page, so blog changes must invalidate it
        $this->dispatcher->dispatch(new AddCacheTagEvent(CacheInvalidationSubscriber::CACHE_TAG));

        $product = $event->getPage()->getProduct();
        $productIds = array_values(array_filter([$product->getId(), $product->getParentId()]));

        $criteria = new Criteria();
        $criteria->setTitle('nf-blog::product-page-posts');
        $criteria->setLimit(self::LIMIT);
        $criteria->addFilter(new EqualsAnyFilter('products.id', $productIds));
        $this->criteriaBuilder->addVisibilityFilters($criteria, $context);
        $this->criteriaBuilder->addListingAssociations($criteria);
        $this->criteriaBuilder->addSorting($criteria);

        /** @var PostCollection $posts */
        $posts = $this->postRepository->search($criteria, $context->getContext())->getEntities();

        if ($posts->count() > 0) {
            $event->getPage()->addExtension(self::EXTENSION, $posts);
        }
    }
}
