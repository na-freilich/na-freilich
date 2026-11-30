<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Flow\Dispatching\Storer;

use Nf\Monitoring\Core\Flow\MonitoredSiteUnhealthyEvent;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Content\Flow\Dispatching\Storer\FlowStorer;
use Shopware\Core\Framework\Event\FlowEventAware;

final class MonitoringResultStorer extends FlowStorer
{
    public function store(FlowEventAware $event, array $stored): array
    {
        if (!$event instanceof MonitoredSiteUnhealthyEvent || isset($stored[MonitoredSiteUnhealthyEvent::SITE_NAME])) {
            return $stored;
        }

        $stored[MonitoredSiteUnhealthyEvent::SITE_NAME] = $event->getMonitoredSiteName();
        $stored[MonitoredSiteUnhealthyEvent::SITE_URL] = $event->getMonitoredSiteUrl();
        $stored[MonitoredSiteUnhealthyEvent::HEALTH_MESSAGE] = $event->getHealthMessage();
        $stored[MonitoredSiteUnhealthyEvent::HTTP_STATUS] = $event->getHttpStatus();

        return $stored;
    }

    public function restore(StorableFlow $storable): void
    {
        if (!$storable->hasStore(MonitoredSiteUnhealthyEvent::SITE_NAME)) {
            return;
        }

        $storable->setData(MonitoredSiteUnhealthyEvent::SITE_NAME, $storable->getStore(MonitoredSiteUnhealthyEvent::SITE_NAME));
        $storable->setData(MonitoredSiteUnhealthyEvent::SITE_URL, $storable->getStore(MonitoredSiteUnhealthyEvent::SITE_URL));
        $storable->setData(MonitoredSiteUnhealthyEvent::HEALTH_MESSAGE, $storable->getStore(MonitoredSiteUnhealthyEvent::HEALTH_MESSAGE));
        $storable->setData(MonitoredSiteUnhealthyEvent::HTTP_STATUS, $storable->getStore(MonitoredSiteUnhealthyEvent::HTTP_STATUS));
    }
}
