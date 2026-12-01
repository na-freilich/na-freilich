<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Service;

/**
 * A customer's wishlists from all sales channels count as one wishlist,
 * and a product saved in several of them counts once.
 */
final class WishlistStatsCalculator
{
    /**
     * @param iterable<array{customerId: string, productId: string, addedAt?: ?\DateTimeInterface, updatedAt?: ?\DateTimeInterface}> $entries
     * @param array<string, string> $productNumbers productId => productNumber
     * @param array<string, string> $customerNumbers customerId => customerNumber
     */
    public function calculate(iterable $entries, array $productNumbers, array $customerNumbers): WishlistReport
    {
        /** @var array<string, array<string, true>> $productIdsByCustomer */
        $productIdsByCustomer = [];
        /** @var array<string, \DateTimeInterface> $addedAtByCustomer */
        $addedAtByCustomer = [];
        /** @var array<string, \DateTimeInterface> $updatedAtByCustomer */
        $updatedAtByCustomer = [];
        foreach ($entries as $entry) {
            if (!isset($productNumbers[$entry['productId']], $customerNumbers[$entry['customerId']])) {
                continue;
            }

            $productIdsByCustomer[$entry['customerId']][$entry['productId']] = true;
            $addedAt = $entry['addedAt'] ?? null;
            if ($addedAt instanceof \DateTimeInterface) {
                $currentAdded = $addedAtByCustomer[$entry['customerId']] ?? null;
                if ($currentAdded === null || $addedAt < $currentAdded) {
                    $addedAtByCustomer[$entry['customerId']] = $addedAt;
                }
            }

            $updatedAt = $entry['updatedAt'] ?? $addedAt;
            if ($updatedAt instanceof \DateTimeInterface) {
                $currentUpdated = $updatedAtByCustomer[$entry['customerId']] ?? null;
                if ($currentUpdated === null || $updatedAt > $currentUpdated) {
                    $updatedAtByCustomer[$entry['customerId']] = $updatedAt;
                }
            }
        }

        $frequency = [];
        $customers = [];
        $savedProducts = 0;
        foreach ($productIdsByCustomer as $customerId => $productIds) {
            $customerProducts = [];
            foreach (array_keys($productIds) as $productId) {
                $productId = (string) $productId;
                $frequency[$productId] = ($frequency[$productId] ?? 0) + 1;
                $customerProducts[] = [
                    'productId' => $productId,
                    'productNumber' => $productNumbers[$productId],
                ];
            }

            usort($customerProducts, static fn (array $a, array $b): int => strnatcasecmp($a['productNumber'], $b['productNumber']));
            $numbers = array_column($customerProducts, 'productNumber');
            $savedProducts += \count($numbers);
            $customers[] = [
                'customerId' => (string) $customerId,
                'customerNumber' => $customerNumbers[$customerId],
                'addedAt' => isset($addedAtByCustomer[$customerId])
                    ? $addedAtByCustomer[$customerId]->format(\DateTimeInterface::ATOM)
                    : null,
                'updatedAt' => isset($updatedAtByCustomer[$customerId])
                    ? $updatedAtByCustomer[$customerId]->format(\DateTimeInterface::ATOM)
                    : null,
                'productNumbers' => $numbers,
                'products' => $customerProducts,
            ];
        }

        $products = [];
        foreach ($frequency as $productId => $count) {
            $products[] = [
                'productId' => (string) $productId,
                'productNumber' => $productNumbers[$productId],
                'count' => $count,
            ];
        }

        usort($products, static fn (array $a, array $b): int => $b['count'] <=> $a['count']
            ?: strnatcasecmp($a['productNumber'], $b['productNumber']));
        usort($customers, static fn (array $a, array $b): int => strnatcasecmp($a['customerNumber'], $b['customerNumber']));

        $filledWishlists = \count($customers);

        return new WishlistReport(
            $filledWishlists,
            $filledWishlists > 0 ? $savedProducts / $filledWishlists : 0.0,
            $products,
            $customers,
        );
    }
}
