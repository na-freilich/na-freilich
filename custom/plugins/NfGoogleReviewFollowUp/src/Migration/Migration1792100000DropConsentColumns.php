<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1792100000DropConsentColumns extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1792100000;
    }

    public function update(Connection $connection): void
    {
        foreach (['tos_accepted', 'newsletter_subscribed'] as $column) {
            if (!$this->columnExists($connection, 'nf_google_review_follow_up', $column)) {
                continue;
            }

            $connection->executeStatement(
                'ALTER TABLE `nf_google_review_follow_up` DROP COLUMN `' . $column . '`',
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
