<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1791936000CreateGoogleReviewFollowUpTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1791936000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `nf_google_review_follow_up` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `order_version_id` BINARY(16) NOT NULL,
                `send_at` DATETIME(3) NULL,
                `triggered_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.nf_google_review_follow_up.order` (`order_id`, `order_version_id`),
                KEY `idx.nf_google_review_follow_up.send_at` (`send_at`, `triggered_at`),
                CONSTRAINT `fk.nf_google_review_follow_up.order_id`
                    FOREIGN KEY (`order_id`, `order_version_id`)
                    REFERENCES `order` (`id`, `version_id`)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
