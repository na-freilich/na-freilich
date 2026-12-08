<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Content\Cms\SalesChannel;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;

class OrderProgressResolver extends AbstractCmsElementResolver
{
    public function __construct(
        private readonly EntityRepository $orderRepository
    ) {
    }

    public function getType(): string
    {
        return 'order-progress';
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $data = new ArrayStruct(['currentStep' => 1]);
        $request = $resolverContext->getRequest();

        $orderId = $request->get('orderId')
            ?? $request->attributes->get('orderId')
            ?? $request->query->get('orderId');

        if (!\is_string($orderId) || $orderId === '') {
            $params = $request->attributes->get('_route_params');
            $orderId = \is_array($params) ? ($params['orderId'] ?? null) : null;
        }

        if (\is_string($orderId) && Uuid::isValid($orderId)) {
            $criteria = new Criteria([$orderId]);
            $criteria->addAssociation('stateMachineState');
            $criteria->addAssociation('deliveries.stateMachineState');

            $order = $this->orderRepository->search($criteria, $resolverContext->getSalesChannelContext()->getContext())->first();

            if ($order instanceof OrderEntity) {
                $orderState = $order->getStateMachineState()?->getTechnicalName() ?? 'open';

                $delivery = $order->getDeliveries()?->first();
                $deliveryState = $delivery?->getStateMachineState()?->getTechnicalName() ?? 'open';

                $step = 1;

                if ($orderState === 'in_progress') {
                    $step = 2;
                }

                if (\in_array($deliveryState, ['shipped', 'shipped_partially', 'returned'], true)) {
                    $step = 3;
                }

                if ($orderState === 'completed') {
                    $step = 4;
                }

                $data->set('currentStep', $step);
            }
        }

        $slot->setData($data);
    }
}
