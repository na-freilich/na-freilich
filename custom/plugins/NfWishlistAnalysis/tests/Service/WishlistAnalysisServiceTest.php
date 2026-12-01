<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Tests\Service;

use Nf\WishlistAnalysis\Service\WishlistAnalysisService;
use Nf\WishlistAnalysis\Service\WishlistStatsCalculator;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\PartialEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;

class WishlistAnalysisServiceTest extends TestCase
{
    public function testWishlistsOfOneCustomerFromSeveralSalesChannelsAreMerged(): void
    {
        $service = $this->service(
            wishlistItems: [
                ['id' => 'i1', 'wishlistId' => 'w-c1-shop-de', 'productId' => 'p1', 'createdAt' => '2024-01-10T09:00:00+00:00', 'updatedAt' => '2024-01-10T09:00:00+00:00'],
                ['id' => 'i2', 'wishlistId' => 'w-c1-shop-at', 'productId' => 'p1', 'createdAt' => '2024-02-01T12:00:00+00:00', 'updatedAt' => '2024-04-01T11:00:00+00:00'],
                ['id' => 'i3', 'wishlistId' => 'w-c1-shop-at', 'productId' => 'p2', 'createdAt' => '2024-03-02T15:30:00+00:00'],
                ['id' => 'i4', 'wishlistId' => 'w-c2-shop-de', 'productId' => 'p1', 'createdAt' => '2024-01-15T08:00:00+00:00'],
            ],
            wishlists: [
                ['id' => 'w-c1-shop-de', 'customerId' => 'c1'],
                ['id' => 'w-c1-shop-at', 'customerId' => 'c1'],
                ['id' => 'w-c2-shop-de', 'customerId' => 'c2'],
            ],
            products: [
                ['id' => 'p1', 'productNumber' => '123'],
                ['id' => 'p2', 'productNumber' => '456'],
            ],
            customers: [
                ['id' => 'c1', 'customerNumber' => '1001'],
                ['id' => 'c2', 'customerNumber' => '1002'],
            ],
        );

        $report = $service->createReport(Context::createDefaultContext());

        $this->assertSame(2, $report->filledWishlists);
        $this->assertSame(1.5, $report->averageProducts);
        $this->assertSame(
            [['123', 2], ['456', 1]],
            array_map(static fn (array $row): array => [$row['productNumber'], $row['count']], $report->products),
        );
        $this->assertSame(
            [['1001', ['123', '456']], ['1002', ['123']]],
            array_map(static fn (array $row): array => [$row['customerNumber'], $row['productNumbers']], $report->customers),
        );
        $this->assertSame('p1', $report->customers[0]['products'][0]['productId']);
        $this->assertSame('2024-01-10T09:00:00+00:00', $report->customers[0]['addedAt']);
        $this->assertSame('2024-04-01T11:00:00+00:00', $report->customers[0]['updatedAt']);
        $this->assertSame('2024-01-15T08:00:00+00:00', $report->customers[1]['addedAt']);
        $this->assertSame('2024-01-15T08:00:00+00:00', $report->customers[1]['updatedAt']);
    }

    public function testAllBatchesAreRead(): void
    {
        $count = 1201;
        $wishlistItems = $wishlists = $customers = [];
        for ($i = 0; $i < $count; ++$i) {
            $wishlistItems[] = ['id' => 'i' . $i, 'wishlistId' => 'w' . $i, 'productId' => 'p1'];
            $wishlists[] = ['id' => 'w' . $i, 'customerId' => 'c' . $i];
            $customers[] = ['id' => 'c' . $i, 'customerNumber' => (string) $i];
        }

        $report = $this->service($wishlistItems, $wishlists, [['id' => 'p1', 'productNumber' => '123']], $customers)
            ->createReport(Context::createDefaultContext());

        $this->assertSame($count, $report->filledWishlists);
        $this->assertSame($count, $report->products[0]['count']);
    }

    public function testNoWishlistItemsSkipsFurtherQueries(): void
    {
        $unused = $this->createMock(EntityRepository::class);
        $unused->expects($this->never())->method('search');

        $service = new WishlistAnalysisService(
            $this->repository('customer_wishlist_product', []),
            $unused,
            $unused,
            $unused,
            new WishlistStatsCalculator(),
        );

        $report = $service->createReport(Context::createDefaultContext());

        $this->assertSame(0, $report->filledWishlists);
        $this->assertSame([], $report->customers);
    }

    /**
     * @param list<array<string, string>> $wishlistItems
     * @param list<array<string, string>> $wishlists
     * @param list<array<string, string>> $products
     * @param list<array<string, string>> $customers
     */
    private function service(array $wishlistItems, array $wishlists, array $products, array $customers): WishlistAnalysisService
    {
        return new WishlistAnalysisService(
            $this->repository('customer_wishlist_product', $wishlistItems),
            $this->repository('customer_wishlist', $wishlists),
            $this->repository('product', $products),
            $this->repository('customer', $customers),
            new WishlistStatsCalculator(),
        );
    }

    /**
     * Answers id lookups and offset/limit pages like the DAL does.
     *
     * @param list<array<string, string>> $rows
     */
    private function repository(string $entityName, array $rows): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(
            static function (Criteria $criteria, Context $context) use ($entityName, $rows): EntitySearchResult {
                $ids = $criteria->getIds();
                $rows = $ids !== []
                    ? array_values(array_filter($rows, static fn (array $row): bool => \in_array($row['id'], $ids, true)))
                    : \array_slice($rows, (int) $criteria->getOffset(), $criteria->getLimit());

                return new EntitySearchResult(
                    $entityName,
                    \count($rows),
                    new EntityCollection(array_map(static fn (array $row): PartialEntity => new PartialEntity($row), $rows)),
                    null,
                    $criteria,
                    $context,
                );
            },
        );

        return $repository;
    }
}
