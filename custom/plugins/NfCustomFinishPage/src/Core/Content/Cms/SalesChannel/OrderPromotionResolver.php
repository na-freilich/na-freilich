<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Content\Cms\SalesChannel;

use Nf\CustomFinishPage\Service\ReferralCodeIssuer;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;

class OrderPromotionResolver extends AbstractCmsElementResolver
{
    public function __construct(
        private readonly ReferralCodeIssuer $referralCodeIssuer,
    ) {
    }

    public function getType(): string
    {
        return 'order-promotion';
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $orderId = $this->resolveOrderId($resolverContext);
        if ($orderId === null || !Uuid::isValid($orderId)) {
            return;
        }

        $existingCodes = $this->referralCodeIssuer->findForOrder(
            $orderId,
            $resolverContext->getSalesChannelContext()->getContext()
        );
        if ($existingCodes === null) {
            return;
        }

        $slot->setData(new ArrayStruct($existingCodes));
    }

    private function resolveOrderId(ResolverContext $resolverContext): ?string
    {
        $request = $resolverContext->getRequest();
        $orderId = $request->get('orderId')
            ?? $request->attributes->get('orderId')
            ?? $request->query->get('orderId');

        if (!\is_string($orderId) || $orderId === '') {
            $params = $request->attributes->get('_route_params');
            $orderId = \is_array($params) ? ($params['orderId'] ?? null) : null;
        }

        return \is_string($orderId) && $orderId !== '' ? $orderId : null;
    }
}
