<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Service;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\Common\RepositoryIterator;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;

class WishlistAnalysisService
{
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly EntityRepository $wishlistProductRepository,
        private readonly EntityRepository $wishlistRepository,
        private readonly EntityRepository $productRepository,
        private readonly EntityRepository $customerRepository,
        private readonly WishlistStatsCalculator $calculator,
    ) {
    }

    public function createReport(Context $context): WishlistReport
    {
        $wishlistItems = $this->loadWishlistItems($context);
        if ($wishlistItems === []) {
            return $this->calculator->calculate([], [], []);
        }

        $customerIdByWishlist = $this->loadFieldByIds(
            $this->wishlistRepository,
            array_column($wishlistItems, 'wishlistId'),
            'customerId',
            $context,
        );

        $entries = [];
        foreach ($wishlistItems as $item) {
            $customerId = $customerIdByWishlist[$item['wishlistId']] ?? null;
            if ($customerId !== null) {
                $entries[] = [
                    'customerId' => $customerId,
                    'productId' => $item['productId'],
                    'addedAt' => $item['addedAt'],
                    'updatedAt' => $item['updatedAt'],
                ];
            }
        }

        $productNumbers = $this->loadFieldByIds(
            $this->productRepository,
            array_column($entries, 'productId'),
            'productNumber',
            $context,
        );
        $customerNumbers = $this->loadFieldByIds(
            $this->customerRepository,
            array_column($entries, 'customerId'),
            'customerNumber',
            $context,
        );

        return $this->calculator->calculate($entries, $productNumbers, $customerNumbers);
    }

    /**
     * @return list<array{wishlistId: string, productId: string, addedAt: ?\DateTimeInterface, updatedAt: ?\DateTimeInterface}>
     */
    private function loadWishlistItems(Context $context): array
    {
        $criteria = new Criteria();
        $criteria->setLimit(self::BATCH_SIZE);
        $criteria->addFields(['wishlistId', 'productId', 'createdAt', 'updatedAt']);
        $criteria->addSorting(new FieldSorting('id'));

        $items = [];
        $iterator = new RepositoryIterator($this->wishlistProductRepository, $context, $criteria);
        while (($result = $iterator->fetch()) !== null) {
            foreach ($result->getEntities() as $entity) {
                $wishlistId = $this->stringField($entity, 'wishlistId');
                $productId = $this->stringField($entity, 'productId');
                if ($wishlistId !== null && $productId !== null) {
                    $items[] = [
                        'wishlistId' => $wishlistId,
                        'productId' => $productId,
                        'addedAt' => $this->dateField($entity, 'createdAt'),
                        'updatedAt' => $this->dateField($entity, 'updatedAt'),
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, string> id => field value
     */
    private function loadFieldByIds(EntityRepository $repository, array $ids, string $field, Context $context): array
    {
        $values = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::BATCH_SIZE) as $chunk) {
            $criteria = new Criteria($chunk);
            $criteria->addFields([$field]);

            foreach ($repository->search($criteria, $context)->getEntities() as $entity) {
                $value = $this->stringField($entity, $field);
                if ($value !== null) {
                    $values[$entity->getUniqueIdentifier()] = $value;
                }
            }
        }

        return $values;
    }

    private function stringField(object $entity, string $field): ?string
    {
        if (!method_exists($entity, 'get')) {
            return null;
        }

        $value = $entity->get($field);

        return \is_string($value) && $value !== '' ? $value : null;
    }

    private function dateField(object $entity, string $field): ?\DateTimeInterface
    {
        if (!method_exists($entity, 'get')) {
            return null;
        }

        $value = $entity->get($field);
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }

        if (\is_string($value) && $value !== '') {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}
