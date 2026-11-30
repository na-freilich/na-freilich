<?php declare(strict_types=1);

namespace Nf\Monitoring\Service;

use Nf\Monitoring\Config\PluginConfig;
use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteCollection;
use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteEntity;
use Nf\Monitoring\Core\Content\MonitoredSiteCheck\MonitoredSiteCheckCollection;
use Nf\Monitoring\Core\Flow\MonitoredSiteUnhealthyEvent;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class SiteMonitoringService
{
    private const int BATCH_SIZE = 50;

    /**
     * @param EntityRepository<MonitoredSiteCollection> $siteRepository
     * @param EntityRepository<MonitoredSiteCheckCollection> $checkRepository
     * @param EntityRepository<SalesChannelCollection> $salesChannelRepository
     */
    public function __construct(
        private readonly EntityRepository $siteRepository,
        private readonly EntityRepository $checkRepository,
        private readonly RemoteHealthClient $healthClient,
        private readonly SystemConfigService $systemConfigService,
        private readonly EntityRepository $salesChannelRepository,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function checkDueSites(Context $context): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $dueBefore = $this->clock->now()->modify(\sprintf('-%d minutes', $this->intervalMinutes()));
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
            new EqualsFilter('lastCheckedAt', null),
            new RangeFilter('lastCheckedAt', [
                RangeFilter::LTE => $dueBefore->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]),
        ]));
        $criteria->addSorting(new FieldSorting('lastCheckedAt', FieldSorting::ASCENDING));
        $criteria->setLimit(self::BATCH_SIZE);

        foreach ($this->siteRepository->search($criteria, $context) as $site) {
            if (!$site instanceof MonitoredSiteEntity) {
                continue;
            }

            try {
                $this->checkSite($site, $context, false);
            } catch (\Throwable $exception) {
                $this->logger->error('Monitoring check failed for site {siteId}.', [
                    'siteId' => $site->getId(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    public function checkSite(MonitoredSiteEntity $site, Context $context, bool $forceAlert): void
    {
        $result = $this->healthClient->check($site);
        $checkedAt = $this->clock->now();
        $alertSent = $site->isAlertSent();

        $level = $result->level();
        if ($level !== HealthCheckResult::LEVEL_ERROR) {
            $alertSent = false;
        } elseif ($this->shouldAlert($site, $forceAlert)) {
            $alertSent = $this->dispatchAlert($site, $result, $context) || $site->isAlertSent();
        }

        $this->writeArchive($site, $result, $checkedAt, $context);

        $this->siteRepository->update([[
            'id' => $site->getId(),
            'lastStatus' => $level,
            'lastHttpStatus' => $result->httpStatus ?? 0,
            'lastMessage' => $result->message,
            'lastCheckedAt' => $checkedAt,
            'alertSent' => $alertSent,
        ]], $context);
    }

    private function writeArchive(MonitoredSiteEntity $site, HealthCheckResult $result, \DateTimeInterface $checkedAt, Context $context): void
    {
        try {
            $this->checkRepository->create([[
                'id' => Uuid::randomHex(),
                'monitoredSiteId' => $site->getId(),
                'checkedAt' => $checkedAt,
                'healthy' => $result->healthy,
                'httpStatus' => $result->httpStatus,
                'durationMs' => $result->durationMs,
                'message' => $result->message,
                'details' => [
                    'level' => $result->level(),
                    'checks' => $result->checks,
                ],
            ]], $context);
        } catch (\Throwable $exception) {
            $this->logger->error('Could not archive the monitoring check for site {siteId}.', [
                'siteId' => $site->getId(),
                'exception' => $exception,
            ]);
        }
    }

    private function shouldAlert(MonitoredSiteEntity $site, bool $forceAlert): bool
    {
        if ($forceAlert) {
            return true;
        }

        if ($this->systemConfigService->getBool(PluginConfig::REPEAT_WHILE_UNHEALTHY)) {
            return true;
        }

        return !$site->isAlertSent();
    }

    private function dispatchAlert(MonitoredSiteEntity $site, HealthCheckResult $result, Context $context): bool
    {
        $salesChannel = $this->resolveSalesChannel($context);
        if ($salesChannel === null) {
            $this->logger->error('No active sales channel is available for the monitoring mail of site {siteId}.', [
                'siteId' => $site->getId(),
            ]);

            return false;
        }

        $event = new MonitoredSiteUnhealthyEvent(
            $context,
            $salesChannel['id'],
            $salesChannel['languageId'],
            new MailRecipientStruct([]),
            $site->getName(),
            $result->baseUrl,
            $result->httpStatus ?? 0,
            $result->message,
        );

        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $exception) {
            $this->logger->error('Could not dispatch the monitoring flow for site {siteId}.', [
                'siteId' => $site->getId(),
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }

    private function isEnabled(): bool
    {
        $active = $this->systemConfigService->get(PluginConfig::ACTIVE);

        return $active === null ? true : (bool) $active;
    }

    private function intervalMinutes(): int
    {
        $minutes = $this->systemConfigService->getInt(PluginConfig::INTERVAL_MINUTES);
        if ($minutes < 1) {
            return PluginConfig::DEFAULT_INTERVAL_MINUTES;
        }

        return $minutes;
    }

    /**
     * @return array{id: string, languageId: ?string}|null
     */
    private function resolveSalesChannel(Context $context): ?array
    {
        return $this->findSalesChannel($context, Defaults::SALES_CHANNEL_TYPE_STOREFRONT)
            ?? $this->findSalesChannel($context, null);
    }

    /**
     * @return array{id: string, languageId: ?string}|null
     */
    private function findSalesChannel(Context $context, ?string $typeId): ?array
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        if ($typeId !== null) {
            $criteria->addFilter(new EqualsFilter('typeId', $typeId));
        }
        $criteria->addSorting(new FieldSorting('createdAt', FieldSorting::ASCENDING));
        $criteria->setLimit(1);

        $channel = $this->salesChannelRepository->search($criteria, $context)->first();
        if (!$channel instanceof SalesChannelEntity) {
            return null;
        }

        $languageId = $channel->getLanguageId();

        return [
            'id' => $channel->getId(),
            'languageId' => $languageId !== '' ? $languageId : null,
        ];
    }
}
