<?php declare(strict_types=1);

namespace NaFreilich\Blog\Service;

use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Content\Product\Aggregate\ProductVisibility\ProductVisibilityDefinition;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\ProductAvailableFilter;
use Shopware\Core\Content\ProductStream\Service\ProductStreamBuilderInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Grouping\FieldGrouping;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Resolves the products shown on a post: either the manually assigned ones or a dynamic product group,
 * always limited to products that are available in the current sales channel.
 */
class PostProductLoader
{
    public const MAX_PRODUCTS = 24;

    /**
     * @param SalesChannelRepository<ProductCollection> $salesChannelProductRepository
     */
    public function __construct(
        private readonly SalesChannelRepository $salesChannelProductRepository,
        private readonly ProductStreamBuilderInterface $productStreamBuilder,
        private readonly Connection $connection,
    ) {
    }

    public function load(PostEntity $post, SalesChannelContext $context): ProductCollection
    {
        $criteria = $post->usesProductStream()
            ? $this->streamCriteria((string) $post->getProductStreamId(), $context)
            : $this->manualCriteria($post->getId());

        if ($criteria === null) {
            return new ProductCollection();
        }

        $criteria->setTitle('nf-blog::post-products');
        $criteria->addAssociation('cover.media');
        $criteria->addFilter(new ProductAvailableFilter($context->getSalesChannelId(), ProductVisibilityDefinition::VISIBILITY_ALL));
        $criteria->setLimit(self::MAX_PRODUCTS);

        /** @var ProductCollection $products */
        $products = $this->salesChannelProductRepository->search($criteria, $context)->getEntities();

        return $products;
    }

    private function manualCriteria(string $postId): ?Criteria
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`product_id`)) FROM `nf_blog_post_product`
              WHERE `post_id` = :postId AND `product_version_id` = :versionId
              ORDER BY `created_at` ASC',
            [
                'postId' => Uuid::fromHexToBytes($postId),
                'versionId' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ]
        );

        if ($ids === []) {
            return null;
        }

        return new Criteria(array_values(array_map('strval', $ids)));
    }

    private function streamCriteria(string $streamId, SalesChannelContext $context): Criteria
    {
        $criteria = new Criteria();
        $criteria->addFilter(...$this->productStreamBuilder->buildFilters($streamId, $context->getContext()));

        // same variant presentation rules as the core product slider
        $criteria->addGroupField(new FieldGrouping('displayGroup'));
        $criteria->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsFilter('displayGroup', null)]));
        $criteria->addSorting(new FieldSorting('name', FieldSorting::ASCENDING));

        return $criteria;
    }
}
