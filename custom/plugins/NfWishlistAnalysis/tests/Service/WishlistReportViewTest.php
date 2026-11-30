<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Tests\Service;

use Nf\WishlistAnalysis\Service\WishlistReport;
use Nf\WishlistAnalysis\Service\WishlistReportView;
use PHPUnit\Framework\TestCase;

class WishlistReportViewTest extends TestCase
{
    public function testOverviewPaginatesProductsAndRoundsAverage(): void
    {
        $view = new WishlistReportView();
        $payload = $view->overview($this->report(), 2, 2);

        $this->assertSame(2, $payload['filledWishlists']);
        $this->assertSame(1.33, $payload['averageProducts']);
        $this->assertSame(3, $payload['products']['total']);
        $this->assertSame(2, $payload['products']['page']);
        $this->assertSame(2, $payload['products']['limit']);
        $this->assertSame(['789'], array_column($payload['products']['items'], 'productNumber'));
    }

    public function testCustomersAreFilteredByCustomerNumber(): void
    {
        $view = new WishlistReportView();
        $payload = $view->customers($this->report(), 1, 25, 'k-2');

        $this->assertSame(1, $payload['total']);
        $this->assertSame('K-20', $payload['items'][0]['customerNumber']);
        $this->assertSame(['123'], $payload['items'][0]['productNumbers']);
    }

    public function testEmptyPageReturnsEmptyItems(): void
    {
        $payload = (new WishlistReportView())->customers($this->report(), 9, 25, '');

        $this->assertSame(2, $payload['total']);
        $this->assertSame([], $payload['items']);
    }

    private function report(): WishlistReport
    {
        return new WishlistReport(
            2,
            4 / 3,
            [
                ['productId' => 'p1', 'productNumber' => '123', 'count' => 2],
                ['productId' => 'p2', 'productNumber' => '456', 'count' => 1],
                ['productId' => 'p3', 'productNumber' => '789', 'count' => 1],
            ],
            [
                ['customerId' => 'c2', 'customerNumber' => 'K-20', 'productNumbers' => ['123'], 'products' => [['productId' => 'p1', 'productNumber' => '123']]],
                ['customerId' => 'c1', 'customerNumber' => 'K-10', 'productNumbers' => ['123', '456', '789'], 'products' => []],
            ],
        );
    }
}
