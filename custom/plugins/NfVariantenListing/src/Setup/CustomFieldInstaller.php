<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Setup;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\CustomFieldTypes;

/**
 * Creates the three custom field sets (property group, product, category).
 * Idempotent: existing sets are left untouched, missing ones are created.
 */
class CustomFieldInstaller
{
    public const SET_PROPERTY = 'nf_vl_property';
    public const SET_PRODUCT = 'nf_vl_product';
    public const SET_CATEGORY = 'nf_vl_category';

    public function __construct(private readonly EntityRepository $setRepository)
    {
    }

    public function install(Context $context): void
    {
        foreach ($this->definitions() as $set) {
            if ($this->setExists($set['name'], $context)) {
                continue;
            }
            $set['id'] = Uuid::randomHex();
            $this->setRepository->create([$set], $context);
        }
    }

    public function uninstall(Context $context): void
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('name', [self::SET_PROPERTY, self::SET_PRODUCT, self::SET_CATEGORY]));
        $ids = $this->setRepository->searchIds($criteria, $context)->getIds();

        if ($ids === []) {
            return;
        }

        $this->setRepository->delete(array_map(static fn ($id) => ['id' => $id], array_values($ids)), $context);
    }

    private function setExists(string $name, Context $context): bool
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('name', $name));

        return $this->setRepository->searchIds($criteria, $context)->getTotal() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            [
                'name' => self::SET_PROPERTY,
                'position' => 50,
                'config' => [
                    'label' => [
                        'de-DE' => 'Varianten im Listing',
                        'en-GB' => 'Variants in listing',
                    ],
                    'translated' => true,
                ],
                'relations' => [['entityName' => 'property_group']],
                'customFields' => [
                    $this->select(
                        self::SET_PROPERTY . '_display_type',
                        1,
                        ['de-DE' => 'Darstellung im Listing', 'en-GB' => 'Display type in listing'],
                        [
                            ['inherited', 'Wie in der Eigenschaft (Detailseite)', 'Same as property (detail page)'],
                            ['media', 'Bild', 'Image'],
                            ['text', 'Text', 'Text'],
                            ['color', 'Farbe', 'Colour'],
                            ['list', 'Liste (mit optionalem Preis)', 'List (optionally with price)'],
                            ['dropdown', 'Dropdown', 'Dropdown'],
                        ],
                        [
                            'de-DE' => 'Leer bzw. „Wie in der Eigenschaft“ übernimmt die Darstellungsart der Eigenschaft.',
                            'en-GB' => 'Empty or "same as property" uses the display type of the property group.',
                        ]
                    ),
                    [
                        'name' => self::SET_PROPERTY . '_max_entries',
                        'type' => CustomFieldTypes::INT,
                        'config' => [
                            'type' => 'number',
                            'numberType' => 'int',
                            'componentName' => 'sw-field',
                            'customFieldType' => 'number',
                            'customFieldPosition' => 2,
                            'min' => 0,
                            'label' => [
                                'de-DE' => 'Maximale Anzahl Optionen im Listing',
                                'en-GB' => 'Maximum number of options in listing',
                            ],
                            'helpText' => [
                                'de-DE' => 'Leer = Wert aus der Plugin-Konfiguration. Weitere Optionen erscheinen als „+N“.',
                                'en-GB' => 'Empty = value from the plugin configuration. Further options are shown as "+N".',
                            ],
                        ],
                    ],
                    [
                        'name' => self::SET_PROPERTY . '_show_prices',
                        'type' => CustomFieldTypes::BOOL,
                        'config' => [
                            'type' => 'switch',
                            'componentName' => 'sw-field',
                            'customFieldType' => 'switch',
                            'customFieldPosition' => 3,
                            'label' => [
                                'de-DE' => 'Preise je Option anzeigen (nur Liste/Dropdown)',
                                'en-GB' => 'Show price per option (list/dropdown only)',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => self::SET_PRODUCT,
                'position' => 50,
                'config' => [
                    'label' => [
                        'de-DE' => 'Varianten im Listing',
                        'en-GB' => 'Variants in listing',
                    ],
                    'translated' => true,
                ],
                'relations' => [['entityName' => 'product']],
                'customFields' => $this->overrideFields(self::SET_PRODUCT),
            ],
            [
                'name' => self::SET_CATEGORY,
                'position' => 50,
                'config' => [
                    'label' => [
                        'de-DE' => 'Varianten im Listing',
                        'en-GB' => 'Variants in listing',
                    ],
                    'translated' => true,
                ],
                'relations' => [['entityName' => 'category']],
                'customFields' => $this->overrideFields(self::SET_CATEGORY),
            ],
        ];
    }

    /**
     * Fields shared by product and category (override the plugin configuration).
     *
     * @return list<array<string, mixed>>
     */
    private function overrideFields(string $prefix): array
    {
        return [
            $this->select(
                $prefix . '_display_mode',
                1,
                ['de-DE' => 'Angezeigte Eigenschaften', 'en-GB' => 'Displayed properties'],
                [
                    ['inherited', 'Vererbt', 'Inherited'],
                    ['none', 'Keine', 'None'],
                    ['all', 'Alle', 'All'],
                    ['first', 'Nur die erste', 'Only the first'],
                    ['second', 'Nur die zweite', 'Only the second'],
                    ['first_second', 'Erste und zweite', 'First and second'],
                    ['selected', 'Nur ausgewählte (Feld darunter)', 'Only selected (field below)'],
                ],
                [
                    'de-DE' => 'Vererbt = Kategorie bzw. Plugin-Konfiguration.',
                    'en-GB' => 'Inherited = category or plugin configuration.',
                ]
            ),
            [
                'name' => $prefix . '_restricted_properties',
                'type' => CustomFieldTypes::SELECT,
                'config' => [
                    'componentName' => 'sw-entity-multi-id-select',
                    'customFieldType' => 'entity',
                    'entity' => 'property_group',
                    'customFieldPosition' => 2,
                    'label' => [
                        'de-DE' => 'Ausgewählte Eigenschaften',
                        'en-GB' => 'Selected properties',
                    ],
                    'helpText' => [
                        'de-DE' => 'Nur relevant bei „Nur ausgewählte“.',
                        'en-GB' => 'Only used with "only selected".',
                    ],
                ],
            ],
            $this->select(
                $prefix . '_quick_buy',
                3,
                ['de-DE' => 'Schnellkauf', 'en-GB' => 'Quick buy'],
                [
                    ['inherited', 'Vererbt', 'Inherited'],
                    ['1', 'Aktiv', 'Active'],
                    ['0', 'Inaktiv', 'Inactive'],
                ]
            ),
        ];
    }

    /**
     * @param array<string, string>      $label
     * @param list<array{0: string, 1: string, 2: string}> $options
     * @param array<string, string>|null $helpText
     *
     * @return array<string, mixed>
     */
    private function select(string $name, int $position, array $label, array $options, ?array $helpText = null): array
    {
        $config = [
            'componentName' => 'sw-single-select',
            'customFieldType' => 'select',
            'customFieldPosition' => $position,
            'label' => $label,
            'placeholder' => ['de-DE' => 'Vererbt', 'en-GB' => 'Inherited'],
            'options' => array_map(static fn (array $o) => [
                'value' => $o[0],
                'label' => ['de-DE' => $o[1], 'en-GB' => $o[2]],
            ], $options),
        ];

        if ($helpText !== null) {
            $config['helpText'] = $helpText;
        }

        return [
            'name' => $name,
            'type' => CustomFieldTypes::SELECT,
            'config' => $config,
        ];
    }
}
