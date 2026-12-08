<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nf\CustomFinishPage\Service\ReferralCodeIssuer;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Promotion\PromotionCollection;
use Shopware\Core\Checkout\Promotion\PromotionDefinition;
use Shopware\Core\Checkout\Promotion\PromotionEntity;
use Shopware\Core\Checkout\Promotion\Util\PromotionCodeService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class ReferralCodeIssuerTest extends TestCase
{
    public function testGuestOrderPersistsCodesWithoutCustomerId(): void
    {
        $orderId = Uuid::randomHex();
        $friendPromo = $this->promotion('FRIEND-%s%s%d%s%s');
        $ownerPromo = $this->promotion('SAVE-%s%s%d%s%s');

        $promotionRepo = $this->createMock(EntityRepository::class);
        $promotionRepo->method('search')->willReturnOnConsecutiveCalls(
            $this->promotionResult($friendPromo),
            $this->promotionResult($ownerPromo),
        );

        $codeRepo = $this->createMock(EntityRepository::class);
        $codeRepo->expects($this->exactly(2))->method('create');

        $codeService = $this->createMock(PromotionCodeService::class);
        $codeService->method('generateIndividualCodes')->willReturnOnConsecutiveCalls(['FRIEND-GUEST'], ['SAVE-GUEST']);

        $created = null;
        $orderCodeRepo = $this->createMock(EntityRepository::class);
        $orderCodeRepo->method('search')->willReturn($this->emptyArrayResult());
        $orderCodeRepo->expects($this->once())
            ->method('create')
            ->willReturnCallback(function (array $payload) use (&$created) {
                $created = $payload[0];

                return $this->createStub(EntityWrittenContainerEvent::class);
            });

        $orderRepo = $this->createMock(EntityRepository::class);
        $orderRepo->method('search')->willReturn($this->orderResult($this->guestOrder($orderId)));

        $issuer = new ReferralCodeIssuer($promotionRepo, $codeRepo, $codeService, $orderCodeRepo, $orderRepo);
        $codes = $issuer->ensureForOrder($this->guestOrder($orderId), $this->salesChannel(null));

        $this->assertIsArray($created);
        $this->assertSame($orderId, $created['orderId']);
        $this->assertArrayHasKey('orderVersionId', $created);
        $this->assertNull($created['customerId']);
        $this->assertSame('FRIEND-GUEST', $created['friendCode']);
        $this->assertSame('SAVE-GUEST', $created['ownerCode']);
        $this->assertSame('FRIEND-GUEST', $codes['referralCodeFriend']);
    }

    public function testGenerationFailureDoesNotExposePlaceholder(): void
    {
        $orderId = Uuid::randomHex();
        $promotionRepo = $this->createMock(EntityRepository::class);
        $promotionRepo->method('search')->willReturn($this->promotionResult($this->promotion('FRIEND-%s')));

        $codeService = $this->createMock(PromotionCodeService::class);
        $codeService->method('generateIndividualCodes')->willThrowException(new \RuntimeException('fail'));

        $orderCodeRepo = $this->createMock(EntityRepository::class);
        $orderCodeRepo->method('search')->willReturn($this->emptyArrayResult());
        $orderCodeRepo->expects($this->never())->method('create');

        $orderRepo = $this->createMock(EntityRepository::class);
        $orderRepo->method('search')->willReturn($this->orderResult($this->guestOrder($orderId)));

        $issuer = new ReferralCodeIssuer(
            $promotionRepo,
            $this->createMock(EntityRepository::class),
            $codeService,
            $orderCodeRepo,
            $orderRepo
        );
        $this->assertNull($issuer->ensureForOrder($this->guestOrder($orderId), $this->salesChannel(null)));
    }

    public function testDuplicateOrderIdDoesNotCreateSecondRow(): void
    {
        $orderId = Uuid::randomHex();
        $existing = new ArrayEntity([
            'id' => Uuid::randomHex(),
            'friendCode' => 'FRIEND-EXISTING',
            'ownerCode' => 'SAVE-EXISTING',
        ]);
        $existing->internalSetEntityData('array-entity', new \Shopware\Core\Framework\DataAbstractionLayer\FieldVisibility([]));

        $orderCodeRepo = $this->createMock(EntityRepository::class);
        $orderCodeRepo->expects($this->once())->method('search')->willReturn($this->arrayResult($existing));
        $orderCodeRepo->expects($this->never())->method('create');

        $issuer = new ReferralCodeIssuer(
            $this->createMock(EntityRepository::class),
            $this->createMock(EntityRepository::class),
            $this->createMock(PromotionCodeService::class),
            $orderCodeRepo,
            $this->createMock(EntityRepository::class)
        );
        $codes = $issuer->ensureForOrder($this->guestOrder($orderId), $this->salesChannel(Uuid::randomHex()));
        $this->assertSame('FRIEND-EXISTING', $codes['referralCodeFriend']);
    }

    public function testUniqueViolationReloadsExistingRow(): void
    {
        $orderId = Uuid::randomHex();
        $friendPromo = $this->promotion('FRIEND-%s');
        $ownerPromo = $this->promotion('SAVE-%s');

        $promotionRepo = $this->createMock(EntityRepository::class);
        $promotionRepo->method('search')->willReturnOnConsecutiveCalls(
            $this->promotionResult($friendPromo),
            $this->promotionResult($ownerPromo),
        );

        $codeService = $this->createMock(PromotionCodeService::class);
        $codeService->method('generateIndividualCodes')->willReturnOnConsecutiveCalls(['FRIEND-A'], ['SAVE-A']);

        $existing = new ArrayEntity([
            'id' => Uuid::randomHex(),
            'friendCode' => 'FRIEND-A',
            'ownerCode' => 'SAVE-A',
        ]);

        $orderCodeRepo = $this->createMock(EntityRepository::class);
        $orderCodeRepo->method('search')->willReturnOnConsecutiveCalls(
            $this->emptyArrayResult(),
            $this->arrayResult($existing),
        );
        $orderCodeRepo->method('create')->willThrowException($this->createMock(UniqueConstraintViolationException::class));

        $orderRepo = $this->createMock(EntityRepository::class);
        $orderRepo->method('search')->willReturn($this->orderResult($this->guestOrder($orderId)));

        $issuer = new ReferralCodeIssuer(
            $promotionRepo,
            $this->createMock(EntityRepository::class),
            $codeService,
            $orderCodeRepo,
            $orderRepo
        );
        $codes = $issuer->ensureForOrder($this->guestOrder($orderId), $this->salesChannel(null));
        $this->assertSame('FRIEND-A', $codes['referralCodeFriend']);
    }

    private function salesChannel(?string $customerId): SalesChannelContext
    {
        $salesChannel = $this->createMock(SalesChannelContext::class);
        $salesChannel->method('getCustomerId')->willReturn($customerId);
        $salesChannel->method('getContext')->willReturn(Context::createDefaultContext());

        return $salesChannel;
    }

    private function promotion(string $pattern): PromotionEntity
    {
        $promotion = new PromotionEntity();
        $promotion->setId(Uuid::randomHex());
        $promotion->setIndividualCodePattern($pattern);

        return $promotion;
    }

    private function guestOrder(string $orderId): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId($orderId);
        $orderCustomer = new OrderCustomerEntity();
        $orderCustomer->setEmail('guest@example.com');
        $order->setOrderCustomer($orderCustomer);

        return $order;
    }

    private function promotionResult(PromotionEntity $promotion): EntitySearchResult
    {
        return new EntitySearchResult(
            PromotionDefinition::ENTITY_NAME,
            1,
            new PromotionCollection([$promotion]),
            null,
            new Criteria(),
            Context::createDefaultContext()
        );
    }

    private function orderResult(OrderEntity $order): EntitySearchResult
    {
        $collection = new \Shopware\Core\Checkout\Order\OrderCollection([$order]);

        return new EntitySearchResult(
            'order',
            1,
            $collection,
            null,
            new Criteria(),
            Context::createDefaultContext()
        );
    }

    private function emptyArrayResult(): EntitySearchResult
    {
        return new EntitySearchResult(
            'array-entity',
            0,
            new EntityCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext()
        );
    }

    private function arrayResult(ArrayEntity $entity): EntitySearchResult
    {
        return new EntitySearchResult(
            'array-entity',
            1,
            new EntityCollection([$entity]),
            null,
            new Criteria(),
            Context::createDefaultContext()
        );
    }
}
