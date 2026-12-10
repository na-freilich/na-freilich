<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Installer;

use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\Aggregate\CustomFieldSet\CustomFieldSetCollection;
use Shopware\Core\System\CustomField\CustomFieldTypes;

class CustomFieldInstaller
{
    public const SET_NAME = 'nf_price_on_request_set';

    /**
     * @param EntityRepository<CustomFieldSetCollection> $customFieldSetRepository
     */
    public function __construct(
        private readonly EntityRepository $customFieldSetRepository,
    ) {
    }

    public function install(Context $context): void
    {
        $this->customFieldSetRepository->upsert([[
            'id' => Uuid::fromStringToHex(self::SET_NAME),
            'name' => self::SET_NAME,
            'config' => [
                'label' => [
                    'en-GB' => 'Price on request',
                    'de-DE' => 'Preis auf Anfrage',
                ],
            ],
            'relations' => [[
                'id' => Uuid::fromStringToHex(self::SET_NAME . '_' . ProductDefinition::ENTITY_NAME),
                'entityName' => ProductDefinition::ENTITY_NAME,
            ]],
            'customFields' => [[
                'id' => Uuid::fromStringToHex(PriceOnRequestDetector::CUSTOM_FIELD),
                'name' => PriceOnRequestDetector::CUSTOM_FIELD,
                'type' => CustomFieldTypes::BOOL,
                'config' => [
                    'type' => 'checkbox',
                    'componentName' => 'sw-field',
                    'customFieldType' => 'checkbox',
                    'customFieldPosition' => 1,
                    'label' => [
                        'en-GB' => 'Price on request',
                        'de-DE' => 'Preis auf Anfrage',
                    ],
                    'helpText' => [
                        'en-GB' => 'Hides the price and add-to-cart button. Customers can request a quote.',
                        'de-DE' => 'Blendet Preis und Warenkorb-Button aus. Kunden können den Preis anfragen.',
                    ],
                ],
            ]],
        ]], $context);
    }

    public function uninstall(Context $context): void
    {
        $this->customFieldSetRepository->delete(
            [['id' => Uuid::fromStringToHex(self::SET_NAME)]],
            $context,
        );
    }
}
