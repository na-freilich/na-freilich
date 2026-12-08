<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @internal
 */
class Migration1779959400FinishPageHardening extends MigrationStep
{
    private const REFERRAL_TYPES = ['friend_promo', 'owner_promo'];

    public function getCreationTimestamp(): int
    {
        return 1779959400;
    }

    public function update(Connection $connection): void
    {
        $this->hardenReferralPromotions($connection);
        $this->addOrderVersionAndUniques($connection);
    }

    private function hardenReferralPromotions(Connection $connection): void
    {
        $promotionIds = $this->findReferralPromotionIds($connection);

        if ($promotionIds === []) {
            return;
        }

        $connection->executeStatement(
            'UPDATE `promotion`
             SET `max_redemptions_global` = NULL,
                 `max_redemptions_per_customer` = 1
             WHERE `id` IN (:ids)',
            ['ids' => $promotionIds],
            ['ids' => ArrayParameterType::BINARY]
        );

        $languageIds = $connection->fetchFirstColumn('SELECT `id` FROM `language`');
        foreach ($promotionIds as $promotionId) {
            $type = $this->referralTypeForPromotion($connection, $promotionId);
            if ($type === null) {
                continue;
            }

            $baseName = $connection->fetchOne(
                'SELECT `name` FROM `promotion_translation` WHERE `promotion_id` = :id ORDER BY `language_id` ASC LIMIT 1',
                ['id' => $promotionId]
            );
            if (!\is_string($baseName) || $baseName === '') {
                $baseName = $type;
            }

            foreach ($languageIds as $languageId) {
                $existing = $connection->fetchAssociative(
                    'SELECT `name`, `custom_fields` FROM `promotion_translation`
                     WHERE `promotion_id` = :pid AND `language_id` = :lid',
                    ['pid' => $promotionId, 'lid' => $languageId]
                );

                $custom = [];
                if (\is_array($existing) && isset($existing['custom_fields']) && \is_string($existing['custom_fields']) && $existing['custom_fields'] !== '') {
                    $decoded = json_decode($existing['custom_fields'], true);
                    if (\is_array($decoded)) {
                        $custom = $decoded;
                    }
                }
                $custom['referral_type'] = $type;
                $encoded = json_encode($custom, \JSON_THROW_ON_ERROR);

                if ($existing === false) {
                    $connection->insert('promotion_translation', [
                        'promotion_id' => $promotionId,
                        'language_id' => $languageId,
                        'name' => $baseName,
                        'custom_fields' => $encoded,
                        'created_at' => (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                    ]);
                } else {
                    $connection->executeStatement(
                        'UPDATE `promotion_translation`
                         SET `custom_fields` = :fields
                         WHERE `promotion_id` = :pid AND `language_id` = :lid',
                        ['fields' => $encoded, 'pid' => $promotionId, 'lid' => $languageId]
                    );
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function findReferralPromotionIds(Connection $connection): array
    {
        $ids = [];
        foreach (self::REFERRAL_TYPES as $type) {
            $found = $connection->fetchFirstColumn(
                "SELECT DISTINCT `promotion_id` FROM `promotion_translation`
                 WHERE JSON_UNQUOTE(JSON_EXTRACT(`custom_fields`, '$.referral_type')) = :type",
                ['type' => $type]
            );
            foreach ($found as $id) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function referralTypeForPromotion(Connection $connection, string $promotionId): ?string
    {
        foreach (self::REFERRAL_TYPES as $type) {
            $match = $connection->fetchOne(
                "SELECT 1 FROM `promotion_translation`
                 WHERE `promotion_id` = :id
                   AND JSON_UNQUOTE(JSON_EXTRACT(`custom_fields`, '$.referral_type')) = :type
                 LIMIT 1",
                ['id' => $promotionId, 'type' => $type]
            );
            if ($match) {
                return $type;
            }
        }

        return null;
    }

    private function addOrderVersionAndUniques(Connection $connection): void
    {
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);

        $this->ensureOrderVersionColumn($connection, 'nf_post_purchase_answer', 'fk.nf_post_purchase_answer.order_id', 'fk.nf_post_purchase_answer.order', $live, true);
        $this->ensureOrderVersionColumn($connection, 'nf_promotion_order_code', 'fk.referral_order_codes.order_id', 'fk.nf_promotion_order_code.order', $live, true);
        $this->ensureOrderVersionColumn($connection, 'nf_upselling_order_timer', 'fk.nf_upsell.order_id', 'fk.nf_upsell.order', $live, true);

        $this->dedupeByOrderId($connection, 'nf_promotion_order_code');
        $this->addUniqueIfMissing($connection, 'nf_promotion_order_code', 'uniq.nf_promotion_order_code.order_id', '`order_id`');

        $this->dedupeByOrderId($connection, 'nf_upselling_order_timer');
        $this->addUniqueIfMissing($connection, 'nf_upselling_order_timer', 'uniq.nf_upselling_order_timer.order_id', '`order_id`');
    }

    private function ensureOrderVersionColumn(
        Connection $connection,
        string $table,
        string $oldFk,
        string $newFk,
        string $liveVersion,
        bool $cascadeDelete
    ): void {
        if (!$this->pluginTableExists($connection, $table)) {
            return;
        }

        $this->dropForeignKeyIfExists($connection, $table, $oldFk);
        $this->dropForeignKeyIfExists($connection, $table, $newFk);

        if (!$this->columnExists($connection, $table, 'order_version_id')) {
            $connection->executeStatement(
                sprintf(
                    'ALTER TABLE `%s` ADD COLUMN `order_version_id` BINARY(16) NULL AFTER `order_id`',
                    $table
                )
            );
        }

        $connection->executeStatement(
            sprintf('UPDATE `%s` SET `order_version_id` = :live WHERE `order_version_id` IS NULL', $table),
            ['live' => $liveVersion]
        );

        $connection->executeStatement(
            sprintf(
                'UPDATE `%s` AS plugin
                 INNER JOIN `order` AS o ON o.`id` = plugin.`order_id` AND o.`version_id` = :live
                 SET plugin.`order_version_id` = o.`version_id`
                 WHERE plugin.`order_id` IS NOT NULL',
                $table
            ),
            ['live' => $liveVersion]
        );

        $connection->executeStatement(
            sprintf(
                'UPDATE `%s` AS plugin
                 INNER JOIN `order` AS o ON o.`id` = plugin.`order_id`
                 SET plugin.`order_version_id` = o.`version_id`
                 WHERE plugin.`order_id` IS NOT NULL
                   AND NOT EXISTS (
                       SELECT 1 FROM `order` AS o2
                       WHERE o2.`id` = plugin.`order_id` AND o2.`version_id` = :live
                   )',
                $table
            ),
            ['live' => $liveVersion]
        );

        $connection->executeStatement(
            sprintf(
                'DELETE plugin FROM `%s` AS plugin
                 WHERE plugin.`order_id` IS NOT NULL
                   AND NOT EXISTS (
                       SELECT 1 FROM `order` AS o
                       WHERE o.`id` = plugin.`order_id` AND o.`version_id` = plugin.`order_version_id`
                   )',
                $table
            )
        );

        $connection->executeStatement(
            sprintf('ALTER TABLE `%s` MODIFY `order_version_id` BINARY(16) NOT NULL', $table)
        );

        $onDelete = $cascadeDelete ? 'CASCADE' : 'SET NULL';
        $fkExists = $connection->fetchOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table
               AND CONSTRAINT_NAME = :name
               AND CONSTRAINT_TYPE = \'FOREIGN KEY\'',
            ['table' => $table, 'name' => $newFk]
        );
        if (!$fkExists) {
            $connection->executeStatement(
                sprintf(
                    'ALTER TABLE `%s`
                     ADD CONSTRAINT `%s` FOREIGN KEY (`order_id`, `order_version_id`)
                         REFERENCES `order` (`id`, `version_id`) ON DELETE %s ON UPDATE CASCADE',
                    $table,
                    $newFk,
                    $onDelete
                )
            );
        }
    }

    private function dedupeByOrderId(Connection $connection, string $table): void
    {
        if (!$this->pluginTableExists($connection, $table)) {
            return;
        }

        $duplicates = $connection->fetchAllAssociative(
            sprintf(
                'SELECT HEX(`order_id`) AS order_hex, COUNT(*) AS c
                 FROM `%s`
                 WHERE `order_id` IS NOT NULL
                 GROUP BY `order_id`
                 HAVING c > 1',
                $table
            )
        );

        foreach ($duplicates as $row) {
            $orderId = Uuid::fromHexToBytes(strtolower((string) $row['order_hex']));
            $ids = $connection->fetchFirstColumn(
                sprintf('SELECT `id` FROM `%s` WHERE `order_id` = :oid ORDER BY `created_at` ASC, `id` ASC', $table),
                ['oid' => $orderId]
            );
            array_shift($ids);
            foreach ($ids as $id) {
                $connection->delete($table, ['id' => $id]);
            }
        }
    }

    private function addUniqueIfMissing(Connection $connection, string $table, string $indexName, string $columns): void
    {
        $exists = $connection->fetchOne(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :name
             LIMIT 1',
            ['table' => $table, 'name' => $indexName]
        );
        if ($exists) {
            return;
        }

        $connection->executeStatement(
            sprintf('ALTER TABLE `%s` ADD UNIQUE KEY `%s` (%s)', $table, $indexName, $columns)
        );
    }



    protected function columnExists(Connection $connection, string $table, string $column): bool
    {
        $name = $connection->fetchOne(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table
               AND COLUMN_NAME = :column',
            ['table' => $table, 'column' => $column]
        );

        return \is_string($name);
    }

    private function pluginTableExists(Connection $connection, string $table): bool
    {
        $name = $connection->fetchOne(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table',
            ['table' => $table]
        );

        return \is_string($name);
    }

}
