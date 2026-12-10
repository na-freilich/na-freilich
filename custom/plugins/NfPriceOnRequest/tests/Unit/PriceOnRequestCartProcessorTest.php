<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Tests\Unit;

use Nf\PriceOnRequest\Cart\PriceOnRequestCartError;
use Nf\PriceOnRequest\Cart\PriceOnRequestCartProcessor;
use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class PriceOnRequestCartProcessorTest extends TestCase
{
    public function testRemovesFlaggedProduct(): void
    {
        $processor = new PriceOnRequestCartProcessor($this->detector(false));
        $toCalculate = new Cart('test');
        $item = $this->productItem(['nf_price_on_request' => true], 10.0);
        $toCalculate->add($item);

        $processor->process(
            new CartDataCollection(),
            new Cart('original'),
            $toCalculate,
            $this->context(),
            new CartBehavior(),
        );

        static::assertCount(0, $toCalculate->getLineItems());
        $error = $toCalculate->getErrors()->first();
        static::assertInstanceOf(PriceOnRequestCartError::class, $error);
        static::assertSame('Demo', $error->getName());
        static::assertSame('price-on-request', $error->getMessageKey());
    }

    public function testRemovesZeroPriceWhenEnabled(): void
    {
        $processor = new PriceOnRequestCartProcessor($this->detector(true));
        $toCalculate = new Cart('test');
        $toCalculate->add($this->productItem([], 0.0));

        $processor->process(
            new CartDataCollection(),
            new Cart('original'),
            $toCalculate,
            $this->context(),
            new CartBehavior(),
        );

        static::assertCount(0, $toCalculate->getLineItems());
        static::assertNotEmpty($toCalculate->getErrors());
    }

    public function testKeepsNormalProduct(): void
    {
        $processor = new PriceOnRequestCartProcessor($this->detector(true));
        $toCalculate = new Cart('test');
        $item = $this->productItem([], 19.99);
        $toCalculate->add($item);

        $processor->process(
            new CartDataCollection(),
            new Cart('original'),
            $toCalculate,
            $this->context(),
            new CartBehavior(),
        );

        static::assertCount(1, $toCalculate->getLineItems());
        static::assertCount(0, $toCalculate->getErrors());
    }

    /**
     * @param array<string, mixed> $customFields
     */
    private function productItem(array $customFields, float $unitPrice): LineItem
    {
        $item = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, Uuid::randomHex(), 1);
        $item->setLabel('Demo');
        $item->setStackable(true);
        $item->setPayload(['customFields' => $customFields]);
        $item->setPrice(new CalculatedPrice($unitPrice, $unitPrice, new CalculatedTaxCollection(), new TaxRuleCollection()));

        return $item;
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
}
