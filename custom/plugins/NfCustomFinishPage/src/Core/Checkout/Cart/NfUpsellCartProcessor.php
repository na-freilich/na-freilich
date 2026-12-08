<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Checkout\Cart;

use Nf\CustomFinishPage\Service\UpsellPriceService;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class NfUpsellCartProcessor implements CartProcessorInterface
{
    public const PAYLOAD_ORIGINAL_UNIT_PRICE = 'original_unit_price';

    public function __construct(
        private readonly QuantityPriceCalculator $calculator,
        private readonly UpsellPriceService $upsellPriceService
    ) {
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $lineItems = $toCalculate->getLineItems()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE);

        foreach ($lineItems as $lineItem) {
            $productId = $lineItem->getReferencedId();
            if (!\is_string($productId) || $productId === '') {
                continue;
            }

            $upsellData = $this->upsellPriceService->getActiveDiscount($productId, $context);
            if ($upsellData === null) {
                continue;
            }

            $amount = $upsellData->get('amount');
            if (!\is_numeric($amount)) {
                continue;
            }

            $this->applyPriceDiscount($lineItem, $data, (float) $amount, $context);
        }
    }

    private function applyPriceDiscount(LineItem $lineItem, CartDataCollection $data, float $discountPercent, SalesChannelContext $context): void
    {
        $priceDefinition = $lineItem->getPriceDefinition();
        if (!$priceDefinition instanceof QuantityPriceDefinition) {
            return;
        }

        $originalPrice = $this->resolveOriginalUnitPrice($lineItem, $priceDefinition, $data);
        $lineItem->setPayloadValue(self::PAYLOAD_ORIGINAL_UNIT_PRICE, $originalPrice);

        $targetPrice = round($originalPrice * (1 - ($discountPercent / 100)), 2);
        if (abs($priceDefinition->getPrice() - $targetPrice) < 0.0001) {
            return;
        }

        $taxRules = $priceDefinition->getTaxRules();
        $newPriceDefinition = new QuantityPriceDefinition(
            $targetPrice,
            $taxRules,
            $priceDefinition->getQuantity()
        );
        $existingList = $priceDefinition->getListPrice();
        $newPriceDefinition->setListPrice(
            ($existingList !== null && $existingList > 0.0) ? (float) $existingList : $originalPrice
        );

        $lineItem->setPriceDefinition($newPriceDefinition);
        $lineItem->setPrice($this->calculator->calculate($newPriceDefinition, $context));
        $lineItem->setPayloadValue('upsell_discount_applied', true);
    }

    private function resolveOriginalUnitPrice(LineItem $lineItem, QuantityPriceDefinition $priceDefinition, CartDataCollection $data): float
    {
        $payloadOriginal = $lineItem->getPayloadValue(self::PAYLOAD_ORIGINAL_UNIT_PRICE);
        if (\is_numeric($payloadOriginal) && (float) $payloadOriginal > 0) {
            return (float) $payloadOriginal;
        }

        $referencedId = $lineItem->getReferencedId();
        if (\is_string($referencedId) && $referencedId !== '') {
            $product = $data->get('product-' . $referencedId);
            if ($product instanceof SalesChannelProductEntity) {
                $extension = $product->getExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION);
                if ($extension instanceof ArrayStruct) {
                    $fromExt = $extension->get('unitPrice');
                    if (\is_numeric($fromExt)) {
                        return (float) $fromExt;
                    }
                }
            }
        }

        return (float) $priceDefinition->getPrice();
    }
}
