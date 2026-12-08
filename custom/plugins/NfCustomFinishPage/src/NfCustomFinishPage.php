<?php declare(strict_types=1);

namespace Nf\CustomFinishPage;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Kernel;

class NfCustomFinishPage extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = Kernel::getConnection();

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        $connection->executeStatement('DROP TABLE IF EXISTS `nf_upselling_order_timer_product`');
        $connection->executeStatement('DROP TABLE IF EXISTS `nf_upselling_order_timer`');
        $connection->executeStatement('DROP TABLE IF EXISTS `nf_promotion_order_code`');
        $connection->executeStatement('DROP TABLE IF EXISTS `nf_post_purchase_answer`');
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        $this->deactivateReferralPromotions($connection);
    }

    private function deactivateReferralPromotions(Connection $connection): void
    {
        $ids = $connection->fetchFirstColumn(
            "SELECT DISTINCT `promotion_id` FROM `promotion_translation`
             WHERE JSON_UNQUOTE(JSON_EXTRACT(`custom_fields`, '$.referral_type')) IN ('friend_promo', 'owner_promo')"
        );

        if ($ids === []) {
            return;
        }

        $connection->executeStatement(
            'UPDATE `promotion` SET `active` = 0 WHERE `id` IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::BINARY]
        );
    }
}
