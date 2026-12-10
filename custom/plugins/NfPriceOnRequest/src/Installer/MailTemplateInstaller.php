<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Installer;

use Shopware\Core\Content\MailTemplate\Aggregate\MailTemplateType\MailTemplateTypeCollection;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Language\LanguageCollection;

class MailTemplateInstaller
{
    public const TYPE_SHOP = 'mail.nf.price_on_request.shop';

    public const TYPE_CUSTOMER = 'mail.nf.price_on_request.customer';

    /**
     * @param EntityRepository<MailTemplateTypeCollection> $mailTemplateTypeRepository
     * @param EntityRepository<MailTemplateCollection> $mailTemplateRepository
     * @param EntityRepository<LanguageCollection> $languageRepository
     */
    public function __construct(
        private readonly EntityRepository $mailTemplateTypeRepository,
        private readonly EntityRepository $mailTemplateRepository,
        private readonly EntityRepository $languageRepository,
    ) {
    }

    public function install(Context $context): void
    {
        $this->upsertType(
            $context,
            self::TYPE_SHOP,
            'Price on request (shop)',
            'Preis auf Anfrage (Shop)',
        );
        $this->upsertType(
            $context,
            self::TYPE_CUSTOMER,
            'Price on request (customer)',
            'Preis auf Anfrage (Kunde)',
        );

        $this->upsertTemplate(
            $context,
            self::TYPE_SHOP,
            'New price inquiry: {{ product.productNumber }}',
            'Neue Preisanfrage: {{ product.productNumber }}',
            $this->shopHtmlEn(),
            $this->shopHtmlDe(),
            $this->shopPlainEn(),
            $this->shopPlainDe(),
        );
        $this->upsertTemplate(
            $context,
            self::TYPE_CUSTOMER,
            'Your price inquiry: {{ product.productNumber }}',
            'Ihre Preisanfrage: {{ product.productNumber }}',
            $this->customerHtmlEn(),
            $this->customerHtmlDe(),
            $this->customerPlainEn(),
            $this->customerPlainDe(),
        );
    }

    public function installMissing(Context $context): void
    {
        $this->upsertType(
            $context,
            self::TYPE_SHOP,
            'Price on request (shop)',
            'Preis auf Anfrage (Shop)',
        );
        $this->upsertType(
            $context,
            self::TYPE_CUSTOMER,
            'Price on request (customer)',
            'Preis auf Anfrage (Kunde)',
        );

        foreach ([self::TYPE_SHOP, self::TYPE_CUSTOMER] as $type) {
            $id = Uuid::fromStringToHex('template.' . $type);
            $found = $this->mailTemplateRepository->searchIds(new Criteria([$id]), $context);
            if ($found->has($id)) {
                continue;
            }

            if ($type === self::TYPE_SHOP) {
                $this->upsertTemplate(
                    $context,
                    self::TYPE_SHOP,
                    'New price inquiry: {{ product.productNumber }}',
                    'Neue Preisanfrage: {{ product.productNumber }}',
                    $this->shopHtmlEn(),
                    $this->shopHtmlDe(),
                    $this->shopPlainEn(),
                    $this->shopPlainDe(),
                );
                continue;
            }

            $this->upsertTemplate(
                $context,
                self::TYPE_CUSTOMER,
                'Your price inquiry: {{ product.productNumber }}',
                'Ihre Preisanfrage: {{ product.productNumber }}',
                $this->customerHtmlEn(),
                $this->customerHtmlDe(),
                $this->customerPlainEn(),
                $this->customerPlainDe(),
            );
        }
    }

    public function uninstall(Context $context): void
    {
        foreach ([self::TYPE_SHOP, self::TYPE_CUSTOMER] as $technicalName) {
            $this->mailTemplateRepository->delete(
                [['id' => Uuid::fromStringToHex('template.' . $technicalName)]],
                $context,
            );
            $this->mailTemplateTypeRepository->delete(
                [['id' => Uuid::fromStringToHex($technicalName)]],
                $context,
            );
        }
    }

    private function upsertType(Context $context, string $technicalName, string $en, string $de): void
    {
        $this->mailTemplateTypeRepository->upsert([[
            'id' => Uuid::fromStringToHex($technicalName),
            'technicalName' => $technicalName,
            'availableEntities' => [
                'product' => 'product',
                'salesChannel' => 'sales_channel',
            ],
            'translations' => $this->translations($context, [
                'en-GB' => ['name' => $en],
                'de-DE' => ['name' => $de],
            ]),
        ]], $context);
    }

    private function upsertTemplate(
        Context $context,
        string $type,
        string $subjectEn,
        string $subjectDe,
        string $htmlEn,
        string $htmlDe,
        string $plainEn,
        string $plainDe,
    ): void {
        $this->mailTemplateRepository->upsert([[
            'id' => Uuid::fromStringToHex('template.' . $type),
            'mailTemplateTypeId' => Uuid::fromStringToHex($type),
            'systemDefault' => true,
            'translations' => $this->translations($context, [
                'en-GB' => [
                    'subject' => $subjectEn,
                    'contentHtml' => $htmlEn,
                    'contentPlain' => $plainEn,
                    'senderName' => '{{ salesChannel.name }}',
                    'description' => $subjectEn,
                ],
                'de-DE' => [
                    'subject' => $subjectDe,
                    'contentHtml' => $htmlDe,
                    'contentPlain' => $plainDe,
                    'senderName' => '{{ salesChannel.name }}',
                    'description' => $subjectDe,
                ],
            ]),
        ]], $context);
    }

    /**
     * @param array<string, array<string, mixed>> $byLocale
     * @return list<array<string, mixed>>
     */
    private function translations(Context $context, array $byLocale): array
    {
        $criteria = new Criteria();
        $criteria->addAssociation('locale');
        $languages = $this->languageRepository->search($criteria, $context);

        $rows = [];
        $used = [];

        foreach ($languages as $language) {
            $code = $language->getLocale()?->getCode();
            if ($code === null || !isset($byLocale[$code])) {
                continue;
            }
            $rows[] = array_merge(['languageId' => $language->getId()], $byLocale[$code]);
            $used[$language->getId()] = true;
        }

        if (!isset($used[Defaults::LANGUAGE_SYSTEM]) && isset($byLocale['en-GB'])) {
            $rows[] = array_merge(['languageId' => Defaults::LANGUAGE_SYSTEM], $byLocale['en-GB']);
        }

        return $rows;
    }

    private function shopHtmlEn(): string
    {
        return <<<'HTML'
<div style="font-family:arial,sans-serif;font-size:14px;">
    <p>A customer requested a price for the following product:</p>
    <p>
        Product: {{ inquiry.productName|default(product.translated.name) }}<br>
        Product number: {{ inquiry.productNumber|default(product.productNumber) }}
    </p>
    <p>
        Name: {{ inquiry.firstName }} {{ inquiry.lastName }}<br>
        Email: {{ inquiry.email }}<br>
        Company: {{ inquiry.company }}<br>
        Phone: {{ inquiry.phone }}
    </p>
    <p>Message:<br>{{ inquiry.comment|nl2br }}</p>
</div>
HTML;
    }

    private function shopHtmlDe(): string
    {
        return <<<'HTML'
<div style="font-family:arial,sans-serif;font-size:14px;">
    <p>Ein Kunde hat einen Preis für folgendes Produkt angefragt:</p>
    <p>
        Produkt: {{ inquiry.productName|default(product.translated.name) }}<br>
        Artikelnummer: {{ inquiry.productNumber|default(product.productNumber) }}
    </p>
    <p>
        Name: {{ inquiry.firstName }} {{ inquiry.lastName }}<br>
        E-Mail: {{ inquiry.email }}<br>
        Firma: {{ inquiry.company }}<br>
        Telefon: {{ inquiry.phone }}
    </p>
    <p>Nachricht:<br>{{ inquiry.comment|nl2br }}</p>
</div>
HTML;
    }

    private function shopPlainEn(): string
    {
        return "A customer requested a price for {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}).\n\nName: {{ inquiry.firstName }} {{ inquiry.lastName }}\nEmail: {{ inquiry.email }}\nCompany: {{ inquiry.company }}\nPhone: {{ inquiry.phone }}\n\n{{ inquiry.comment }}";
    }

    private function shopPlainDe(): string
    {
        return "Ein Kunde hat einen Preis für {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}) angefragt.\n\nName: {{ inquiry.firstName }} {{ inquiry.lastName }}\nE-Mail: {{ inquiry.email }}\nFirma: {{ inquiry.company }}\nTelefon: {{ inquiry.phone }}\n\n{{ inquiry.comment }}";
    }

    private function customerHtmlEn(): string
    {
        return <<<'HTML'
<div style="font-family:arial,sans-serif;font-size:14px;">
    <p>Hello {{ inquiry.firstName }},</p>
    <p>We received your price inquiry for {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}).</p>
    <p>We will contact you shortly.</p>
    <p>{{ salesChannel.name }}</p>
</div>
HTML;
    }

    private function customerHtmlDe(): string
    {
        return <<<'HTML'
<div style="font-family:arial,sans-serif;font-size:14px;">
    <p>Hallo {{ inquiry.firstName }},</p>
    <p>wir haben Ihre Preisanfrage für {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}) erhalten.</p>
    <p>Wir melden uns in Kürze bei Ihnen.</p>
    <p>{{ salesChannel.name }}</p>
</div>
HTML;
    }

    private function customerPlainEn(): string
    {
        return "Hello {{ inquiry.firstName }},\n\nWe received your price inquiry for {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}).\nWe will contact you shortly.\n\n{{ salesChannel.name }}";
    }

    private function customerPlainDe(): string
    {
        return "Hallo {{ inquiry.firstName }},\n\nwir haben Ihre Preisanfrage für {{ inquiry.productName|default(product.translated.name) }} ({{ inquiry.productNumber|default(product.productNumber) }}) erhalten.\nWir melden uns in Kürze bei Ihnen.\n\n{{ salesChannel.name }}";
    }
}
