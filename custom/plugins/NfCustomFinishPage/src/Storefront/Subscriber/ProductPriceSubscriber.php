<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Storefront\Subscriber;

use Nf\CustomFinishPage\Service\UpsellPriceService;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelEntityLoadedEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ProductPriceSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly UpsellPriceService $upsellPriceService,
        private readonly QuantityPriceCalculator $calculator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'sales_channel.product.loaded' => 'onProductsLoaded',
        ];
    }

    public function onProductsLoaded(SalesChannelEntityLoadedEvent $event): void
    {
        $salesChannelContext = $event->getSalesChannelContext();

        foreach ($event->getEntities() as $product) {
            if (!$product instanceof SalesChannelProductEntity) {
                continue;
            }

            $upsellData = $this->upsellPriceService->getActiveDiscount(
                $product->getId(),
                $salesChannelContext
            );

            if ($upsellData === null) {
                continue;
            }

            $discount = $upsellData->get('amount');
            $endedAt = $upsellData->get('endedAt');
            if (!\is_numeric($discount)) {
                continue;
            }

            $this->applyDiscount($product, (float) $discount, $salesChannelContext);
            $product->addExtension('upsell_active', new ArrayStruct([
                'discount' => (float) $discount,
                'endedAt' => $endedAt,
            ]));
        }
    }

    private function applyDiscount(
        SalesChannelProductEntity $product,
        float $discountPercent,
        SalesChannelContext $context,
    ): void {
        $mainPrice = $product->getCalculatedPrice();
        if ($mainPrice instanceof CalculatedPrice && !$product->hasExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION)) {
            $product->addExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION, new ArrayStruct([
                'unitPrice' => $mainPrice->getUnitPrice(),
            ]));
        }

        $extension = $product->getExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION);
        $regularUnit = $mainPrice instanceof CalculatedPrice ? $mainPrice->getUnitPrice() : 0.0;
        if ($extension instanceof ArrayStruct && \is_numeric($extension->get('unitPrice'))) {
            $regularUnit = (float) $extension->get('unitPrice');
        }

        if ($mainPrice instanceof CalculatedPrice) {
            $product->setCalculatedPrice($this->calculateNewPrice($mainPrice, $discountPercent, $regularUnit, $context));
        }

        $advancedPrices = $product->getCalculatedPrices();
        if ($advancedPrices->count() > 0) {
            foreach ($advancedPrices as $key => $price) {
                $advancedPrices->set($key, $this->calculateNewPrice($price, $discountPercent, $price->getUnitPrice(), $context));
            }
        }
    }

    private function calculateNewPrice(
        CalculatedPrice $price,
        float $discountPercent,
        float $regularUnitPrice,
        SalesChannelContext $context,
    ): CalculatedPrice {
        $newUnitPrice = round($regularUnitPrice * (1 - ($discountPercent / 100)), 2);
        $existingList = $price->getListPrice()?->getPrice();
        $struckThrough = ($existingList !== null && $existingList > 0.0) ? $existingList : $regularUnitPrice;

        $definition = new QuantityPriceDefinition(
            $newUnitPrice,
            $price->getTaxRules(),
            $price->getQuantity(),
        );
        $definition->setListPrice($struckThrough);

        return $this->calculator->calculate($definition, $context);
    }
}
