<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Core\Flow;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\LanguageAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

final class GoogleReviewFollowUpDueEvent extends Event implements FlowEventAware, OrderAware, MailAware, LanguageAware, SalesChannelAware
{
    public const string EVENT_NAME = 'nf_google_review_follow_up.review_due';

    public const string GOOGLE_REVIEW_URL = 'googleReviewUrl';

    public function __construct(
        private readonly OrderEntity $order,
        private readonly Context $context,
        private readonly MailRecipientStruct $mailRecipientStruct,
        private readonly string $googleReviewUrl,
    ) {
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add(OrderAware::ORDER, new EntityType(OrderDefinition::class));
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrder(): OrderEntity
    {
        return $this->order;
    }

    public function getOrderId(): string
    {
        return $this->order->getId();
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return $this->mailRecipientStruct;
    }

    public function getSalesChannelId(): string
    {
        return $this->order->getSalesChannelId();
    }

    public function getLanguageId(): ?string
    {
        return $this->order->getLanguageId();
    }

    public function getGoogleReviewUrl(): string
    {
        return $this->googleReviewUrl;
    }
}
