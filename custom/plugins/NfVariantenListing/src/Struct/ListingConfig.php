<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Struct;

use Shopware\Core\Framework\Struct\Struct;

/**
 * Plugin configuration of the current sales channel, typed and with defaults.
 * Available in Twig as context.extensions.nfVariantenListing.
 */
class ListingConfig extends Struct
{
    public const DISPLAY_MODES = ['none', 'all', 'first', 'second', 'first_second', 'selected'];
    public const POSITIONS = ['below_description', 'below_price', 'below_image'];

    private const DEFAULTS = [
        'active' => true,
        'displayMode' => 'all',
        'restrictedProperties' => [],
        'position' => 'below_description',
        'showInSearch' => true,
        'showInSliders' => true,
        'showDeliveryInfo' => false,
        'switchImageOnHover' => true,
        'switchImageOnTouch' => true,
        'maxEntries' => 4,
        'showGroupNames' => true,
        'hideSoldOut' => false,
        'markSoldOut' => true,
        'colorCircles' => false,
        'listShowReferencePrice' => true,
        'listShowListPrice' => true,
        'mediaOptionHeight' => '42px',
        'colorOptionHeight' => '34px',
        'alignCenter' => false,
        'preselectFirstVariant' => false,
        'avoidSoldOutPreselection' => false,
        'preferHighStock' => false,
        'disablePreselection' => false,
        'disablePreselectionInSearch' => false,
        'quickBuyActive' => false,
        'quickBuyDetailLink' => true,
        'showQuantitySelection' => false,
        'showDetailLink' => false,
        'showDeliveryInfoInPopup' => true,
        'quickBuyForMainProducts' => true,
        'buyButtonHeight' => '44px',
        'loadAllEntities' => false,
    ];

    /** @var array<string, mixed> */
    protected array $values;

    /**
     * @param array<string, mixed> $raw values from SystemConfigService (domain already stripped)
     */
    public function __construct(array $raw = [])
    {
        $values = self::DEFAULTS;
        foreach ($raw as $key => $value) {
            if (!\array_key_exists($key, self::DEFAULTS) || $value === null || $value === '') {
                continue;
            }
            $default = self::DEFAULTS[$key];
            $values[$key] = match (true) {
                \is_bool($default) => (bool) $value,
                \is_int($default) => max(0, (int) $value),
                \is_array($default) => \is_array($value) ? array_values(array_filter($value, 'is_string')) : [],
                default => (string) $value,
            };
        }

        if (!\in_array($values['displayMode'], self::DISPLAY_MODES, true)) {
            $values['displayMode'] = self::DEFAULTS['displayMode'];
        }
        if (!\in_array($values['position'], self::POSITIONS, true)) {
            $values['position'] = self::DEFAULTS['position'];
        }
        foreach (['mediaOptionHeight', 'colorOptionHeight', 'buyButtonHeight'] as $cssKey) {
            if (!preg_match('/^\d+(\.\d+)?(px|rem|em)$/', $values[$cssKey])) {
                $values[$cssKey] = self::DEFAULTS[$cssKey];
            }
        }

        $this->values = $values;
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /**
     * Twig: context.extensions.nfVariantenListing.position etc.
     *
     * @param array<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->values[$name] ?? null;
    }

    public function __get(string $name): mixed
    {
        return $this->values[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return \array_key_exists($name, $this->values);
    }

    public function isActive(): bool { return $this->values['active']; }
    public function getDisplayMode(): string { return $this->values['displayMode']; }
    /** @return list<string> */
    public function getRestrictedProperties(): array { return $this->values['restrictedProperties']; }
    public function getPosition(): string { return $this->values['position']; }
    public function getMaxEntries(): int { return $this->values['maxEntries']; }
    public function isQuickBuyActive(): bool { return $this->values['quickBuyActive']; }
    public function isQuickBuyForMainProducts(): bool { return $this->values['quickBuyForMainProducts']; }
    public function isHideSoldOut(): bool { return $this->values['hideSoldOut']; }
    public function isSwitchImageOnHover(): bool { return $this->values['switchImageOnHover']; }
    public function isPreselectFirstVariant(): bool { return $this->values['preselectFirstVariant']; }
    public function isAvoidSoldOutPreselection(): bool { return $this->values['avoidSoldOutPreselection']; }
    public function isPreferHighStock(): bool { return $this->values['preferHighStock']; }
    public function isDisablePreselection(): bool { return $this->values['disablePreselection']; }
    public function isDisablePreselectionInSearch(): bool { return $this->values['disablePreselectionInSearch']; }
    public function isShowInSearch(): bool { return $this->values['showInSearch']; }
    public function isShowInSliders(): bool { return $this->values['showInSliders']; }
    public function isLoadAllEntities(): bool { return $this->values['loadAllEntities']; }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->values;
    }

    public function getApiAlias(): string
    {
        return 'nf_varianten_listing_config';
    }
}
