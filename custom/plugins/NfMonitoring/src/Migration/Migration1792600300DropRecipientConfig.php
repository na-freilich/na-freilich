<?php declare(strict_types=1);

namespace Nf\Monitoring\Migration;

use Doctrine\DBAL\Connection;
use Nf\Monitoring\Mail\MonitoringMailTemplate;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1792600300DropRecipientConfig extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1792600300;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'DELETE FROM system_config WHERE configuration_key = :key',
            ['key' => 'NfMonitoring.config.recipientEmail'],
        );

        $connection->executeStatement(
            'UPDATE flow SET description = :description, updated_at = NOW() WHERE id = :id',
            [
                'description' => 'Wird ausgelöst, wenn ein überwachter Shopware-Shop den System-Health-Check nicht besteht. Den Empfänger legt die E-Mail-Aktion dieses Flows fest.',
                'id' => Uuid::fromHexToBytes(MonitoringMailTemplate::FLOW_ID),
            ],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
