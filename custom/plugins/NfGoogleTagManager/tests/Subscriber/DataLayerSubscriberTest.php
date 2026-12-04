<?php declare(strict_types=1);

namespace NfGoogleTagManager\Tests\Subscriber;

use NfGoogleTagManager\Components\BeginCheckoutTracker;
use NfGoogleTagManager\Components\DataLayerMapper;
use NfGoogleTagManager\Components\ItemPropertyMap;
use NfGoogleTagManager\Subscriber\DataLayerSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Content\Product\Events\ProductListingCriteriaEvent;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingResult;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPage;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPage;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Register\CheckoutRegisterPage;
use Shopware\Storefront\Page\Checkout\Register\CheckoutRegisterPageLoadedEvent;
use Symfony\Component\HttpFoundation\Request;

class DataLayerSubscriberTest extends TestCase
{
    public function testConstructAcceptsFiveArgumentsFromAStaleContainer(): void
    {
        $subscriber = new DataLayerSubscriber(
            $this->createMock(SystemConfigService::class),
            $this->createMock(DataLayerMapper::class),
            $this->createMock(SalesChannelRepository::class),
            $this->createMock(ItemPropertyMap::class),
            $this->createMock(BeginCheckoutTracker::class),
        );

        static::assertInstanceOf(DataLayerSubscriber::class, $subscriber);
    }

    public function testListingResultDoesNotCrashWithoutVariantResolver(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(true);

        $subscriber = new DataLayerSubscriber(
            $config,
            $this->createMock(DataLayerMapper::class),
            $this->createMock(SalesChannelRepository::class),
            $this->createMock(ItemPropertyMap::class),
            $this->createMock(BeginCheckoutTracker::class),
        );

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn('sales-channel-id');

        $result = new ProductListingResult(
            'product',
            0,
            new ProductCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext()
        );

        $event = new ProductListingResultEvent(new Request(), $result, $context);

        $subscriber->onListingResult($event);

        static::assertCount(0, $result->getEntities());
    }

    public function testListingCriteriaDoesNotAddParentAssociation(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(true);

        $subscriber = new DataLayerSubscriber(
            $config,
            $this->createMock(DataLayerMapper::class),
            $this->createMock(SalesChannelRepository::class),
            $this->createMock(ItemPropertyMap::class),
            $this->createMock(BeginCheckoutTracker::class),
        );

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn('sales-channel-id');

        $criteria = new Criteria();
        $event = new ProductListingCriteriaEvent(new Request(), $criteria, $context);
        $subscriber->onListingCriteria($event);

        static::assertFalse($criteria->hasAssociation('parent'));
        static::assertTrue($criteria->hasAssociation('manufacturer'));
        static::assertTrue($criteria->hasAssociation('options'));
    }

    public function testCartProductLoadDoesNotAddParentAssociation(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(true);

        $captured = null;
        $repo = $this->createMock(SalesChannelRepository::class);
        $repo->expects(static::once())
            ->method('search')
            ->willReturnCallback(function (Criteria $criteria) use (&$captured): EntitySearchResult {
                $captured = $criteria;

                return new EntitySearchResult(
                    'product',
                    0,
                    new SalesChannelProductCollection(),
                    null,
                    $criteria,
                    Context::createDefaultContext()
                );
            });

        $map = $this->createMock(ItemPropertyMap::class);
        $map->method('forSalesChannel')->willReturn([]);

        $subscriber = new DataLayerSubscriber(
            $config,
            new DataLayerMapper(),
            $repo,
            $map,
            $this->createMock(BeginCheckoutTracker::class),
        );

        $currency = new CurrencyEntity();
        $currency->setId('eur');
        $currency->setIsoCode('EUR');

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn('sales-channel-id');
        $context->method('getCurrency')->willReturn($currency);

        $cart = new Cart('token');
        $cart->setPrice(new CartPrice(
            10.0,
            10.0,
            10.0,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            CartPrice::TAX_STATE_GROSS
        ));
        $cart->add(new LineItem('line-1', LineItem::PRODUCT_LINE_ITEM_TYPE, 'product-id', 1));

        $page = new CheckoutCartPage();
        $page->setCart($cart);
        $event = new CheckoutCartPageLoadedEvent($page, $context, new Request());

        $subscriber->onCartPageLoaded($event);

        static::assertInstanceOf(Criteria::class, $captured);
        static::assertFalse($captured->hasAssociation('parent'));
        static::assertTrue($captured->hasAssociation('manufacturer'));
    }

    public function testConfirmDoesNotPushCheckoutEventsOnPageLoad(): void
    {
        $subscriber = $this->checkoutSubscriber();
        $page = new CheckoutConfirmPage();
        $page->setCart($this->cartWithProduct());
        $event = new CheckoutConfirmPageLoadedEvent($page, $this->currencyContext(), new Request());

        $subscriber->onCheckoutConfirmLoaded($event);

        static::assertTrue($page->hasExtension('nfGtmCartItems'));
        static::assertTrue($page->hasExtension('nfGtmBeginCheckout'));
        static::assertSame('token', $page->getExtension('nfGtmBeginCheckout')->get('token'));
        static::assertFalse($page->hasExtension('nfGtmDataLayer'));
        static::assertFalse($page->hasExtension('nfGtmShippingDataLayer'));
        static::assertFalse($page->hasExtension('nfGtmPaymentDataLayer'));
    }

    public function testRegisterDoesNotPushBeginCheckoutOnPageLoad(): void
    {
        $subscriber = $this->checkoutSubscriber();
        $page = new CheckoutRegisterPage();
        $page->setCart($this->cartWithProduct());
        $event = new CheckoutRegisterPageLoadedEvent($page, $this->currencyContext(), new Request());

        $subscriber->onCheckoutRegisterLoaded($event);

        static::assertTrue($page->hasExtension('nfGtmCartItems'));
        static::assertTrue($page->hasExtension('nfGtmBeginCheckout'));
        static::assertSame('token', $page->getExtension('nfGtmBeginCheckout')->get('token'));
        static::assertFalse($page->hasExtension('nfGtmDataLayer'));
    }

    private function checkoutSubscriber(): DataLayerSubscriber
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(true);

        $map = $this->createMock(ItemPropertyMap::class);
        $map->method('forSalesChannel')->willReturn([]);

        $repo = $this->createMock(SalesChannelRepository::class);
        $repo->method('search')->willReturn(new EntitySearchResult(
            'product',
            0,
            new SalesChannelProductCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext()
        ));

        return new DataLayerSubscriber(
            $config,
            new DataLayerMapper(),
            $repo,
            $map,
            $this->createMock(BeginCheckoutTracker::class),
        );
    }

    private function currencyContext(): SalesChannelContext
    {
        $currency = new CurrencyEntity();
        $currency->setId('eur');
        $currency->setIsoCode('EUR');

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn('sales-channel-id');
        $context->method('getCurrency')->willReturn($currency);

        return $context;
    }

    private function cartWithProduct(): Cart
    {
        $cart = new Cart('token');
        $cart->setPrice(new CartPrice(
            10.0,
            10.0,
            10.0,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            CartPrice::TAX_STATE_GROSS
        ));
        $cart->add(new LineItem('line-1', LineItem::PRODUCT_LINE_ITEM_TYPE, 'product-id', 1));

        return $cart;
    }
}
