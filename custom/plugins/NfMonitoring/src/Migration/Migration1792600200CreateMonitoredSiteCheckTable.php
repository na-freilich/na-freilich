<?php declare(strict_types=1);

namespace Nf\Monitoring\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1792600200CreateMonitoredSiteCheckTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1792600200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `nf_monitored_site_check` (
                `id` BINARY(16) NOT NULL,
                `monitored_site_id` BINARY(16) NOT NULL,
                `checked_at` DATETIME(3) NOT NULL,
                `healthy` TINYINT(1) NOT NULL DEFAULT 0,
                `http_status` INT NULL,
                `duration_ms` INT NULL,
                `message` LONGTEXT NULL,
                `details` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.nf_monitored_site_check.site_checked` (`monitored_site_id`, `checked_at`),
                CONSTRAINT `fk.nf_monitored_site_check.site` FOREIGN KEY (`monitored_site_id`)
                    REFERENCES `nf_monitored_site` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
