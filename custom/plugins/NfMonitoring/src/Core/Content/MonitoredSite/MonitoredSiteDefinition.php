<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSite;

use Nf\Monitoring\Core\Content\MonitoredSiteCheck\MonitoredSiteCheckDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\AllowEmptyString;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class MonitoredSiteDefinition extends EntityDefinition
{
    public const string ENTITY_NAME = 'nf_monitored_site';

    public const string AUTH_INTEGRATION = 'integration';

    public const string AUTH_STATIC = 'static';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MonitoredSiteEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MonitoredSiteCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        $admin = new ApiAware(AdminApiSource::class);

        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), $admin),
            (new BoolField('active', 'active'))->addFlags(new Required(), $admin),
            (new StringField('name', 'name'))->addFlags(new Required(), $admin),
            (new StringField('base_url', 'baseUrl', 512))->addFlags(new Required(), $admin),
            (new StringField('auth_type', 'authType'))->addFlags(new Required(), $admin),
            (new StringField('access_key', 'accessKey'))->addFlags(new Required(), $admin),
            (new StringField('secret_access_key', 'secretAccessKey'))->addFlags(new AllowEmptyString(), $admin),
            (new StringField('last_status', 'lastStatus', 32))->addFlags($admin),
            (new IntField('last_http_status', 'lastHttpStatus'))->addFlags($admin),
            (new LongTextField('last_message', 'lastMessage'))->addFlags($admin),
            (new DateTimeField('last_checked_at', 'lastCheckedAt'))->addFlags($admin),
            (new BoolField('alert_sent', 'alertSent'))->addFlags($admin),
            new OneToManyAssociationField('checks', MonitoredSiteCheckDefinition::class, 'monitoredSiteId'),
        ]);
    }
}
