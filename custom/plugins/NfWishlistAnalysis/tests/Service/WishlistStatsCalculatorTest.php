<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Tests\Service;

use Nf\WishlistAnalysis\Service\WishlistReport;
use Nf\WishlistAnalysis\Service\WishlistStatsCalculator;
use PHPUnit\Framework\TestCase;

class WishlistStatsCalculatorTest extends TestCase
{
    private const PRODUCT_NUMBERS = ['p123' => '123', 'p456' => '456', 'p789' => '789'];
    private const CUSTOMER_NUMBERS = ['c1' => 'K-10', 'c2' => 'K-2', 'c3' => 'K-3'];

    public function testEmptyInputGivesEmptyReport(): void
    {
        $report = (new WishlistStatsCalculator())->calculate([], self::PRODUCT_NUMBERS, self::CUSTOMER_NUMBERS);

        $this->assertSame(0, $report->filledWishlists);
        $this->assertSame(0.0, $report->averageProducts);
        $this->assertSame([], $report->products);
        $this->assertSame([], $report->customers);
    }

    public function testCountsFilledWishlistsAndAverage(): void
    {
        $report = $this->calculate([
            ['c1', 'p123'], ['c1', 'p456'], ['c1', 'p789'],
            ['c2', 'p123'],
        ]);

        $this->assertSame(2, $report->filledWishlists);
        $this->assertSame(2.0, $report->averageProducts);
    }

    public function testSameProductOfOneCustomerCountsOnce(): void
    {
        $report = $this->calculate([
            ['c1', 'p123'],
            ['c1', 'p123'],
            ['c2', 'p456'],
        ]);

        $this->assertSame(2, $report->filledWishlists);
        $this->assertSame(1.0, $report->averageProducts);
        $this->assertSame([1, 1], array_column($report->products, 'count'));
        $this->assertSame(
            [['K-2', ['456']], ['K-10', ['123']]],
            array_map(static fn (array $row): array => [$row['customerNumber'], $row['productNumbers']], $report->customers),
        );
        $this->assertSame('p456', $report->customers[0]['products'][0]['productId']);
    }

    public function testProductsAreSortedByHowManyCustomersSavedThem(): void
    {
        $report = $this->calculate([
            ['c1', 'p456'],
            ['c1', 'p123'], ['c2', 'p123'], ['c3', 'p123'],
            ['c2', 'p789'], ['c3', 'p789'],
        ]);

        $this->assertSame([
            ['productId' => 'p123', 'productNumber' => '123', 'count' => 3],
            ['productId' => 'p789', 'productNumber' => '789', 'count' => 2],
            ['productId' => 'p456', 'productNumber' => '456', 'count' => 1],
        ], $report->products);
    }

    public function testProductsWithEqualCountAreSortedByProductNumber(): void
    {
        $report = $this->calculate([['c1', 'p789'], ['c1', 'p123'], ['c1', 'p456']]);

        $this->assertSame(['123', '456', '789'], array_column($report->products, 'productNumber'));
    }

    public function testCustomersAreListedWithSortedProductNumbers(): void
    {
        $report = $this->calculate([
            ['c1', 'p789'], ['c1', 'p123'],
            ['c2', 'p456'],
        ]);

        $this->assertSame([
            [
                'customerId' => 'c2',
                'customerNumber' => 'K-2',
                'addedAt' => null,
                'updatedAt' => null,
                'productNumbers' => ['456'],
                'products' => [['productId' => 'p456', 'productNumber' => '456']],
            ],
            [
                'customerId' => 'c1',
                'customerNumber' => 'K-10',
                'addedAt' => null,
                'updatedAt' => null,
                'productNumbers' => ['123', '789'],
                'products' => [
                    ['productId' => 'p123', 'productNumber' => '123'],
                    ['productId' => 'p789', 'productNumber' => '789'],
                ],
            ],
        ], $report->customers);
    }

    public function testEntriesWithUnknownProductOrCustomerAreIgnored(): void
    {
        $report = $this->calculate([
            ['c1', 'p123'],
            ['c1', 'deleted-product'],
            ['deleted-customer', 'p123'],
        ]);

        $this->assertSame(1, $report->filledWishlists);
        $this->assertSame(1.0, $report->averageProducts);
        $this->assertSame(1, $report->products[0]['count']);
    }

    public function testCustomerAddedAtIsTheFirstSaveAndUpdatedAtTheLatestChange(): void
    {
        $firstAdd = new \DateTimeImmutable('2024-01-10T09:00:00+00:00');
        $laterAdd = new \DateTimeImmutable('2024-03-02T15:30:00+00:00');
        $lastUpdate = new \DateTimeImmutable('2024-04-01T11:00:00+00:00');

        $report = (new WishlistStatsCalculator())->calculate(
            [
                ['customerId' => 'c1', 'productId' => 'p123', 'addedAt' => $firstAdd, 'updatedAt' => $firstAdd],
                ['customerId' => 'c1', 'productId' => 'p456', 'addedAt' => $laterAdd, 'updatedAt' => $lastUpdate],
                ['customerId' => 'c1', 'productId' => 'p123', 'addedAt' => $laterAdd],
                ['customerId' => 'c2', 'productId' => 'p456', 'addedAt' => $firstAdd],
            ],
            self::PRODUCT_NUMBERS,
            self::CUSTOMER_NUMBERS,
        );

        $this->assertSame($firstAdd->format(\DateTimeInterface::ATOM), $report->customers[1]['addedAt']);
        $this->assertSame($lastUpdate->format(\DateTimeInterface::ATOM), $report->customers[1]['updatedAt']);
        $this->assertSame($firstAdd->format(\DateTimeInterface::ATOM), $report->customers[0]['addedAt']);
        $this->assertSame($firstAdd->format(\DateTimeInterface::ATOM), $report->customers[0]['updatedAt']);
    }

    /**
     * @param list<array{string, string}> $pairs customerId, productId
     */
    private function calculate(array $pairs): WishlistReport
    {
        $entries = array_map(
            static fn (array $pair): array => ['customerId' => $pair[0], 'productId' => $pair[1]],
            $pairs,
        );

        return (new WishlistStatsCalculator())->calculate($entries, self::PRODUCT_NUMBERS, self::CUSTOMER_NUMBERS);
    }
}
