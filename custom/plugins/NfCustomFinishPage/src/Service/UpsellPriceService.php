<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class UpsellPriceService
{
    public const CATALOG_PRICE_EXTENSION = 'nfUpsellCatalogPrice';

    /**
     * @var array<string, array<string, ArrayStruct|null>>
     */
    private array $discountByCustomer = [];

    /**
     * @var array<string, true>
     */
    private array $loadedCustomers = [];

    public function __construct(
        private readonly EntityRepository $nfTimerRepository
    ) {
    }

    public function getActiveDiscount(string $productId, SalesChannelContext $context): ?ArrayStruct
    {
        $customer = $context->getCustomer();
        if ($customer === null) {
            return null;
        }

        $this->warmup($customer->getId(), $context);

        return $this->discountByCustomer[$customer->getId()][$productId] ?? null;
    }

    private function warmup(string $customerId, SalesChannelContext $context): void
    {
        if (isset($this->loadedCustomers[$customerId])) {
            return;
        }

        $this->loadedCustomers[$customerId] = true;
        $this->discountByCustomer[$customerId] = [];

        $criteria = new Criteria();
        $criteria->addAssociation('products');
        $criteria->addFilter(new EqualsFilter('customerId', $customerId));
        $criteria->addFilter(new EqualsFilter('active', true));
        $criteria->addFilter(new RangeFilter('endedAt', [
            RangeFilter::GT => (new \DateTime())->format(\Shopware\Core\Defaults::STORAGE_DATE_TIME_FORMAT),
        ]));

        foreach ($this->nfTimerRepository->search($criteria, $context->getContext()) as $timer) {
            $amount = (float) $timer->get('discountAmount');
            $endedAt = $timer->get('endedAt');
            $discount = new ArrayStruct([
                'amount' => $amount,
                'endedAt' => $endedAt,
            ]);

            $products = $timer->get('products');
            if ($products === null) {
                continue;
            }

            foreach ($products as $product) {
                $id = \is_object($product) && method_exists($product, 'getId') ? $product->getId() : null;
                if (!\is_string($id) || $id === '') {
                    continue;
                }
                $this->discountByCustomer[$customerId][$id] = $discount;
            }
        }
    }
}
