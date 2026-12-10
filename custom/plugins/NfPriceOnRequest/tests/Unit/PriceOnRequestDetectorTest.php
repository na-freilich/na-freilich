<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Tests\Unit;

use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class PriceOnRequestDetectorTest extends TestCase
{
    public function testCustomFieldFlag(): void
    {
        $detector = $this->detector(true);
        $product = $this->product(['nf_price_on_request' => true], 19.99);

        static::assertTrue($detector->isProductOnRequest($product, $this->context()));
    }

    public function testZeroPriceWhenEnabled(): void
    {
        $detector = $this->detector(true);
        $product = $this->product([], 0.0);

        static::assertTrue($detector->isProductOnRequest($product, $this->context()));
    }

    public function testZeroPriceWhenDisabled(): void
    {
        $detector = $this->detector(false);
        $product = $this->product([], 0.0);

        static::assertFalse($detector->isProductOnRequest($product, $this->context()));
    }

    public function testNormalProduct(): void
    {
        $detector = $this->detector(true);
        $product = $this->product([], 12.5);

        static::assertFalse($detector->isProductOnRequest($product, $this->context()));
    }

    public function testNullCalculatedPriceIsNotOnRequest(): void
    {
        $detector = $this->detector(true);
        $product = new SalesChannelProductEntity();
        $product->setId(Uuid::randomHex());
        $product->setTranslated(['customFields' => []]);

        static::assertFalse($detector->isProductOnRequest($product, $this->context()));
    }

    public function testLineItemFlag(): void
    {
        $detector = $this->detector(false);
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, Uuid::randomHex(), 1);
        $item->setPayload(['customFields' => ['nf_price_on_request' => true]]);
        $item->setPrice($this->price(50.0));

        static::assertTrue($detector->isLineItemOnRequest($item, $this->context()));
    }

    public function testLineItemZeroPrice(): void
    {
        $detector = $this->detector(true);
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, Uuid::randomHex(), 1);
        $item->setPayload(['customFields' => []]);
        $item->setPrice($this->price(0.0));

        static::assertTrue($detector->isLineItemOnRequest($item, $this->context()));
    }

    private function detector(bool $zeroPrice): PriceOnRequestDetector
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn($zeroPrice);

        return new PriceOnRequestDetector($config);
    }

    private function context(): SalesChannelContext
    {
        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn(Uuid::randomHex());

        return $context;
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function product(array $customFields, float $unitPrice): SalesChannelProductEntity
    {
        $product = new SalesChannelProductEntity();
        $product->setId(Uuid::randomHex());
        $product->setTranslated(['customFields' => $customFields]);
        $product->setCustomFields($customFields);
        $product->setCalculatedPrice($this->price($unitPrice));

        return $product;
    }

    private function price(float $unitPrice): CalculatedPrice
    {
        return new CalculatedPrice($unitPrice, $unitPrice, new CalculatedTaxCollection(), new TaxRuleCollection());
    }
}
