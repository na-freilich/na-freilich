<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class GoogleReviewFollowUpTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'nf.google_review_follow_up.dispatch';
    }

    public static function getDefaultInterval(): int
    {
        return self::HOURLY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
