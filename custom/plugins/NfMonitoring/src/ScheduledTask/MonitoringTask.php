<?php declare(strict_types=1);

namespace Nf\Monitoring\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

final class MonitoringTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'nf.monitoring.health_check';
    }

    public static function getDefaultInterval(): int
    {
        return self::MINUTELY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
