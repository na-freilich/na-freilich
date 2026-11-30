<?php declare(strict_types=1);

namespace Nf\Monitoring\Tests\Controller;

use Nf\Monitoring\Controller\Api\MonitoredSiteCheckController;
use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteCollection;
use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteDefinition;
use Nf\Monitoring\Service\RemoteHealthClient;
use Nf\Monitoring\Service\SiteMonitoringService;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class MonitoredSiteCheckControllerTest extends TestCase
{
    public function testInvalidSiteIdIsRejectedBeforeTheRepository(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects($this->never())->method('search');

        $response = $this->controller($repository)->check('not-a-uuid', Context::createDefaultContext());

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testUnknownSiteReturnsNotFound(): void
    {
        $context = Context::createDefaultContext();
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects($this->once())
            ->method('search')
            ->willReturn(new EntitySearchResult(
                MonitoredSiteDefinition::ENTITY_NAME,
                0,
                new MonitoredSiteCollection(),
                null,
                new Criteria(),
                $context,
            ));

        $response = $this->controller($repository)->check(Uuid::randomHex(), $context);

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    private function controller(EntityRepository $repository): MonitoredSiteCheckController
    {
        $monitoring = new SiteMonitoringService(
            $repository,
            $this->createMock(EntityRepository::class),
            new RemoteHealthClient(new MockHttpClient()),
            $this->createMock(SystemConfigService::class),
            $this->createMock(EntityRepository::class),
            $this->createMock(EventDispatcherInterface::class),
            $this->createMock(ClockInterface::class),
            $this->createMock(LoggerInterface::class),
        );

        return new MonitoredSiteCheckController($repository, $monitoring);
    }
}
