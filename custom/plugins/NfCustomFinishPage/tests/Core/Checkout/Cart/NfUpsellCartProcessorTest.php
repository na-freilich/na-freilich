<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Core\Checkout\Cart;

use Nf\CustomFinishPage\Core\Checkout\Cart\NfUpsellCartProcessor;
use Nf\CustomFinishPage\Service\UpsellPriceService;
use Nf\CustomFinishPage\Storefront\Subscriber\ProductPriceSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\ListPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\PriceCollection;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelEntityLoadedEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Content\Product\ProductDefinition;

class NfUpsellCartProcessorTest extends TestCase
{
    public function testDiscountIsAppliedOnceFromOriginalPrice(): void
    {
        $productId = Uuid::randomHex();
        $processor = $this->processor($this->upsellService(10.0), $this->calculator());

        $lineItem = $this->productLineItem($productId, 100.0);
        $toCalculate = $this->cartWith($lineItem);

        $processor->process(new CartDataCollection(), new Cart('orig'), $toCalculate, $this->salesChannelContext(), new CartBehavior());

        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $this->assertEqualsWithDelta(90.0, $definition->getPrice(), 0.001);
        $this->assertEqualsWithDelta(100.0, $lineItem->getPayloadValue('original_unit_price'), 0.001);
    }

    public function testAlreadyDiscountedDefinitionIsNotCutAgain(): void
    {
        $productId = Uuid::randomHex();
        $processor = $this->processor($this->upsellService(10.0), $this->calculator());

        $lineItem = $this->productLineItem($productId, 90.0);
        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $definition->setListPrice(100.0);
        $lineItem->setPayloadValue('original_unit_price', 100.0);

        $processor->process(new CartDataCollection(), new Cart('orig'), $this->cartWith($lineItem), $this->salesChannelContext(), new CartBehavior());

        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $this->assertEqualsWithDelta(90.0, $definition->getPrice(), 0.001);
    }

    public function testSubscriberAndProcessorTogetherDiscountOnce(): void
    {
        $productId = Uuid::randomHex();
        $upsell = $this->upsellService(10.0);
        $context = $this->salesChannelContext();

        $product = new SalesChannelProductEntity();
        $product->setId($productId);
        $product->setCalculatedPrice(new CalculatedPrice(100.0, 100.0, new CalculatedTaxCollection(), new TaxRuleCollection()));
        $product->setCalculatedPrices(new PriceCollection());

        $event = $this->getMockBuilder(SalesChannelEntityLoadedEvent::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesChannelContext', 'getEntities'])
            ->getMock();
        $event->method('getSalesChannelContext')->willReturn($context);
        $event->method('getEntities')->willReturn([$product]);

        (new ProductPriceSubscriber($upsell, $this->calculator()))->onProductsLoaded($event);

        $this->assertEqualsWithDelta(90.0, $product->getCalculatedPrice()->getUnitPrice(), 0.001);
        $extension = $product->getExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION);
        $this->assertInstanceOf(ArrayStruct::class, $extension);
        $this->assertEqualsWithDelta(100.0, (float) $extension->get('unitPrice'), 0.001);

        $lineItem = $this->productLineItem($productId, 90.0);
        $data = new CartDataCollection();
        $data->set('product-' . $productId, $product);

        $processor = $this->processor($upsell, $this->calculator());
        $processor->process($data, new Cart('orig'), $this->cartWith($lineItem), $context, new CartBehavior());

        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $this->assertEqualsWithDelta(90.0, $definition->getPrice(), 0.001);
        $this->assertEqualsWithDelta(100.0, $lineItem->getPayloadValue('original_unit_price'), 0.001);
    }

    public function testSubscriberRecalculatesTaxesViaCalculator(): void
    {
        $productId = Uuid::randomHex();
        $taxRules = new TaxRuleCollection();
        $calculator = $this->createMock(QuantityPriceCalculator::class);
        $calculator->expects($this->once())
            ->method('calculate')
            ->willReturnCallback(function (QuantityPriceDefinition $definition) use ($taxRules): CalculatedPrice {
                $this->assertSame($taxRules, $definition->getTaxRules());
                $this->assertEqualsWithDelta(90.0, $definition->getPrice(), 0.001);

                return new CalculatedPrice($definition->getPrice(), $definition->getPrice(), new CalculatedTaxCollection(), $definition->getTaxRules());
            });

        $product = new SalesChannelProductEntity();
        $product->setId($productId);
        $product->setCalculatedPrice(new CalculatedPrice(100.0, 100.0, new CalculatedTaxCollection(), $taxRules));
        $product->setCalculatedPrices(new PriceCollection());

        $event = $this->getMockBuilder(SalesChannelEntityLoadedEvent::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesChannelContext', 'getEntities'])
            ->getMock();
        $event->method('getSalesChannelContext')->willReturn($this->salesChannelContext());
        $event->method('getEntities')->willReturn([$product]);

        (new ProductPriceSubscriber($this->upsellService(10.0), $calculator))->onProductsLoaded($event);
        $this->assertEqualsWithDelta(90.0, $product->getCalculatedPrice()->getUnitPrice(), 0.001);
    }

    public function testStrikethroughListPriceIsNotUsedAsOriginal(): void
    {
        $productId = Uuid::randomHex();
        $processor = $this->processor($this->upsellService(10.0), $this->calculator());
        $lineItem = $this->productLineItem($productId, 80.0);
        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $definition->setListPrice(100.0);

        $processor->process(new CartDataCollection(), new Cart('orig'), $this->cartWith($lineItem), $this->salesChannelContext(), new CartBehavior());

        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $this->assertEqualsWithDelta(72.0, $definition->getPrice(), 0.001);
        $this->assertEqualsWithDelta(80.0, $lineItem->getPayloadValue('original_unit_price'), 0.001);
    }

    public function testDiscountUsesUnitPriceWhenListPriceIsHigher(): void
    {
        $productId = Uuid::randomHex();
        $upsell = $this->upsellService(10.0);
        $context = $this->salesChannelContext();
        $listPrice = ListPrice::createFromUnitPrice(80.0, 100.0);

        $product = new SalesChannelProductEntity();
        $product->setId($productId);
        $product->setCalculatedPrice(new CalculatedPrice(80.0, 80.0, new CalculatedTaxCollection(), new TaxRuleCollection(), 1, null, $listPrice));
        $product->setCalculatedPrices(new PriceCollection());

        $event = $this->getMockBuilder(SalesChannelEntityLoadedEvent::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSalesChannelContext', 'getEntities'])
            ->getMock();
        $event->method('getSalesChannelContext')->willReturn($context);
        $event->method('getEntities')->willReturn([$product]);

        (new ProductPriceSubscriber($upsell, $this->calculator()))->onProductsLoaded($event);

        $this->assertEqualsWithDelta(72.0, $product->getCalculatedPrice()->getUnitPrice(), 0.001);
        $this->assertLessThan(80.0, $product->getCalculatedPrice()->getUnitPrice());
        $extension = $product->getExtension(UpsellPriceService::CATALOG_PRICE_EXTENSION);
        $this->assertInstanceOf(ArrayStruct::class, $extension);
        $this->assertEqualsWithDelta(80.0, (float) $extension->get('unitPrice'), 0.001);

        $lineItem = $this->productLineItem($productId, 80.0);
        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $definition->setListPrice(100.0);

        $data = new CartDataCollection();
        $data->set('product-' . $productId, $product);
        $processor = $this->processor($upsell, $this->calculator());
        $processor->process($data, new Cart('orig'), $this->cartWith($lineItem), $context, new CartBehavior());

        $definition = $lineItem->getPriceDefinition();
        $this->assertInstanceOf(QuantityPriceDefinition::class, $definition);
        $this->assertEqualsWithDelta(72.0, $definition->getPrice(), 0.001);
        $this->assertLessThan(80.0, $definition->getPrice());
        $this->assertEqualsWithDelta(80.0, $lineItem->getPayloadValue('original_unit_price'), 0.001);
    }

    public function testZeroPercentTaxRulesAreKept(): void
    {
        $productId = Uuid::randomHex();
        $taxRules = new TaxRuleCollection();
        $calculator = $this->createMock(QuantityPriceCalculator::class);
        $calculator->expects($this->once())
            ->method('calculate')
            ->willReturnCallback(function (QuantityPriceDefinition $definition) use ($taxRules): CalculatedPrice {
                $this->assertSame($taxRules, $definition->getTaxRules());

                return new CalculatedPrice($definition->getPrice(), $definition->getPrice(), new CalculatedTaxCollection(), $definition->getTaxRules());
            });

        $lineItem = $this->productLineItem($productId, 50.0, $taxRules);
        $processor = $this->processor($this->upsellService(10.0), $calculator);
        $processor->process(new CartDataCollection(), new Cart('orig'), $this->cartWith($lineItem), $this->salesChannelContext(), new CartBehavior());
    }

    private function processor(UpsellPriceService $service, QuantityPriceCalculator $calculator): NfUpsellCartProcessor
    {
        return new NfUpsellCartProcessor($calculator, $service);
    }

    private function calculator(): QuantityPriceCalculator
    {
        $calculator = $this->createMock(QuantityPriceCalculator::class);
        $calculator->method('calculate')->willReturnCallback(
            static function (QuantityPriceDefinition $definition): CalculatedPrice {
                return new CalculatedPrice(
                    $definition->getPrice(),
                    $definition->getPrice() * $definition->getQuantity(),
                    new CalculatedTaxCollection(),
                    $definition->getTaxRules(),
                    $definition->getQuantity()
                );
            }
        );

        return $calculator;
    }

    private function upsellService(float $amount): UpsellPriceService
    {
        $service = $this->createMock(UpsellPriceService::class);
        $service->method('getActiveDiscount')->willReturn(new ArrayStruct([
            'amount' => $amount,
            'endedAt' => new \DateTime('+1 hour'),
        ]));

        return $service;
    }

    private function productLineItem(string $productId, float $unitPrice, ?TaxRuleCollection $taxRules = null): LineItem
    {
        $item = new LineItem($productId, LineItem::PRODUCT_LINE_ITEM_TYPE, $productId, 1);
        $item->setPriceDefinition(new QuantityPriceDefinition($unitPrice, $taxRules ?? new TaxRuleCollection(), 1));

        return $item;
    }

    private function cartWith(LineItem $lineItem): Cart
    {
        $cart = new Cart('calc');
        $cart->add($lineItem);

        return $cart;
    }

    private function salesChannelContext(): SalesChannelContext
    {
        $customer = new CustomerEntity();
        $customer->setId(Uuid::randomHex());
        $customer->setEmail('buyer@example.com');

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getCustomer')->willReturn($customer);

        return $context;
    }
}
