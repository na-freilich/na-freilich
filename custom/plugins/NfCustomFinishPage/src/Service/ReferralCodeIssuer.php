<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Promotion\PromotionEntity;
use Shopware\Core\Checkout\Promotion\Util\PromotionCodeService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class ReferralCodeIssuer
{
    public function __construct(
        private readonly EntityRepository $promotionRepository,
        private readonly EntityRepository $individualCodeRepository,
        private readonly PromotionCodeService $codeService,
        private readonly EntityRepository $promotionOrderCodeRepository,
        private readonly EntityRepository $orderRepository,
    ) {
    }

    /**
     * @return array{referralCodeFriend: string, referralCodeOwner: string}|null
     */
    public function findForOrder(string $orderId, Context $context): ?array
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $orderId));
        $criteria->setLimit(1);

        $result = $this->promotionOrderCodeRepository->search($criteria, $context)->first();
        if (!$result instanceof ArrayEntity && $result === null) {
            return null;
        }
        if ($result === null) {
            return null;
        }

        $friend = $result->get('friendCode');
        $owner = $result->get('ownerCode');
        if (!\is_string($friend) || $friend === '' || !\is_string($owner) || $owner === '') {
            return null;
        }

        return [
            'referralCodeFriend' => $friend,
            'referralCodeOwner' => $owner,
        ];
    }

    /**
     * @return array{referralCodeFriend: string, referralCodeOwner: string}|null
     */
    public function ensureForOrder(OrderEntity $order, SalesChannelContext $salesChannelContext): ?array
    {
        $context = $salesChannelContext->getContext();
        $existing = $this->findForOrder($order->getId(), $context);
        if ($existing !== null) {
            return $existing;
        }

        $customerId = $salesChannelContext->getCustomerId()
            ?? $order->getOrderCustomer()?->getCustomerId();

        $friendPromo = $this->getPromotionByTechnicalTag('friend_promo', $context);
        $ownerPromo = $this->getPromotionByTechnicalTag('owner_promo', $context);
        if (!$friendPromo instanceof PromotionEntity || !$ownerPromo instanceof PromotionEntity) {
            return null;
        }

        try {
            $friendCode = $this->generateCode($friendPromo, $context);
            $ownerCode = $this->generateCode($ownerPromo, $context);
        } catch (\Throwable) {
            return null;
        }

        try {
            $this->promotionOrderCodeRepository->create([[
                'orderId' => $order->getId(),
                'orderVersionId' => $order->getVersionId() ?: Defaults::LIVE_VERSION,
                'customerId' => $customerId,
                'friendCode' => $friendCode,
                'ownerCode' => $ownerCode,
            ]], $context);
        } catch (\Throwable $exception) {
            if (!UniqueConstraint::isViolation($exception)) {
                return null;
            }

            return $this->findForOrder($order->getId(), $context);
        }

        return [
            'referralCodeFriend' => $friendCode,
            'referralCodeOwner' => $ownerCode,
        ];
    }

    public function ensureForOrderId(string $orderId, SalesChannelContext $salesChannelContext): ?array
    {
        $existing = $this->findForOrder($orderId, $salesChannelContext->getContext());
        if ($existing !== null) {
            return $existing;
        }

        $criteria = new Criteria([$orderId]);
        $criteria->addAssociation('orderCustomer');
        $order = $this->orderRepository->search($criteria, $salesChannelContext->getContext())->first();
        if (!$order instanceof OrderEntity) {
            return null;
        }

        return $this->ensureForOrder($order, $salesChannelContext);
    }

    private function generateCode(PromotionEntity $promotion, Context $context): string
    {
        $pattern = $promotion->getIndividualCodePattern();
        if (!\is_string($pattern) || $pattern === '') {
            throw new \RuntimeException('Missing individual code pattern');
        }

        $codes = $this->codeService->generateIndividualCodes($pattern, 1);
        $newCode = $codes[0] ?? null;
        if (!\is_string($newCode) || $newCode === '') {
            throw new \RuntimeException('Code generation returned empty result');
        }

        $this->individualCodeRepository->create([[
            'promotionId' => $promotion->getId(),
            'code' => $newCode,
        ]], $context);

        return $newCode;
    }

    private function getPromotionByTechnicalTag(string $tag, Context $context): ?PromotionEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('customFields.referral_type', $tag));
        $criteria->setLimit(1);

        $promotion = $this->promotionRepository->search($criteria, $context)->first();

        return $promotion instanceof PromotionEntity ? $promotion : null;
    }
}
