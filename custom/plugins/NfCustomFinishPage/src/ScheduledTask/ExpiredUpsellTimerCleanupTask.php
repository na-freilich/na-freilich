<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

class ExpiredUpsellTimerCleanupTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'nf.custom_finish_page.expired_upsell_timer_cleanup';
    }

    public static function getDefaultInterval(): int
    {
        return 5 * self::MINUTELY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
