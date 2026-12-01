<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Service;

final class WishlistReportView
{
    public const DEFAULT_LIMIT = 10;
    public const MAX_LIMIT = 100;

    /**
     * @return array{
     *     filledWishlists: int,
     *     averageProducts: float,
     *     products: array{total: int, page: int, limit: int, items: list<array{productId: string, productNumber: string, count: int}>}
     * }
     */
    public function overview(WishlistReport $report, int $page, int $limit): array
    {
        return [
            'filledWishlists' => $report->filledWishlists,
            'averageProducts' => round($report->averageProducts, 2),
            'products' => $this->page($report->products, $page, $limit),
        ];
    }

    /**
     * @return array{total: int, page: int, limit: int, items: list<array{customerId: string, customerNumber: string, addedAt: ?string, updatedAt: ?string, productNumbers: list<string>, products: list<array{productId: string, productNumber: string}>}>}
     */
    public function customers(WishlistReport $report, int $page, int $limit, string $term): array
    {
        $items = $report->customers;
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => str_contains(mb_strtolower($row['customerNumber']), $needle),
            ));
        }

        return $this->page($items, $page, $limit);
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{total: int, page: int, limit: int, items: list<array<string, mixed>>}
     */
    private function page(array $items, int $page, int $limit): array
    {
        $total = \count($items);
        $offset = ($page - 1) * $limit;

        return [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'items' => array_values(\array_slice($items, $offset, $limit)),
        ];
    }
}
