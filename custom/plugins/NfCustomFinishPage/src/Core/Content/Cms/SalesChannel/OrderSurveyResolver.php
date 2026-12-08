<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Content\Cms\SalesChannel;

use Nf\CustomFinishPage\Core\Content\PostPurchaseAnswer\PostPurchaseAnswerCollection;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;

class OrderSurveyResolver extends AbstractCmsElementResolver
{
    /**
     * @param EntityRepository<PostPurchaseAnswerCollection> $answerRepository
     */
    public function __construct(
        private readonly EntityRepository $answerRepository,
    ) {
    }

    public function getType(): string
    {
        return 'order-survey';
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
            $params = $request->attributes->get('_route_params');
            $orderId = \is_array($params) ? ($params['orderId'] ?? null) : null;
        }

        $alreadySubmitted = false;
        if (\is_string($orderId) && Uuid::isValid($orderId)) {
            $criteria = new Criteria();
            $criteria->addFilter(new EqualsFilter('orderId', $orderId));
            $alreadySubmitted = $this->answerRepository
                ->searchIds($criteria, $resolverContext->getSalesChannelContext()->getContext())
                ->getTotal() > 0;
        }

        $slot->setData(new ArrayStruct(['alreadySubmitted' => $alreadySubmitted]));
    }
}
