<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Checkout;

final class OrderReviewCustomFields
{
    public const string TOS_ACCEPTED = 'custom_tos_accepted';

    public const string NEWSLETTER_SUBSCRIBED = 'custom_newsletter_subscribed';

    public const string REVIEW_ELIGIBLE = 'custom_review_eligible';

    public const string REVIEW_SENT = 'custom_product_review_sent';

    private function __construct()
    {
    }
}
