<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Struct;

use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\Struct;

/**
 * Which variant is shown when the customer picks a given option in the listing.
 */
class OptionMapping extends Struct
{
    protected ?SalesChannelProductEntity $variant = null;

    protected ?MediaEntity $media = null;

    public function __construct(
        protected string $variantId,
        protected bool $combinable
    ) {
    }

    public function getVariantId(): string { return $this->variantId; }
    public function isCombinable(): bool { return $this->combinable; }
    public function getVariant(): ?SalesChannelProductEntity { return $this->variant; }
    public function setVariant(?SalesChannelProductEntity $variant): void { $this->variant = $variant; }
    public function getMedia(): ?MediaEntity { return $this->media; }
    public function setMedia(?MediaEntity $media): void { $this->media = $media; }

    public function getApiAlias(): string
    {
        return 'nf_varianten_listing_option_mapping';
    }
}
