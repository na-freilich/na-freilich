<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Tests\Controller;

use Nf\WishlistAnalysis\Controller\Api\WishlistAnalysisController;
use Nf\WishlistAnalysis\Service\WishlistAnalysisService;
use Nf\WishlistAnalysis\Service\WishlistReport;
use Nf\WishlistAnalysis\Service\WishlistReportView;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class WishlistAnalysisControllerTest extends TestCase
{
    public function testOverviewRejectsInvalidPaging(): void
    {
        $service = $this->createMock(WishlistAnalysisService::class);
        $service->expects($this->never())->method('createReport');

        $response = $this->controller($service)->overview(
            new Request(['page' => '0', 'limit' => '25']),
            Context::createDefaultContext(),
        );

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testCustomersRejectsTooLongTerm(): void
    {
        $service = $this->createMock(WishlistAnalysisService::class);
        $service->expects($this->never())->method('createReport');

        $response = $this->controller($service)->customers(
            new Request(['term' => str_repeat('a', 101)]),
            Context::createDefaultContext(),
        );

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testOverviewReturnsSummaryAndProductPage(): void
    {
        $service = $this->createMock(WishlistAnalysisService::class);
        $service->expects($this->once())
            ->method('createReport')
            ->willReturn(new WishlistReport(
                1,
                1.0,
                [['productId' => 'p1', 'productNumber' => '123', 'count' => 1]],
                [['customerId' => 'c1', 'customerNumber' => '1001', 'productNumbers' => ['123'], 'products' => [['productId' => 'p1', 'productNumber' => '123']]]],
            ));

        $response = $this->controller($service)->overview(new Request(), Context::createDefaultContext());
        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame(1, $payload['filledWishlists']);
        $this->assertEquals(1, $payload['averageProducts']);
        $this->assertSame('123', $payload['products']['items'][0]['productNumber']);
    }

    public function testCustomersPassTermToTheView(): void
    {
        $service = $this->createMock(WishlistAnalysisService::class);
        $service->method('createReport')->willReturn(new WishlistReport(
            2,
            1.0,
            [],
            [
                ['customerId' => 'c1', 'customerNumber' => '1001', 'productNumbers' => ['123'], 'products' => []],
                ['customerId' => 'c2', 'customerNumber' => '2002', 'productNumbers' => ['456'], 'products' => []],
            ],
        ));

        $response = $this->controller($service)->customers(
            new Request(['term' => '200']),
            Context::createDefaultContext(),
        );
        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $this->assertSame(1, $payload['total']);
        $this->assertSame('2002', $payload['items'][0]['customerNumber']);
    }

    private function controller(WishlistAnalysisService $service): WishlistAnalysisController
    {
        return new WishlistAnalysisController($service, new WishlistReportView());
    }
}
