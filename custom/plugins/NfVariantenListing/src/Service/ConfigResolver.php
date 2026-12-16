<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Service;

use NaFreilich\VariantenListing\NfVariantenListing;
use NaFreilich\VariantenListing\Setup\CustomFieldInstaller;
use NaFreilich\VariantenListing\Struct\GroupDisplayConfig;
use NaFreilich\VariantenListing\Struct\ListingConfig;
use NaFreilich\VariantenListing\Struct\ProductVariantsStruct;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Property\PropertyGroupEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Resolves the effective settings: plugin config < category custom fields < product custom fields.
 */
class ConfigResolver implements ResetInterface
{
    /** @var array<string, ListingConfig> */
    private array $baseConfigs = [];

    /** @var array<string, array<string, mixed>> */
    private array $categoryFields = [];

    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly EntityRepository $categoryRepository
    ) {
    }

    public function getBaseConfig(?string $salesChannelId): ListingConfig
    {
        $key = $salesChannelId ?? '_global';

        if (!isset($this->baseConfigs[$key])) {
            $raw = $this->systemConfig->getDomain(NfVariantenListing::CONFIG_DOMAIN, $salesChannelId, true);
            $values = [];
            $prefix = NfVariantenListing::CONFIG_DOMAIN . '.';
            foreach ($raw as $configKey => $value) {
                if (str_starts_with($configKey, $prefix)) {
                    $values[substr($configKey, \strlen($prefix))] = $value;
                }
            }
            $this->baseConfigs[$key] = new ListingConfig($values);
        }

        return $this->baseConfigs[$key];
    }

    public function getConfig(SalesChannelContext $context): ListingConfig
    {
        return $this->getBaseConfig($context->getSalesChannelId());
    }

    /**
     * Creates the product struct with display mode / restricted properties / quick buy resolved.
     */
    public function createProductStruct(ProductEntity $product, SalesChannelContext $context, ?string $navigationId): ProductVariantsStruct
    {
        $base = $this->getConfig($context);

        $struct = new ProductVariantsStruct();
        $struct->setDisplayMode($base->getDisplayMode());
        $struct->setRestrictedProperties($base->getRestrictedProperties());
        $struct->setQuickBuy($base->isQuickBuyActive());
        $struct->setNavigationId($navigationId);

        if ($navigationId !== null && Uuid::isValid($navigationId)) {
            $this->applyOverrides(
                $struct,
                $this->getCategoryFields($navigationId, $context),
                CustomFieldInstaller::SET_CATEGORY
            );
        }

        $productFields = $product->getTranslation('customFields');
        if (\is_array($productFields)) {
            $this->applyOverrides($struct, $productFields, CustomFieldInstaller::SET_PRODUCT);
        }

        return $struct;
    }

    public function createGroupConfig(PropertyGroupEntity $group, SalesChannelContext $context): GroupDisplayConfig
    {
        $base = $this->getConfig($context);
        $fields = $group->getTranslation('customFields');
        $fields = \is_array($fields) ? $fields : [];
        $prefix = CustomFieldInstaller::SET_PROPERTY;

        $config = new GroupDisplayConfig();

        $type = $fields[$prefix . '_display_type'] ?? null;
        if (!\in_array($type, ['media', 'text', 'color', 'list', 'dropdown'], true)) {
            // Shopware group display types: media | text | color | select
            $type = match ($group->getDisplayType()) {
                'media' => 'media',
                'color' => 'color',
                'select' => 'dropdown',
                default => 'text',
            };
        }
        $config->setDisplayType($type);

        $max = $fields[$prefix . '_max_entries'] ?? null;
        $config->setMaxEntries(is_numeric($max) && (int) $max > 0 ? (int) $max : $base->getMaxEntries());
        $config->setShowPrices(!empty($fields[$prefix . '_show_prices']) && \in_array($type, ['list', 'dropdown'], true));

        return $config;
    }

    /**
     * Is the group at position $index (0-based) shown for the given product?
     */
    public function isGroupVisible(ProductVariantsStruct $struct, PropertyGroupEntity $group, int $index): bool
    {
        return match ($struct->getDisplayMode()) {
            'all' => true,
            'none' => false,
            'first' => $index === 0,
            'second' => $index === 1,
            'first_second' => $index <= 1,
            'selected' => $struct->getRestrictedProperties() === []
                || \in_array($group->getId(), $struct->getRestrictedProperties(), true),
            default => true,
        };
    }

    public function reset(): void
    {
        $this->baseConfigs = [];
        $this->categoryFields = [];
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function applyOverrides(ProductVariantsStruct $struct, array $fields, string $prefix): void
    {
        $mode = $fields[$prefix . '_display_mode'] ?? null;
        if (\is_string($mode) && \in_array($mode, ListingConfig::DISPLAY_MODES, true)) {
            $struct->setDisplayMode($mode);
        }

        $restricted = $fields[$prefix . '_restricted_properties'] ?? null;
        if (\is_array($restricted) && $restricted !== []) {
            $struct->setRestrictedProperties(array_values(array_filter($restricted, 'is_string')));
        }

        $quickBuy = $fields[$prefix . '_quick_buy'] ?? null;
        if ($quickBuy === '1' || $quickBuy === 1 || $quickBuy === true) {
            $struct->setQuickBuy(true);
        } elseif ($quickBuy === '0' || $quickBuy === 0 || $quickBuy === false) {
            $struct->setQuickBuy(false);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getCategoryFields(string $categoryId, SalesChannelContext $context): array
    {
        $key = $categoryId . '-' . $context->getLanguageId();

        if (!isset($this->categoryFields[$key])) {
            $fields = [];
            $category = $this->categoryRepository->search(new Criteria([$categoryId]), $context->getContext())->first();
            if ($category instanceof CategoryEntity) {
                $translated = $category->getTranslation('customFields');
                $fields = \is_array($translated) ? $translated : [];
            }
            $this->categoryFields[$key] = $fields;
        }

        return $this->categoryFields[$key];
    }
}
