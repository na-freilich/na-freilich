<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Service;

use Nf\GoogleReviewFollowUp\Checkout\OrderReviewCustomFields;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

final class OrderReviewConsentService
{
    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly CheckoutConsentReader $checkoutConsentReader,
        private readonly FollowUpScheduleService $followUpScheduleService,
        private readonly EntityRepository $orderRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function storeConsent(CheckoutOrderPlacedEvent $event): void
    {
        $order = $event->getOrder();
        $consent = $this->checkoutConsentReader->read($event->getSalesChannelId());

        $customFields = $order->getCustomFields() ?? [];
        $customFields[OrderReviewCustomFields::TOS_ACCEPTED] = $consent->tosAccepted;
        $customFields[OrderReviewCustomFields::NEWSLETTER_SUBSCRIBED] = $consent->newsletterSubscribed;
        $customFields[OrderReviewCustomFields::REVIEW_ELIGIBLE] = $consent->isReviewEligible();

        if (!$this->isTruthy($customFields[OrderReviewCustomFields::REVIEW_SENT] ?? false)) {
            $customFields[OrderReviewCustomFields::REVIEW_SENT] = false;
        }

        try {
            $this->orderRepository->update([[
                'id' => $order->getId(),
                'customFields' => $customFields,
            ]], $event->getContext());
        } catch (\Throwable $exception) {
            $this->logger->error('Could not store Google review consent on order {orderId}.', [
                'orderId' => $order->getId(),
                'exception' => $exception,
            ]);
        }

        $order->setCustomFields($customFields);
        $this->followUpScheduleService->createForPlacedOrder($order, $event->getContext());
    }

    private function isTruthy(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
