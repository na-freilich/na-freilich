<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Service;

final readonly class WishlistReport
{
    /**
     * @param list<array{productId: string, productNumber: string, count: int}> $products sorted by count desc
     * @param list<array{customerId: string, customerNumber: string, addedAt: ?string, updatedAt: ?string, productNumbers: list<string>, products: list<array{productId: string, productNumber: string}>}> $customers sorted by customer number
     */
    public function __construct(
        public int $filledWishlists,
        public float $averageProducts,
        public array $products,
        public array $customers,
    ) {
    }
}
