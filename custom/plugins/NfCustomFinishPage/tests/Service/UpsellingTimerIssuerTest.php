<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nf\CustomFinishPage\Service\UpsellingTimerIssuer;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class UpsellingTimerIssuerTest extends TestCase
{
    public function testCreateWritesOrderVersionId(): void
    {
        $orderId = Uuid::randomHex();
        $created = null;

        $timerRepo = $this->createMock(EntityRepository::class);
        $timerRepo->method('searchIds')->willReturn(new IdSearchResult(0, [], new Criteria(), Context::createDefaultContext()));
        $timerRepo->expects($this->once())
            ->method('create')
            ->willReturnCallback(function (array $payload) use (&$created) {
                $created = $payload[0];

                return $this->createStub(EntityWrittenContainerEvent::class);
            });

        $issuer = new UpsellingTimerIssuer(
            $this->createMock(EntityRepository::class),
            $this->productRepositoryWithUpsell(),
            $timerRepo,
        );
        $issuer->ensureForOrder($this->order($orderId), $this->slotConfig(), $this->salesChannel());

        $this->assertIsArray($created);
        $this->assertSame($orderId, $created['orderId']);
        $this->assertSame(Defaults::LIVE_VERSION, $created['orderVersionId']);
        $this->assertNotNull($created['customerId']);
    }

    public function testUniqueViolationDoesNotCreateSecondRow(): void
    {
        $timerRepo = $this->createMock(EntityRepository::class);
        $timerRepo->method('searchIds')->willReturn(new IdSearchResult(0, [], new Criteria(), Context::createDefaultContext()));
        $timerRepo->expects($this->once())
            ->method('create')
            ->willThrowException($this->createMock(UniqueConstraintViolationException::class));

        $issuer = new UpsellingTimerIssuer(
            $this->createMock(EntityRepository::class),
            $this->productRepositoryWithUpsell(),
            $timerRepo,
        );
        $issuer->ensureForOrder($this->order(Uuid::randomHex()), $this->slotConfig(), $this->salesChannel());
        $this->addToAssertionCount(1);
    }


    public function testMissingOrderCustomerUsesSalesChannelCustomer(): void
    {
        $customerId = Uuid::randomHex();
        $created = null;
        $timerRepo = $this->createMock(EntityRepository::class);
        $timerRepo->method('searchIds')->willReturn(new IdSearchResult(0, [], new Criteria(), Context::createDefaultContext()));
        $timerRepo->expects($this->once())
            ->method('create')
            ->willReturnCallback(function (array $payload) use (&$created) {
                $created = $payload[0];

                return $this->createStub(EntityWrittenContainerEvent::class);
            });

        $orderRepo = $this->createMock(EntityRepository::class);
        $orderRepo->method('search')->willReturn(new EntitySearchResult(
            'order',
            0,
            new OrderCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext()
        ));

        $issuer = new UpsellingTimerIssuer(
            $orderRepo,
            $this->productRepositoryWithUpsell(),
            $timerRepo,
        );
        $order = $this->order(Uuid::randomHex(), withCustomer: false);
        $issuer->ensureForOrder($order, $this->slotConfig(), $this->salesChannel($customerId));

        $this->assertIsArray($created);
        $this->assertSame($customerId, $created['customerId']);
    }

    public function testExistingTimerIsNotRewritten(): void
    {
        $timerRepo = $this->createMock(EntityRepository::class);
        $timerRepo->method('searchIds')->willReturn(new IdSearchResult(1, [['primaryKey' => Uuid::randomHex(), 'data' => []]], new Criteria(), Context::createDefaultContext()));
        $timerRepo->expects($this->never())->method('create');

        $issuer = new UpsellingTimerIssuer(
            $this->createMock(EntityRepository::class),
            $this->createMock(SalesChannelRepository::class),
            $timerRepo,
        );
        $issuer->ensureForOrder($this->order(Uuid::randomHex()), $this->slotConfig(), $this->salesChannel());
    }

    /**
     * @return array<string, array{source: string, value: mixed}>
     */
    private function slotConfig(): array
    {
        return [
            'discountAmount' => ['source' => 'static', 'value' => 10],
            'durationMinutes' => ['source' => 'static', 'value' => 30],
            'crossSellingGroupNames' => ['source' => 'static', 'value' => []],
        ];
    }

    private function order(string $orderId, bool $withCustomer = true): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId($orderId);
        $order->setVersionId(Defaults::LIVE_VERSION);

        $lineItem = new OrderLineItemEntity();
        $lineItem->setId(Uuid::randomHex());
        $lineItem->setType(LineItem::PRODUCT_LINE_ITEM_TYPE);
        $lineItem->setProductId(Uuid::randomHex());
        $lineItem->setReferencedId($lineItem->getProductId());
        $order->setLineItems(new OrderLineItemCollection([$lineItem]));

        if ($withCustomer) {
            $orderCustomer = new OrderCustomerEntity();
            $orderCustomer->setUniqueIdentifier(Uuid::randomHex());
            $orderCustomer->setCustomerId(Uuid::randomHex());
            $order->setOrderCustomer($orderCustomer);
        }

        return $order;
    }

    private function productRepositoryWithUpsell(): SalesChannelRepository
    {
        $orderedProductId = null;
        $repo = $this->createMock(SalesChannelRepository::class);
        $repo->method('search')->willReturnCallback(function (Criteria $criteria) {
            $productInOrder = new SalesChannelProductEntity();
            $ids = $criteria->getIds();
            $productInOrder->setId(\is_array($ids) && $ids !== [] ? (string) array_values($ids)[0] : Uuid::randomHex());

            $upsell = new SalesChannelProductEntity();
            $upsell->setId(Uuid::randomHex());

            $assigned = new \Shopware\Core\Content\Product\Aggregate\ProductCrossSellingAssignedProducts\ProductCrossSellingAssignedProductsEntity();
            $assigned->setId(Uuid::randomHex());
            $assigned->setProduct($upsell);

            $cross = new \Shopware\Core\Content\Product\Aggregate\ProductCrossSelling\ProductCrossSellingEntity();
            $cross->setId(Uuid::randomHex());
            $cross->setName('upsell');
            $cross->setAssignedProducts(new \Shopware\Core\Content\Product\Aggregate\ProductCrossSellingAssignedProducts\ProductCrossSellingAssignedProductsCollection([$assigned]));

            $productInOrder->setCrossSellings(new \Shopware\Core\Content\Product\Aggregate\ProductCrossSelling\ProductCrossSellingCollection([$cross]));

            return new EntitySearchResult(
                'product',
                1,
                new ProductCollection([$productInOrder]),
                null,
                $criteria,
                Context::createDefaultContext()
            );
        });

        return $repo;
    }

    private function salesChannel(?string $customerId = null): SalesChannelContext
    {
        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $context->method('getCustomerId')->willReturn($customerId);

        return $context;
    }
}
