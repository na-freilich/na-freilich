<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Loads all active variants of the given parent products with two queries.
 */
class VariantIndexLoader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ConfigResolver $configResolver
    ) {
    }

    /**
     * @param list<string> $parentIds
     */
    public function load(array $parentIds, SalesChannelContext $context): VariantIndex
    {
        $parentIds = array_values(array_unique(array_filter($parentIds, [Uuid::class, 'isValid'])));
        $preferHighStock = $this->configResolver->getConfig($context)->isPreferHighStock();

        if ($parentIds === []) {
            return new VariantIndex([], [], $preferHighStock);
        }

        $versionId = Uuid::fromHexToBytes($context->getContext()->getVersionId());
        $bytes = Uuid::fromHexToBytesList($parentIds);

        $parentRows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, p.variant_listing_config AS listing_config
             FROM product p
             WHERE p.id IN (:ids) AND p.version_id = :version',
            ['ids' => $bytes, 'version' => $versionId],
            ['ids' => ArrayParameterType::BINARY]
        );

        $parents = [];
        foreach ($parentRows as $row) {
            $parents[$row['id']] = $this->parseListingConfig($row['listing_config']);
        }

        $variantRows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(v.id)) AS id,
                    LOWER(HEX(v.parent_id)) AS parent_id,
                    v.option_ids,
                    v.available,
                    v.available_stock
             FROM product v
             INNER JOIN product p ON p.id = v.parent_id AND p.version_id = v.version_id
             WHERE v.parent_id IN (:ids)
               AND v.version_id = :version
               AND COALESCE(v.active, p.active) = 1
             ORDER BY v.auto_increment ASC, v.product_number ASC',
            ['ids' => $bytes, 'version' => $versionId],
            ['ids' => ArrayParameterType::BINARY]
        );

        $variants = [];
        foreach ($variantRows as $row) {
            $optionIds = json_decode((string) ($row['option_ids'] ?? '[]'), true);
            $variants[$row['parent_id']][] = [
                'id' => $row['id'],
                'optionIds' => \is_array($optionIds) ? array_values(array_map('strtolower', $optionIds)) : [],
                'available' => (bool) $row['available'],
                'stock' => (int) $row['available_stock'],
            ];
        }

        return new VariantIndex($variants, $parents, $preferHighStock);
    }

    /**
     * @return array{mainVariantId: ?string, displayParent: bool, expandedInListing: bool}
     */
    private function parseListingConfig(?string $json): array
    {
        $result = ['mainVariantId' => null, 'displayParent' => false, 'expandedInListing' => false];

        if ($json === null || $json === '') {
            return $result;
        }

        try {
            $config = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $result;
        }

        if (!\is_array($config)) {
            return $result;
        }

        if (!empty($config['mainVariantId']) && \is_string($config['mainVariantId'])) {
            $result['mainVariantId'] = strtolower($config['mainVariantId']);
        }
        $result['displayParent'] = !empty($config['displayParent']);

        foreach ((array) ($config['configuratorGroupConfig'] ?? []) as $groupConfig) {
            if (\is_array($groupConfig) && !empty($groupConfig['expressionForListings'])) {
                $result['expandedInListing'] = true;
                break;
            }
        }

        return $result;
    }
}
