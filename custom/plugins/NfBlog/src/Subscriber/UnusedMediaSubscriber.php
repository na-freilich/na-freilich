<?php declare(strict_types=1);

namespace NaFreilich\Blog\Subscriber;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Content\Media\Event\UnusedMediaSearchEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Protects images used by the blog from "media:delete-unused".
 */
class UnusedMediaSubscriber implements EventSubscriberInterface
{
    private const MEDIA_COLUMNS = [
        ['nf_blog_post', 'cover_media_id'],
        ['nf_blog_post', 'teaser_media_id'],
        ['nf_blog_author', 'avatar_media_id'],
        ['nf_blog_post_section', 'media_id'],
        ['nf_blog_post_media', 'media_id'],
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [UnusedMediaSearchEvent::class => 'onUnusedMediaSearch'];
    }

    public function onUnusedMediaSearch(UnusedMediaSearchEvent $event): void
    {
        $candidates = $event->getUnusedIds();
        if ($candidates === []) {
            return;
        }

        $queries = array_map(
            static fn (array $column) => sprintf(
                'SELECT LOWER(HEX(`%2$s`)) AS id FROM `%1$s` WHERE `%2$s` IN (:ids)',
                $column[0],
                $column[1]
            ),
            self::MEDIA_COLUMNS
        );

        $used = $this->connection->fetchFirstColumn(
            implode(' UNION ', $queries),
            ['ids' => Uuid::fromHexToBytesList($candidates)],
            ['ids' => ArrayParameterType::BINARY]
        );

        if ($used !== []) {
            $event->markAsUsed(array_values(array_unique(array_map('strval', $used))));
        }
    }
}
