<?php declare(strict_types=1);

namespace Nf\Monitoring\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1792600000CreateMonitoredSiteTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1792600000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `nf_monitored_site` (
                `id` BINARY(16) NOT NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `name` VARCHAR(255) NOT NULL,
                `base_url` VARCHAR(512) NOT NULL,
                `auth_type` VARCHAR(32) NOT NULL,
                `access_key` VARCHAR(255) NOT NULL,
                `secret_access_key` VARCHAR(255) NULL,
                `last_status` VARCHAR(32) NULL,
                `last_http_status` INT NULL,
                `last_message` LONGTEXT NULL,
                `last_checked_at` DATETIME(3) NULL,
                `alert_sent` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.nf_monitored_site.due` (`active`, `last_checked_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
