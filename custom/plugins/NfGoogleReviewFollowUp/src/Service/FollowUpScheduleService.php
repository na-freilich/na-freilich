<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nf\GoogleReviewFollowUp\Checkout\PluginConfig;
use Nf\GoogleReviewFollowUp\Core\Content\GoogleReviewFollowUp\GoogleReviewFollowUpCollection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class FollowUpScheduleService
{    private const array DELIVERY_STATES = [
        'open',
        'shipped_partially',
        'shipped',
        'returned_partially',
        'returned',
        'cancelled',
    ];

    /**
     * @param EntityRepository<GoogleReviewFollowUpCollection> $followUpRepository
     * @param EntityRepository<OrderDeliveryCollection> $deliveryRepository
     */
    public function __construct(
        private readonly EntityRepository $followUpRepository,
        private readonly EntityRepository $deliveryRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function createForPlacedOrder(OrderEntity $order, Context $context): void
    {
        $versionId = $order->getVersionId() ?? Defaults::LIVE_VERSION;
        $payload = [
            'id' => Uuid::randomHex(),
            'orderId' => $order->getId(),
            'orderVersionId' => $versionId,
        ];

        if ($this->deliveryMatches($order, $this->configuredState($order->getSalesChannelId()), $context)) {
            $payload['sendAt'] = $this->dueAt($order->getSalesChannelId());
        }

        try {
            $this->followUpRepository->create([$payload], $context);
        } catch (\Throwable $exception) {
            if ($this->isDuplicate($exception)) {
                return;
            }

            $this->logger->error('Could not store the Google review follow-up for order {orderId}.', [
                'orderId' => $order->getId(),
                'exception' => $exception,
            ]);
        }
    }

    public function onDeliveryTransition(StateMachineTransitionEvent $event): void
    {
        if ($event->getEntityName() !== OrderDeliveryDefinition::ENTITY_NAME) {
            return;
        }

        if (!\in_array($event->getToPlace()->getTechnicalName(), self::DELIVERY_STATES, true)) {
            return;
        }

        $criteria = new Criteria([$event->getEntityId()]);
        $criteria->addAssociation('order');
        $delivery = $this->deliveryRepository->search($criteria, $event->getContext())->first();

        if (!$delivery instanceof OrderDeliveryEntity || $delivery->getOrderId() === '') {
            return;
        }

        $salesChannelId = $delivery->getOrder()?->getSalesChannelId();
        if ($event->getToPlace()->getTechnicalName() !== $this->configuredState($salesChannelId)) {
            return;
        }

        $dueAt = $this->dueAt($salesChannelId);
        $this->connection->executeStatement(
            'UPDATE nf_google_review_follow_up
             SET send_at = :sendAt, updated_at = :updatedAt
             WHERE order_id = :orderId
               AND order_version_id = :orderVersionId
               AND send_at IS NULL',
            [
                'sendAt' => $dueAt->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'updatedAt' => $dueAt->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'orderId' => Uuid::fromHexToBytes($delivery->getOrderId()),
                'orderVersionId' => Uuid::fromHexToBytes($delivery->getOrderVersionId()),
            ],
        );
    }

    private function deliveryMatches(OrderEntity $order, string $technicalName, Context $context): bool
    {
        $deliveries = $order->getDeliveries();
        if ($deliveries !== null) {
            $sawState = false;
            foreach ($deliveries as $delivery) {
                $state = $delivery->getStateMachineState();
                if ($state === null) {
                    continue;
                }

                $sawState = true;
                if ($state->getTechnicalName() === $technicalName) {
                    return true;
                }
            }

            if ($sawState) {
                return false;
            }
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $order->getId()));
        $criteria->addAssociation('stateMachineState');

        foreach ($this->deliveryRepository->search($criteria, $context) as $delivery) {
            if ($delivery->getStateMachineState()?->getTechnicalName() === $technicalName) {
                return true;
            }
        }

        return false;
    }

    private function configuredState(?string $salesChannelId): string
    {
        $configured = $this->systemConfigService->getString(PluginConfig::DELIVERY_STATE, $salesChannelId);

        if (\in_array($configured, self::DELIVERY_STATES, true)) {
            return $configured;
        }

        return PluginConfig::DEFAULT_DELIVERY_STATE;
    }

    private function dueAt(?string $salesChannelId): \DateTimeImmutable
    {
        $configured = $this->systemConfigService->get(PluginConfig::DELAY_DAYS, $salesChannelId);
        $days = \is_numeric($configured) ? max(0, (int) $configured) : 7;

        return $this->clock->now()->modify(\sprintf('+%d days', $days));
    }

    private function isDuplicate(\Throwable $exception): bool
    {
        $current = $exception;
        while ($current !== null) {
            if ($current instanceof UniqueConstraintViolationException) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
