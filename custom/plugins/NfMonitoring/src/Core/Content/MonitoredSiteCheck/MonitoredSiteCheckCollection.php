<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSiteCheck;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<MonitoredSiteCheckEntity>
 */
class MonitoredSiteCheckCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return MonitoredSiteCheckEntity::class;
    }
}
