<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Flow;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ScalarValueType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\LanguageAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

final class MonitoredSiteUnhealthyEvent extends Event implements FlowEventAware, MailAware, LanguageAware, SalesChannelAware
{
    public const string EVENT_NAME = 'nf_monitoring.site_unhealthy';

    public const string SITE_NAME = 'monitoredSiteName';

    public const string SITE_URL = 'monitoredSiteUrl';

    public const string HEALTH_MESSAGE = 'healthMessage';

    public const string HTTP_STATUS = 'httpStatus';

    public function __construct(
        private readonly Context $context,
        private readonly string $salesChannelId,
        private readonly ?string $languageId,
        private readonly MailRecipientStruct $mailRecipientStruct,
        private readonly string $monitoredSiteName,
        private readonly string $monitoredSiteUrl,
        private readonly int $httpStatus,
        private readonly string $healthMessage,
    ) {
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add(self::SITE_NAME, new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add(self::SITE_URL, new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add(self::HEALTH_MESSAGE, new ScalarValueType(ScalarValueType::TYPE_STRING))
            ->add(self::HTTP_STATUS, new ScalarValueType(ScalarValueType::TYPE_INT));
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    public function getLanguageId(): ?string
    {
        return $this->languageId;
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return $this->mailRecipientStruct;
    }

    public function getMonitoredSiteName(): string
    {
        return $this->monitoredSiteName;
    }

    public function getMonitoredSiteUrl(): string
    {
        return $this->monitoredSiteUrl;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getHealthMessage(): string
    {
        return $this->healthMessage;
    }
}
