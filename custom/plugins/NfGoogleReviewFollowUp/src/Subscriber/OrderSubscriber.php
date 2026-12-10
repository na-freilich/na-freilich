<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Subscriber;

use Nf\GoogleReviewFollowUp\Service\OrderReviewConsentService;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class OrderSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderReviewConsentService $orderReviewConsentService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutOrderPlacedEvent::class => 'onOrderPlaced',
        ];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->orderReviewConsentService->storeConsent($event);
    }
}
