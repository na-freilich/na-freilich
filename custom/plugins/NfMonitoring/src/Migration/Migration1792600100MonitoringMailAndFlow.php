<?php declare(strict_types=1);

namespace Nf\Monitoring\Migration;

use Doctrine\DBAL\Connection;
use Nf\Monitoring\Core\Flow\MonitoredSiteUnhealthyEvent;
use Nf\Monitoring\Mail\MonitoringMailTemplate;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1792600100MonitoringMailAndFlow extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1792600100;
    }

    public function update(Connection $connection): void
    {
        $createdAt = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $this->createMailTemplate($connection, $createdAt);
        $this->createFlow($connection, $createdAt);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function createMailTemplate(Connection $connection, string $createdAt): void
    {
        $typeId = Uuid::fromHexToBytes(MonitoringMailTemplate::TYPE_ID);
        $templateId = Uuid::fromHexToBytes(MonitoringMailTemplate::TEMPLATE_ID);

        $typeExists = (bool) $connection->fetchOne(
            'SELECT 1 FROM mail_template_type WHERE technical_name = :name',
            ['name' => MonitoringMailTemplate::TECHNICAL_NAME],
        );
        $templateExists = (bool) $connection->fetchOne(
            'SELECT 1 FROM mail_template WHERE id = :id',
            ['id' => $templateId],
        );

        if ($typeExists && $templateExists) {
            return;
        }

        if (!$typeExists) {
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => MonitoringMailTemplate::TECHNICAL_NAME,
                'available_entities' => json_encode([
                    'salesChannel' => 'sales_channel',
                ], \JSON_THROW_ON_ERROR),
                'created_at' => $createdAt,
            ]);
        }

        if (!$templateExists) {
            $template = [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 0,
                'created_at' => $createdAt,
            ];

            if ($this->columnExists($connection, 'mail_template', 'was_modified_by_user')) {
                $template['was_modified_by_user'] = 0;
            }

            $connection->insert('mail_template', $template);
        }

        /** @var list<array{id: string, code: string}> $languages */
        $languages = $connection->fetchAllAssociative(
            'SELECT language.id AS id, locale.code AS code
             FROM language
             INNER JOIN locale ON locale.id = language.locale_id',
        );

        foreach ($languages as $language) {
            $copy = str_starts_with((string) $language['code'], 'de') ? $this->german() : $this->english();

            $connection->insert('mail_template_type_translation', [
                'mail_template_type_id' => $typeId,
                'language_id' => $language['id'],
                'name' => $copy['typeName'],
                'created_at' => $createdAt,
            ]);

            $connection->insert('mail_template_translation', [
                'mail_template_id' => $templateId,
                'language_id' => $language['id'],
                'sender_name' => '{{ salesChannel.name }}',
                'subject' => $copy['subject'],
                'description' => $copy['description'],
                'content_html' => $copy['html'],
                'content_plain' => $copy['plain'],
                'created_at' => $createdAt,
            ]);
        }
    }

    private function createFlow(Connection $connection, string $createdAt): void
    {
        $flowId = Uuid::fromHexToBytes(MonitoringMailTemplate::FLOW_ID);
        $exists = (bool) $connection->fetchOne(
            'SELECT 1 FROM flow WHERE id = :id',
            ['id' => $flowId],
        );

        if ($exists) {
            return;
        }

        $connection->insert('flow', [
            'id' => $flowId,
            'name' => 'Shop nicht erreichbar',
            'description' => 'Wird ausgelöst, wenn ein überwachter Shopware-Shop den System-Health-Check nicht besteht. Den Empfänger legt die E-Mail-Aktion dieses Flows fest.',
            'event_name' => MonitoredSiteUnhealthyEvent::EVENT_NAME,
            'priority' => 1,
            'active' => 1,
            'invalid' => 0,
            'created_at' => $createdAt,
        ]);

        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(MonitoringMailTemplate::SEQUENCE_ID),
            'flow_id' => $flowId,
            'action_name' => SendMailAction::ACTION_NAME,
            'config' => json_encode([
                'mailTemplateId' => MonitoringMailTemplate::TEMPLATE_ID,
                'mailTemplateTypeId' => MonitoringMailTemplate::TYPE_ID,
                'recipient' => [
                    'data' => [],
                    'type' => 'default',
                ],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $createdAt,
        ]);
    }

    /**
     * @return array{typeName: string, subject: string, description: string, html: string, plain: string}
     */
    private function german(): array
    {
        return [
            'typeName' => 'Shop nicht erreichbar',
            'subject' => 'Shopware-Monitoring: {{ monitoredSiteName }} ist nicht erreichbar',
            'description' => 'Hinweis, wenn ein überwachter Shop den System-Health-Check nicht besteht',
            'html' => <<<'HTML'
<div style="font-family: Arial, sans-serif; font-size: 16px; color: #333333;">
    <p>der überwachte Shopware-Shop <strong>{{ monitoredSiteName }}</strong> hat den System-Health-Check nicht bestanden.</p>
    <p>URL: <a href="{{ monitoredSiteUrl }}">{{ monitoredSiteUrl }}</a></p>
    <p>HTTP-Status: {% if httpStatus > 0 %}{{ httpStatus }}{% else %}keine Antwort{% endif %}</p>
    <pre style="white-space: pre-wrap; font-family: Consolas, monospace; font-size: 14px;">{{ healthMessage }}</pre>
</div>
HTML,
            'plain' => <<<'TEXT'
der überwachte Shopware-Shop {{ monitoredSiteName }} hat den System-Health-Check nicht bestanden.

URL: {{ monitoredSiteUrl }}
HTTP-Status: {% if httpStatus > 0 %}{{ httpStatus }}{% else %}keine Antwort{% endif %}

{{ healthMessage }}
TEXT,
        ];
    }

    /**
     * @return array{typeName: string, subject: string, description: string, html: string, plain: string}
     */
    private function english(): array
    {
        return [
            'typeName' => 'Shop unavailable',
            'subject' => 'Shopware monitoring: {{ monitoredSiteName }} is unavailable',
            'description' => 'Notice when a monitored shop fails the system health check',
            'html' => <<<'HTML'
<div style="font-family: Arial, sans-serif; font-size: 16px; color: #333333;">
    <p>The monitored Shopware shop <strong>{{ monitoredSiteName }}</strong> failed the system health check.</p>
    <p>URL: <a href="{{ monitoredSiteUrl }}">{{ monitoredSiteUrl }}</a></p>
    <p>HTTP status: {% if httpStatus > 0 %}{{ httpStatus }}{% else %}no response{% endif %}</p>
    <pre style="white-space: pre-wrap; font-family: Consolas, monospace; font-size: 14px;">{{ healthMessage }}</pre>
</div>
HTML,
            'plain' => <<<'TEXT'
The monitored Shopware shop {{ monitoredSiteName }} failed the system health check.

URL: {{ monitoredSiteUrl }}
HTTP status: {% if httpStatus > 0 %}{{ httpStatus }}{% else %}no response{% endif %}

{{ healthMessage }}
TEXT,
        ];
    }
}
