<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * @internal
 */
class Migration1779275747CreatePromotions extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1779275747;
    }

    public function update(Connection $connection): void
    {
        $this->createPromotion(
            $connection,
            'Danke Modul Freund',
            'FRIEND-%s%s%d%s%s',
            'friend_promo',
            5.0,
            'absolute'
        );

        $this->createPromotion(
            $connection,
            'Danke Modul Kunde',
            'SAVE-%s%s%d%s%s',
            'owner_promo',
            10.0,
            'absolute'
        );
    }

    private function createPromotion(
        Connection $connection,
        string $name,
        string $pattern,
        string $referralType,
        float $value,
        string $type
    ): void {
        $existingId = $this->findExistingPromotionId($connection, $referralType, $name);
        if ($existingId !== null) {
            $connection->update('promotion', [
                'max_redemptions_global' => null,
                'max_redemptions_per_customer' => 1,
            ], ['id' => $existingId]);

            return;
        }

        $promotionId = Uuid::randomBytes();

        $connection->insert('promotion', [
            'id' => $promotionId,
            'active' => 1,
            'use_codes' => 1,
            'use_individual_codes' => 1,
            'max_redemptions_global' => null,
            'max_redemptions_per_customer' => 1,
            'exclusive' => 0,
            'priority' => 1,
            'individual_code_pattern' => $pattern,
            'created_at' => (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);

        $languageIds = $connection->fetchFirstColumn('SELECT `id` FROM `language`');
        if ($languageIds === []) {
            $languageIds = [$this->getLanguageIdByCode($connection, 'de-DE')];
        }

        $now = (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $customFields = json_encode(['referral_type' => $referralType], \JSON_THROW_ON_ERROR);

        foreach ($languageIds as $languageId) {
            $exists = $connection->fetchOne(
                'SELECT 1 FROM `promotion_translation` WHERE `promotion_id` = :pid AND `language_id` = :lid',
                ['pid' => $promotionId, 'lid' => $languageId]
            );
            if ($exists) {
                continue;
            }

            $connection->insert('promotion_translation', [
                'promotion_id' => $promotionId,
                'language_id' => $languageId,
                'name' => $name,
                'custom_fields' => $customFields,
                'created_at' => $now,
            ]);
        }

        $connection->insert('promotion_discount', [
            'id' => Uuid::randomBytes(),
            'promotion_id' => $promotionId,
            'scope' => 'cart',
            'type' => $type,
            'value' => $value,
            'consider_advanced_rules' => 0,
            'created_at' => $now,
        ]);

        $salesChannelIds = $connection->fetchAllAssociative(
            'SELECT id FROM sales_channel WHERE type_id = :type',
            ['type' => Uuid::fromHexToBytes(Defaults::SALES_CHANNEL_TYPE_STOREFRONT)]
        );

        foreach ($salesChannelIds as $sc) {
            $connection->insert('promotion_sales_channel', [
                'id' => Uuid::randomBytes(),
                'promotion_id' => $promotionId,
                'sales_channel_id' => $sc['id'],
                'priority' => 1,
                'created_at' => $now,
            ]);
        }
    }

    private function findExistingPromotionId(Connection $connection, string $referralType, string $name): ?string
    {
        $id = $connection->fetchOne(
            "SELECT `promotion_id` FROM `promotion_translation`
             WHERE JSON_UNQUOTE(JSON_EXTRACT(`custom_fields`, '$.referral_type')) = :type
             LIMIT 1",
            ['type' => $referralType]
        );
        if (\is_string($id) && $id !== '') {
            return $id;
        }

        $id = $connection->fetchOne(
            'SELECT `promotion_id` FROM `promotion_translation` WHERE `name` = :name LIMIT 1',
            ['name' => $name]
        );

        return \is_string($id) && $id !== '' ? $id : null;
    }

    private function getLanguageIdByCode(Connection $connection, string $code): string
    {
        return $connection->fetchOne(
            'SELECT `language`.id FROM `language` 
             INNER JOIN `locale` ON `language`.locale_id = `locale`.id 
             WHERE `locale`.code = ?',
            [$code]
        );
    }
}
