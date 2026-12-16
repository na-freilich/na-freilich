<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Struct;

use Shopware\Core\Framework\Struct\Struct;

/**
 * Listing settings of one property group (extension "nfVariantenListing" on PropertyGroupEntity).
 */
class GroupDisplayConfig extends Struct
{
    /** media | text | color | list | dropdown */
    protected string $displayType = 'text';

    protected int $maxEntries = 0;

    /** number of options that could be shown (after hiding sold-out options) */
    protected int $totalEntries = 0;

    protected bool $showPrices = false;

    public function getDisplayType(): string { return $this->displayType; }
    public function setDisplayType(string $displayType): void { $this->displayType = $displayType; }
    public function getMaxEntries(): int { return $this->maxEntries; }
    public function setMaxEntries(int $maxEntries): void { $this->maxEntries = $maxEntries; }
    public function getTotalEntries(): int { return $this->totalEntries; }
    public function setTotalEntries(int $totalEntries): void { $this->totalEntries = $totalEntries; }
    public function isShowPrices(): bool { return $this->showPrices; }
    public function setShowPrices(bool $showPrices): void { $this->showPrices = $showPrices; }

    public function getApiAlias(): string
    {
        return 'nf_varianten_listing_group';
    }
}
