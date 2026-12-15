<?php declare(strict_types=1);

namespace NaFreilich\Blog\ScheduledTask;

use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Subscriber\CacheInvalidationSubscriber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: VisibilityRefreshTask::class)]
class VisibilityRefreshTaskHandler extends ScheduledTaskHandler
{
    /**
     * Look back a bit further than the interval, so a delayed run does not miss a switch.
     */
    private const WINDOW_SECONDS = VisibilityRefreshTask::INTERVAL * 2;

    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly Connection $connection,
        private readonly CacheInvalidator $cacheInvalidator,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);
        $since = $now->modify(sprintf('-%d seconds', self::WINDOW_SECONDS));

        $switched = $this->connection->fetchOne(
            'SELECT 1 FROM `nf_blog_post`
              WHERE `active` = 1
                AND (`visible_from` BETWEEN :since AND :now OR `visible_until` BETWEEN :since AND :now)
              LIMIT 1',
            [
                'since' => $since->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'now' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]
        );

        if ($switched) {
            $this->cacheInvalidator->invalidate([CacheInvalidationSubscriber::CACHE_TAG], true);
        }
    }
}
