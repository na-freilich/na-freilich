<?php declare(strict_types=1);

namespace Nf\Monitoring\Tests\Service;

use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteEntity;
use Nf\Monitoring\Core\Flow\MonitoredSiteUnhealthyEvent;
use Nf\Monitoring\Service\RemoteHealthClient;
use Nf\Monitoring\Service\SiteMonitoringService;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class SiteMonitoringServiceTest extends TestCase
{
    public function testAlertLeavesTheRecipientToTheFlow(): void
    {
        $context = Context::createDefaultContext();
        $site = new MonitoredSiteEntity();
        $site->setId(Uuid::randomHex());
        $site->setName('Demo');
        $site->setBaseUrl('not-a-url');
        $site->setAlertSent(false);

        $channel = new SalesChannelEntity();
        $channel->setId(Uuid::randomHex());
        $channel->setLanguageId(Uuid::randomHex());

        $salesChannels = $this->createMock(EntityRepository::class);
        $salesChannels->method('search')->willReturn(new EntitySearchResult(
            SalesChannelDefinition::ENTITY_NAME,
            1,
            new SalesChannelCollection([$channel]),
            null,
            new Criteria(),
            $context,
        ));

        $config = $this->createMock(SystemConfigService::class);
        $config->expects($this->never())->method('getString');

        $captured = null;
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function (object $event, ?string $name = null) use (&$captured): object {
                $captured = $event;
                $this->assertSame(MonitoredSiteUnhealthyEvent::EVENT_NAME, $name);

                return $event;
            });

        $checks = $this->createMock(EntityRepository::class);
        $checks->expects($this->once())->method('create');
        $sites = $this->createMock(EntityRepository::class);
        $sites->expects($this->once())->method('update');

        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-10-27 12:00:00'));

        $service = new SiteMonitoringService(
            $sites,
            $checks,
            new RemoteHealthClient(new MockHttpClient()),
            $config,
            $salesChannels,
            $dispatcher,
            $clock,
            new NullLogger(),
        );

        $service->checkSite($site, $context, true);

        $this->assertInstanceOf(MonitoredSiteUnhealthyEvent::class, $captured);
        $this->assertSame([], $captured->getMailStruct()->getRecipients());
    }
}
