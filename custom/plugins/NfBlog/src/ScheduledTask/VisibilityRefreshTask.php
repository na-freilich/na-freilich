<?php declare(strict_types=1);

namespace NaFreilich\Blog\ScheduledTask;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Scheduled posts become visible (or expire) at a point in time no write event marks.
 * This task invalidates the blog cache when such a point has just passed.
 */
class VisibilityRefreshTask extends ScheduledTask
{
    public const INTERVAL = 600;

    public static function getTaskName(): string
    {
        return 'nf_blog.visibility_refresh';
    }

    public static function getDefaultInterval(): int
    {
        return self::INTERVAL;
    }
}
