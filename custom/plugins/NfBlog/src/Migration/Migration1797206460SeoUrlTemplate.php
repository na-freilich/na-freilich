<?php declare(strict_types=1);

namespace NaFreilich\Blog\Migration;

use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Seo\PostSeoUrlRoute;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Registers the default SEO URL template for blog posts (editable in Settings > SEO).
 */
class Migration1797206460SeoUrlTemplate extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797206460;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM `seo_url_template` WHERE `route_name` = :route AND `sales_channel_id` IS NULL',
            ['route' => PostSeoUrlRoute::ROUTE_NAME]
        );

        if ($exists) {
            return;
        }

        $connection->insert('seo_url_template', [
            'id' => Uuid::randomBytes(),
            'sales_channel_id' => null,
            'route_name' => PostSeoUrlRoute::ROUTE_NAME,
            'entity_name' => 'nf_blog_post',
            'template' => PostSeoUrlRoute::DEFAULT_TEMPLATE,
            'is_valid' => 1,
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
