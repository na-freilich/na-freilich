<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Core\Flow\Dispatching\Storer;

use Nf\GoogleReviewFollowUp\Core\Flow\GoogleReviewFollowUpDueEvent;
use Shopware\Core\Content\Flow\Dispatching\StorableFlow;
use Shopware\Core\Content\Flow\Dispatching\Storer\FlowStorer;
use Shopware\Core\Framework\Event\FlowEventAware;

final class GoogleReviewUrlStorer extends FlowStorer
{
    public function store(FlowEventAware $event, array $stored): array
    {
        if (!$event instanceof GoogleReviewFollowUpDueEvent || isset($stored[GoogleReviewFollowUpDueEvent::GOOGLE_REVIEW_URL])) {
            return $stored;
        }

        $stored[GoogleReviewFollowUpDueEvent::GOOGLE_REVIEW_URL] = $event->getGoogleReviewUrl();

        return $stored;
    }

    public function restore(StorableFlow $storable): void
    {
        if (!$storable->hasStore(GoogleReviewFollowUpDueEvent::GOOGLE_REVIEW_URL)) {
            return;
        }

        $storable->setData(
            GoogleReviewFollowUpDueEvent::GOOGLE_REVIEW_URL,
            $storable->getStore(GoogleReviewFollowUpDueEvent::GOOGLE_REVIEW_URL),
        );
    }
}
