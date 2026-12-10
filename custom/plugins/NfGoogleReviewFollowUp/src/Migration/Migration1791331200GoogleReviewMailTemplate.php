<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Migration;

use Doctrine\DBAL\Connection;
use Nf\GoogleReviewFollowUp\Checkout\GoogleReviewMailTemplate;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1791331200GoogleReviewMailTemplate extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1791331200;
    }

    public function update(Connection $connection): void
    {
        $createdAt = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $typeId = Uuid::fromHexToBytes(GoogleReviewMailTemplate::TYPE_ID);
        $templateId = Uuid::fromHexToBytes(GoogleReviewMailTemplate::TEMPLATE_ID);

        $typeExists = (bool) $connection->fetchOne(
            'SELECT 1 FROM mail_template_type WHERE technical_name = :name',
            ['name' => GoogleReviewMailTemplate::TECHNICAL_NAME],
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
                'technical_name' => GoogleReviewMailTemplate::TECHNICAL_NAME,
                'available_entities' => json_encode([
                    'order' => 'order',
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

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @return array{typeName: string, subject: string, description: string, html: string, plain: string}
     */
    private function german(): array
    {
        return [
            'typeName' => 'Google-Bewertungsmail',
            'subject' => 'Wie hat Ihnen Ihre Bestellung {{ order.orderNumber }} gefallen?',
            'description' => 'Bitte um eine Google-Bewertung nach der Bestellung.',
            'html' => <<<'HTML'
<div style="font-family: Arial, sans-serif; font-size: 16px; color: #333333;">
    <p>Hallo {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>vielen Dank für Ihre Bestellung <strong>{{ order.orderNumber }}</strong>.</p>
    <p>Wir freuen uns über eine Bewertung der folgenden Produkte:</p>
    <ul>
        {% for lineItem in order.lineItems %}
            {% if lineItem.type == 'product' %}
                <li>{{ lineItem.label }}</li>
            {% endif %}
        {% endfor %}
    </ul>
    <p><a href="{{ googleReviewUrl }}">Jetzt bei Google bewerten</a></p>
</div>
HTML,
            'plain' => <<<'TEXT'
Hallo {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

vielen Dank für Ihre Bestellung {{ order.orderNumber }}.

Wir freuen uns über eine Bewertung der folgenden Produkte:
{% for lineItem in order.lineItems %}
{% if lineItem.type == 'product' %}
- {{ lineItem.label }}
{% endif %}
{% endfor %}

Jetzt bei Google bewerten: {{ googleReviewUrl }}
TEXT,
        ];
    }

    /**
     * @return array{typeName: string, subject: string, description: string, html: string, plain: string}
     */
    private function english(): array
    {
        return [
            'typeName' => 'Google review follow-up',
            'subject' => 'How was your order {{ order.orderNumber }}?',
            'description' => 'Asks the customer for a Google review after checkout',
            'html' => <<<'HTML'
<div style="font-family: Arial, sans-serif; font-size: 16px; color: #333333;">
    <p>Hello {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>thank you for your order <strong>{{ order.orderNumber }}</strong>.</p>
    <p>We would appreciate a review of the following products:</p>
    <ul>
        {% for lineItem in order.lineItems %}
            {% if lineItem.type == 'product' %}
                <li>{{ lineItem.label }}</li>
            {% endif %}
        {% endfor %}
    </ul>
    <p><a href="{{ googleReviewUrl }}">Review us on Google</a></p>
</div>
HTML,
            'plain' => <<<'TEXT'
Hello {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

thank you for your order {{ order.orderNumber }}.

We would appreciate a review of the following products:
{% for lineItem in order.lineItems %}
{% if lineItem.type == 'product' %}
- {{ lineItem.label }}
{% endif %}
{% endfor %}

Review us on Google: {{ googleReviewUrl }}
TEXT,
        ];
    }
}
