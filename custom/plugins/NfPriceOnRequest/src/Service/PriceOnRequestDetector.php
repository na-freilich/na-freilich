<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Service;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class PriceOnRequestDetector
{
    public const CUSTOM_FIELD = 'nf_price_on_request';

    public const CONFIG_ZERO_PRICE = 'NfPriceOnRequest.config.zeroPriceIsOnRequest';

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    public function isProductOnRequest(object $product, ?SalesChannelContext $context = null): bool
    {
        if ($this->isFlagEnabled($this->readCustomField($product))) {
            return true;
        }

        if ($context === null || !$this->isZeroPriceEnabled($context)) {
            return false;
        }

        return $this->hasZeroUnitPrice($product);
    }

    public function isLineItemOnRequest(LineItem $lineItem, SalesChannelContext $context): bool
    {
        $customFields = $lineItem->getPayloadValue('customFields');
        if (\is_array($customFields) && $this->isFlagEnabled($customFields[self::CUSTOM_FIELD] ?? null)) {
            return true;
        }

        if (!$this->isZeroPriceEnabled($context)) {
            return false;
        }

        $price = $lineItem->getPrice();

        return $price !== null && $price->getUnitPrice() == 0.0;
    }

    public function isZeroPriceEnabled(SalesChannelContext $context): bool
    {
        return $this->systemConfigService->getBool(self::CONFIG_ZERO_PRICE, $context->getSalesChannelId());
    }

    private function readCustomField(object $product): mixed
    {
        $fields = [];

        if (method_exists($product, 'getTranslation')) {
            $translated = $product->getTranslation('customFields');
            if (\is_array($translated)) {
                $fields = $translated;
            }
        }

        if ($fields === [] && method_exists($product, 'getTranslated')) {
            $translated = $product->getTranslated();
            if (isset($translated['customFields']) && \is_array($translated['customFields'])) {
                $fields = $translated['customFields'];
            }
        }

        if ($fields === [] && method_exists($product, 'getCustomFields')) {
            $customFields = $product->getCustomFields();
            if (\is_array($customFields)) {
                $fields = $customFields;
            }
        }

        return $fields[self::CUSTOM_FIELD] ?? null;
    }

    private function isFlagEnabled(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    private function hasZeroUnitPrice(object $product): bool
    {
        $vars = method_exists($product, 'getVars') ? $product->getVars() : [];

        $tierPrices = $vars['calculatedPrices'] ?? null;
        if (\is_object($tierPrices) && method_exists($tierPrices, 'count') && $tierPrices->count() > 0 && method_exists($tierPrices, 'last')) {
            $last = $tierPrices->last();
            if (\is_object($last) && method_exists($last, 'getUnitPrice')) {
                return (float) $last->getUnitPrice() === 0.0;
            }
        }

        $calculated = $vars['calculatedPrice'] ?? null;
        if (\is_object($calculated) && method_exists($calculated, 'getUnitPrice')) {
            return (float) $calculated->getUnitPrice() === 0.0;
        }

        return false;
    }
}
