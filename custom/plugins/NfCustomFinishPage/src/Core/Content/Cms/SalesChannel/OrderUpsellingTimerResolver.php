<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Content\Cms\SalesChannel;

use Nf\CustomFinishPage\Service\DiscountCalculatorTrait;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;

class OrderUpsellingTimerResolver extends AbstractCmsElementResolver
{
    use DiscountCalculatorTrait;

    public function __construct(
        private readonly SalesChannelRepository $productRepository,
        private readonly EntityRepository $nfTimerRepository,
    ) {
    }

    public function getType(): string
    {
        return 'order-upselling-timer';
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $request = $resolverContext->getRequest();
        $orderId = $request->get('orderId')
            ?? $request->attributes->get('orderId')
            ?? $request->query->get('orderId');

        if (!\is_string($orderId) || $orderId === '') {
            return;
        }

        $existingTimer = $this->getExistingTimer($orderId, $resolverContext);
        if ($existingTimer === null) {
            return;
        }

        $upsellProducts = $existingTimer->get('products');
        $endedAt = $existingTimer->get('endedAt');
        if (!$upsellProducts || $upsellProducts->count() === 0) {
            return;
        }

        $slot->setData(new ArrayEntity([
            'products' => $upsellProducts,
            'endedAt' => $endedAt,
        ]));
    }

    private function getExistingTimer(string $orderId, ResolverContext $resolverContext): ?ArrayEntity
    {
        $context = $resolverContext->getSalesChannelContext();
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $orderId));
        $criteria->addAssociation('products');

        /** @var ArrayEntity|null $timer */
        $timer = $this->nfTimerRepository->search($criteria, $context->getContext())->first();
        if (!$timer) {
            return null;
        }

        $baseProducts = $timer->get('products');
        if ($baseProducts) {
            $productIds = $baseProducts->getIds();
            $productCriteria = new Criteria($productIds);
            $productCriteria->addAssociation('cover.media');
            $productCriteria->addAssociation('prices');
            $products = $this->productRepository->search($productCriteria, $context)->getEntities();
            $timer->assign(['products' => $products]);
        }

        return $timer;
    }
}
