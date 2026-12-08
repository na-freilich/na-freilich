<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Core\Content\Cms\SalesChannel;

use Nf\CustomFinishPage\Core\Content\Cms\SalesChannel\OrderPromotionResolver;
use Nf\CustomFinishPage\Service\ReferralCodeIssuer;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

class OrderPromotionResolverTest extends TestCase
{
    public function testEnrichReadsExistingCodesWithoutIssuing(): void
    {
        $orderId = Uuid::randomHex();
        $issuer = $this->createMock(ReferralCodeIssuer::class);
        $issuer->expects($this->once())
            ->method('findForOrder')
            ->with($orderId, $this->isInstanceOf(Context::class))
            ->willReturn([
                'referralCodeFriend' => 'FRIEND-R',
                'referralCodeOwner' => 'SAVE-R',
            ]);
        $issuer->expects($this->never())->method('ensureForOrder');

        $resolver = new OrderPromotionResolver($issuer);
        $slot = new CmsSlotEntity();
        $resolver->enrich($slot, $this->resolverContext($orderId), new ElementDataCollection());

        $data = $slot->getData();
        $this->assertInstanceOf(ArrayStruct::class, $data);
        $this->assertSame('FRIEND-R', $data->get('referralCodeFriend'));
    }

    public function testEnrichDoesNothingWithoutCodes(): void
    {
        $issuer = $this->createMock(ReferralCodeIssuer::class);
        $issuer->method('findForOrder')->willReturn(null);
        $issuer->expects($this->never())->method('ensureForOrder');

        $resolver = new OrderPromotionResolver($issuer);
        $slot = new CmsSlotEntity();
        $resolver->enrich($slot, $this->resolverContext(Uuid::randomHex()), new ElementDataCollection());

        $this->assertNull($slot->getData());
    }

    private function resolverContext(string $orderId): ResolverContext
    {
        $request = new Request(['orderId' => $orderId]);
        $salesChannel = $this->createMock(SalesChannelContext::class);
        $salesChannel->method('getContext')->willReturn(Context::createDefaultContext());

        return new ResolverContext($salesChannel, $request);
    }
}
