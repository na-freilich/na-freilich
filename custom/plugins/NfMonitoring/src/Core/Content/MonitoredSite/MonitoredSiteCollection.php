<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSite;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<MonitoredSiteEntity>
 */
class MonitoredSiteCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return MonitoredSiteEntity::class;
    }
}
