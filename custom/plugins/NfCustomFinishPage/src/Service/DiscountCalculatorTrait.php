<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\ListPrice;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;

trait DiscountCalculatorTrait
{
    public function applyDiscount(SalesChannelProductEntity $product, float $discountPercent, \DateTimeInterface $endedAt): void
    {
        $discountFactor = 1 - ($discountPercent / 100);
        $mainPrice = $product->getCalculatedPrice();

        if (!$product->hasExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION)) {
            $product->addExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION, new ArrayStruct([
                'unitPrice' => $mainPrice->getUnitPrice(),
            ]));
        }

        $extension = $product->getExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION);
        $regularUnit = $mainPrice->getUnitPrice();
        if ($extension instanceof ArrayStruct && \is_numeric($extension->get('unitPrice'))) {
            $regularUnit = (float) $extension->get('unitPrice');
        }

        $product->setCalculatedPrice($this->calculateNewPrice($mainPrice, $discountFactor, $regularUnit));

        $prices = $product->getCalculatedPrices();
        foreach ($prices as $key => $price) {
            $prices->set($key, $this->calculateNewPrice($price, $discountFactor, $price->getUnitPrice()));
        }

        $product->addExtension('upsell_active', new ArrayStruct([
            'discount' => $discountPercent,
            'endedAt' => $endedAt,
        ]));
    }

    private function calculateNewPrice(CalculatedPrice $price, float $discountFactor, float $regularUnitPrice): CalculatedPrice
    {
        $newUnitPrice = round($regularUnitPrice * $discountFactor, 2);
        $existingList = $price->getListPrice();
        $listPrice = $existingList ?? ListPrice::createFromUnitPrice($newUnitPrice, $regularUnitPrice);

        return new CalculatedPrice(
            $newUnitPrice,
            $newUnitPrice * $price->getQuantity(),
            $price->getCalculatedTaxes(),
            $price->getTaxRules(),
            $price->getQuantity(),
            null,
            $listPrice
        );
    }
}
