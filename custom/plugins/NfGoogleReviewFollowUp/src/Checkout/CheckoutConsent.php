<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Checkout;

final readonly class CheckoutConsent
{
    public function __construct(
        public bool $tosAccepted,
        public bool $newsletterSubscribed,
    ) {
    }

    /**
     * The follow-up is created when the terms were accepted.
     * The newsletter choice is stored, but it does not decide whether a row is created.
     */
    public function isReviewEligible(): bool
    {
        return $this->tosAccepted;
    }
}
