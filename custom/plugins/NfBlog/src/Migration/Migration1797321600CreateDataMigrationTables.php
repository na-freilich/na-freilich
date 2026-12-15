<?php declare(strict_types=1);

namespace NaFreilich\Blog\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Tables of the data migration (import from other blog plugins):
 * the history of import runs and the mapping "record in the source => record in the blog".
 */
class Migration1797321600CreateDataMigrationTables extends MigrationStep
{
    private const TABLE_OPTIONS = 'ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci';

    public function getCreationTimestamp(): int
    {
        return 1797321600;
    }

    public function update(Connection $connection): void
    {
        $options = self::TABLE_OPTIONS;

        $connection->executeStatement(<<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_migration_run` (
                `id` BINARY(16) NOT NULL,
                `source` VARCHAR(64) NOT NULL,
                `source_version` VARCHAR(64) NULL,
                `status` VARCHAR(16) NOT NULL,
                `options` JSON NULL,
                `result` JSON NULL,
                `warnings` JSON NULL,
                `user_id` BINARY(16) NULL,
                `started_at` DATETIME(3) NOT NULL,
                `finished_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.nf_blog_migration_run.source` (`source`, `started_at`),
                CONSTRAINT `json.nf_blog_migration_run.options` CHECK (JSON_VALID(`options`)),
                CONSTRAINT `json.nf_blog_migration_run.result` CHECK (JSON_VALID(`result`)),
                CONSTRAINT `json.nf_blog_migration_run.warnings` CHECK (JSON_VALID(`warnings`)),
                CONSTRAINT `fk.nf_blog_migration_run.user_id` FOREIGN KEY (`user_id`)
                    REFERENCES `user` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL);

        $connection->executeStatement(<<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_migration_mapping` (
                `id` BINARY(16) NOT NULL,
                `source` VARCHAR(64) NOT NULL,
                `entity` VARCHAR(32) NOT NULL,
                `source_id` VARCHAR(191) NOT NULL,
                `target_id` BINARY(16) NOT NULL,
                `run_id` BINARY(16) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.nf_blog_migration_mapping.source_id` (`source`, `entity`, `source_id`),
                KEY `idx.nf_blog_migration_mapping.target_id` (`entity`, `target_id`),
                CONSTRAINT `fk.nf_blog_migration_mapping.run_id` FOREIGN KEY (`run_id`)
                    REFERENCES `nf_blog_migration_run` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
