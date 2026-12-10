<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Cart;

use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class PriceOnRequestCartProcessor implements CartProcessorInterface
{
    public function __construct(
        private readonly PriceOnRequestDetector $detector,
    ) {
    }

    public function process(
        CartDataCollection $data,
        Cart $original,
        Cart $toCalculate,
        SalesChannelContext $context,
        CartBehavior $behavior,
    ): void {
        foreach ($toCalculate->getLineItems()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE) as $lineItem) {
            if (!$this->detector->isLineItemOnRequest($lineItem, $context)) {
                continue;
            }

            $toCalculate->getLineItems()->remove($lineItem->getId());
            $toCalculate->addErrors(new PriceOnRequestCartError(
                $lineItem->getId(),
                $lineItem->getLabel() ?? $lineItem->getReferencedId() ?? $lineItem->getId(),
            ));
        }
    }
}
