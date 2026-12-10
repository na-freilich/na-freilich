<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Checkout;

final class PluginConfig
{
    public const string ACTIVE = 'NfGoogleReviewFollowUp.config.active';

    public const string GOOGLE_REVIEW_URL = 'NfGoogleReviewFollowUp.config.googleReviewUrl';

    public const string DELAY_DAYS = 'NfGoogleReviewFollowUp.config.delayDays';

    public const string DELIVERY_STATE = 'NfGoogleReviewFollowUp.config.deliveryState';

    public const string DEFAULT_DELIVERY_STATE = 'shipped';

    private function __construct()
    {
    }
}
