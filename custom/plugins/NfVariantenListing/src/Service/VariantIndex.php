<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Service;

/**
 * In-memory list of all active variants of a set of parent products.
 * Replaces one database query per option with plain array matching.
 */
class VariantIndex
{
    /**
     * @param array<string, list<array{id: string, optionIds: list<string>, available: bool, stock: int}>> $variants parentId => variants (in Shopware order)
     * @param array<string, array{mainVariantId: ?string, displayParent: bool, expandedInListing: bool}> $parents
     */
    public function __construct(
        private readonly array $variants,
        private readonly array $parents,
        private readonly bool $preferHighStock
    ) {
    }

    public function hasParent(string $parentId): bool
    {
        return isset($this->variants[$parentId]);
    }

    /**
     * @return list<array{id: string, optionIds: list<string>, available: bool, stock: int}>
     */
    public function getVariants(string $parentId): array
    {
        return $this->variants[$parentId] ?? [];
    }

    /**
     * @return array{id: string, optionIds: list<string>, available: bool, stock: int}|null
     */
    public function getVariant(string $parentId, string $variantId): ?array
    {
        foreach ($this->getVariants($parentId) as $variant) {
            if ($variant['id'] === $variantId) {
                return $variant;
            }
        }

        return null;
    }

    public function getMainVariantId(string $parentId): ?string
    {
        $mainId = $this->parents[$parentId]['mainVariantId'] ?? null;

        return $mainId !== null && $this->getVariant($parentId, $mainId) !== null ? $mainId : null;
    }

    public function isDisplayParent(string $parentId): bool
    {
        return $this->parents[$parentId]['displayParent'] ?? false;
    }

    /**
     * "Auffächern im Listing" is active for at least one group.
     */
    public function isExpandedInListing(string $parentId): bool
    {
        return $this->parents[$parentId]['expandedInListing'] ?? false;
    }

    public function hasAvailableVariant(string $parentId): bool
    {
        return $this->firstAvailable($parentId) !== null;
    }

    public function firstAvailable(string $parentId): ?string
    {
        return $this->find($parentId, [], true);
    }

    public function first(string $parentId): ?string
    {
        return $this->find($parentId, [], false);
    }

    /**
     * First variant containing all given options.
     *
     * @param list<string> $optionIds
     */
    public function find(string $parentId, array $optionIds, bool $onlyAvailable): ?string
    {
        $candidates = [];
        foreach ($this->getVariants($parentId) as $variant) {
            if ($onlyAvailable && !$variant['available']) {
                continue;
            }
            if (array_diff($optionIds, $variant['optionIds']) !== []) {
                continue;
            }
            if (!$this->preferHighStock || !$onlyAvailable) {
                return $variant['id'];
            }
            $candidates[] = $variant;
        }

        if ($candidates === []) {
            return null;
        }

        // stable sort: highest stock first, Shopware order as tie breaker
        usort($candidates, static fn (array $a, array $b) => $b['stock'] <=> $a['stock']);

        return $candidates[0]['id'];
    }

    /**
     * Like find(), but drops other options one by one (keeping $wishedOptionId) until a variant matches.
     *
     * @param list<string> $optionIds must contain $wishedOptionId
     */
    public function findClosest(string $parentId, string $wishedOptionId, array $optionIds, bool $onlyAvailable): ?string
    {
        $optionIds = array_values(array_unique($optionIds));

        while (true) {
            $found = $this->find($parentId, $optionIds, $onlyAvailable);
            if ($found !== null) {
                return $found;
            }

            $others = array_values(array_filter($optionIds, static fn (string $id) => $id !== $wishedOptionId));
            if ($others === []) {
                return null;
            }
            // drop the first other option
            $drop = $others[0];
            $optionIds = array_values(array_filter($optionIds, static fn (string $id) => $id !== $drop));
        }
    }
}
