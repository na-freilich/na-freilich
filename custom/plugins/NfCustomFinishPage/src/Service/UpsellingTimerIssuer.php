<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class UpsellingTimerIssuer
{
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly SalesChannelRepository $productRepository,
        private readonly EntityRepository $nfTimerRepository,
    ) {
    }

    public function hasTimer(string $orderId, Context $context): bool
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('orderId', $orderId));
        $criteria->setLimit(1);

        return $this->nfTimerRepository->searchIds($criteria, $context)->getTotal() > 0;
    }

    /**
     * @param array<string, mixed> $slotConfig
     */
    public function ensureForOrder(OrderEntity $order, array $slotConfig, SalesChannelContext $salesChannelContext): void
    {
        $context = $salesChannelContext->getContext();
        if ($this->hasTimer($order->getId(), $context)) {
            return;
        }

        $order = $this->orderWithAssociations($order, $context);
        $lineItems = $order->getLineItems();
        if ($lineItems === null) {
            return;
        }

        $productIdsInOrder = $lineItems->fmap(static function ($lineItem) {
            return $lineItem->getProductId();
        });
        $productIdsInOrder = array_values(array_filter($productIdsInOrder, static fn ($id) => \is_string($id) && $id !== ''));
        if ($productIdsInOrder === []) {
            return;
        }

        $discountAmount = (float) $this->configValue($slotConfig, 'discountAmount', 10.0);
        $duration = (int) $this->configValue($slotConfig, 'durationMinutes', 15);
        if ($duration < 1) {
            $duration = 15;
        }
        $endedAt = (new \DateTimeImmutable())->add(new \DateInterval('PT' . $duration . 'M'));
        $targetNames = $this->configValue($slotConfig, 'crossSellingGroupNames', []);
        if (!\is_array($targetNames)) {
            $targetNames = [];
        }

        $customerId = $this->resolveCustomerId($order, $salesChannelContext);
        if ($customerId === null) {
            return;
        }

        $upsellProducts = $this->loadUpsellProducts($productIdsInOrder, $targetNames, $salesChannelContext);
        if ($upsellProducts->count() === 0) {
            return;
        }

        try {
            $this->nfTimerRepository->create([[
                'id' => Uuid::randomHex(),
                'orderId' => $order->getId(),
                'orderVersionId' => $order->getVersionId() ?: Defaults::LIVE_VERSION,
                'customerId' => $customerId,
                'discountAmount' => $discountAmount,
                'active' => true,
                'endedAt' => $endedAt->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'products' => array_map(static fn ($product) => ['productId' => $product->getId()], $upsellProducts->getElements()),
            ]], $context);
        } catch (\Throwable $exception) {
            if (!UniqueConstraint::isViolation($exception)) {
                throw $exception;
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configValue(array $config, string $key, mixed $default): mixed
    {
        $item = $config[$key] ?? null;
        if (\is_array($item) && \array_key_exists('value', $item)) {
            return $item['value'] ?? $default;
        }

        return $default;
    }

    private function resolveCustomerId(OrderEntity $order, SalesChannelContext $salesChannelContext): ?string
    {
        $customerId = $order->getOrderCustomer()?->getCustomerId()
            ?? $salesChannelContext->getCustomerId();

        return \is_string($customerId) && $customerId !== '' ? $customerId : null;
    }

    private function orderWithAssociations(OrderEntity $order, Context $context): OrderEntity
    {
        if ($order->getLineItems() !== null && $order->getOrderCustomer() !== null) {
            return $order;
        }

        $criteria = new Criteria([$order->getId()]);
        $criteria->addAssociation('lineItems');
        $criteria->addAssociation('orderCustomer');
        $loaded = $this->orderRepository->search($criteria, $context)->first();

        return $loaded instanceof OrderEntity ? $loaded : $order;
    }

    /**
     * @param list<string> $productIds
     * @param list<mixed> $targetNames
     */
    private function loadUpsellProducts(array $productIds, array $targetNames, SalesChannelContext $context): ProductCollection
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsAnyFilter('id', $productIds));
        $criteria->addAssociation('crossSellings.assignedProducts.product.cover.media');
        $criteria->addAssociation('crossSellings.assignedProducts.product.prices');
        $criteria->getAssociation('crossSellings')->addFilter(new EqualsFilter('active', true));

        $productsInOrder = $this->productRepository->search($criteria, $context)->getEntities();
        $allUpsellProducts = new ProductCollection();

        foreach ($productsInOrder as $product) {
            $crossSellings = $product->getCrossSellings();
            if (!$crossSellings) {
                continue;
            }

            foreach ($crossSellings as $crossSelling) {
                if ($targetNames !== [] && !\in_array($crossSelling->getName(), $targetNames, true)) {
                    continue;
                }

                $assignedProducts = $crossSelling->getAssignedProducts();
                if (!$assignedProducts) {
                    continue;
                }

                foreach ($assignedProducts as $assigned) {
                    $upsellProduct = $assigned->getProduct();
                    if ($upsellProduct && !\in_array($upsellProduct->getId(), $productIds, true)) {
                        $allUpsellProducts->add($upsellProduct);
                    }

                    if ($allUpsellProducts->count() >= 3) {
                        return $allUpsellProducts;
                    }
                }
            }
        }

        return $allUpsellProducts;
    }
}
