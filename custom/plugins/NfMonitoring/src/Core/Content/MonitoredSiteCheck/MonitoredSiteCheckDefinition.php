<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSiteCheck;

use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class MonitoredSiteCheckDefinition extends EntityDefinition
{
    public const string ENTITY_NAME = 'nf_monitored_site_check';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MonitoredSiteCheckEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MonitoredSiteCheckCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        $admin = new ApiAware(AdminApiSource::class);

        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), $admin),
            (new FkField('monitored_site_id', 'monitoredSiteId', MonitoredSiteDefinition::class))->addFlags(new Required(), $admin),
            (new DateTimeField('checked_at', 'checkedAt'))->addFlags(new Required(), $admin),
            (new BoolField('healthy', 'healthy'))->addFlags(new Required(), $admin),
            (new IntField('http_status', 'httpStatus'))->addFlags($admin),
            (new IntField('duration_ms', 'durationMs'))->addFlags($admin),
            (new LongTextField('message', 'message'))->addFlags($admin),
            (new JsonField('details', 'details'))->addFlags($admin),
            (new ManyToOneAssociationField('site', 'monitored_site_id', MonitoredSiteDefinition::class, 'id', false))->addFlags(new CascadeDelete()),
        ]);
    }
}
