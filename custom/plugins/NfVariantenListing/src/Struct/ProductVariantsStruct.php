<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Struct;

use Shopware\Core\Content\Property\PropertyGroupCollection;
use Shopware\Core\Framework\Struct\Struct;

/**
 * Everything the product box needs (extension "nfVariantenListing" on the product).
 */
class ProductVariantsStruct extends Struct
{
    protected string $displayMode = 'all';

    /** @var list<string> */
    protected array $restrictedProperties = [];

    protected bool $quickBuy = false;

    /** box is rendered inside the quick buy popup: all groups, all options */
    protected bool $expanded = false;

    protected bool $popup = false;

    /** not all groups are visible – direct add to cart is not possible */
    protected bool $partial = false;

    protected bool $loaded = false;

    protected bool $hasAvailableVariant = true;

    protected int $totalGroupCount = 0;

    protected ?PropertyGroupCollection $groups = null;

    /** @var array<string, OptionMapping> optionId => mapping */
    protected array $mappings = [];

    /** @var array<string, string> groupId => optionId of the shown variant */
    protected array $selection = [];

    /** @var list<string> */
    protected array $pinnedOptions = [];

    protected ?string $parentId = null;

    protected ?string $navigationId = null;

    private bool $rendered = false;

    public function getDisplayMode(): string { return $this->displayMode; }
    public function setDisplayMode(string $displayMode): void { $this->displayMode = $displayMode; }
    /** @return list<string> */
    public function getRestrictedProperties(): array { return $this->restrictedProperties; }
    /** @param list<string> $ids */
    public function setRestrictedProperties(array $ids): void { $this->restrictedProperties = $ids; }
    public function isQuickBuy(): bool { return $this->quickBuy; }
    public function setQuickBuy(bool $quickBuy): void { $this->quickBuy = $quickBuy; }
    public function isExpanded(): bool { return $this->expanded; }
    public function setExpanded(bool $expanded): void { $this->expanded = $expanded; }
    public function isPopup(): bool { return $this->popup; }
    public function setPopup(bool $popup): void { $this->popup = $popup; }
    public function isPartial(): bool { return $this->partial; }
    public function setPartial(bool $partial): void { $this->partial = $partial; }
    public function isLoaded(): bool { return $this->loaded; }
    public function setLoaded(bool $loaded): void { $this->loaded = $loaded; }
    public function hasAvailableVariant(): bool { return $this->hasAvailableVariant; }
    public function getHasAvailableVariant(): bool { return $this->hasAvailableVariant; }
    public function setHasAvailableVariant(bool $value): void { $this->hasAvailableVariant = $value; }
    public function getTotalGroupCount(): int { return $this->totalGroupCount; }
    public function setTotalGroupCount(int $count): void { $this->totalGroupCount = $count; }
    public function getGroups(): ?PropertyGroupCollection { return $this->groups; }
    public function setGroups(?PropertyGroupCollection $groups): void { $this->groups = $groups; }
    public function hasGroups(): bool { return $this->groups !== null && $this->groups->count() > 0; }
    /** @return array<string, OptionMapping> */
    public function getMappings(): array { return $this->mappings; }
    /** @param array<string, OptionMapping> $mappings */
    public function setMappings(array $mappings): void { $this->mappings = $mappings; }
    public function getMapping(string $optionId): ?OptionMapping { return $this->mappings[$optionId] ?? null; }
    /** @return array<string, string> */
    public function getSelection(): array { return $this->selection; }
    /** @param array<string, string> $selection */
    public function setSelection(array $selection): void { $this->selection = $selection; }
    /** @return list<string> */
    public function getPinnedOptions(): array { return $this->pinnedOptions; }
    /** @param list<string> $ids */
    public function setPinnedOptions(array $ids): void { $this->pinnedOptions = array_values(array_unique($ids)); }
    public function getParentId(): ?string { return $this->parentId; }
    public function setParentId(?string $parentId): void { $this->parentId = $parentId; }
    public function getNavigationId(): ?string { return $this->navigationId; }
    public function setNavigationId(?string $navigationId): void { $this->navigationId = $navigationId; }

    /**
     * Returns true only on the first call – prevents rendering the configurator twice in one box.
     */
    public function claimRender(): bool
    {
        if ($this->rendered) {
            return false;
        }
        $this->rendered = true;

        return true;
    }

    public function getApiAlias(): string
    {
        return 'nf_varianten_listing_product';
    }
}
