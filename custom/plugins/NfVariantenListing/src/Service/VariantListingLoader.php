<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\VariantenListing\NfVariantenListing;
use NaFreilich\VariantenListing\Struct\ListingConfig;
use NaFreilich\VariantenListing\Struct\LoadOptions;
use NaFreilich\VariantenListing\Struct\OptionMapping;
use NaFreilich\VariantenListing\Struct\ProductVariantsStruct;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Media\MediaCollection;
use Shopware\Core\Content\Product\SalesChannel\Detail\ProductConfiguratorLoader;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionCollection;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity;
use Shopware\Core\Content\Property\PropertyGroupCollection;
use Shopware\Core\Content\Property\PropertyGroupEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Enriches product entities with everything the listing configurator needs.
 */
class VariantListingLoader
{
    /** @var array<string, PropertyGroupCollection> parentId-languageId => configurator (pristine copy) */
    private array $configuratorCache = [];

    public function __construct(
        private readonly ConfigResolver $configResolver,
        private readonly VariantIndexLoader $indexLoader,
        private readonly ProductConfiguratorLoader $configuratorLoader,
        private readonly SalesChannelRepository $productRepository,
        private readonly EntityRepository $mediaRepository,
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param iterable<mixed> $products
     */
    public function load(iterable $products, SalesChannelContext $context, ?LoadOptions $options = null): void
    {
        $options ??= new LoadOptions();
        $config = $this->configResolver->getConfig($context);

        if (!$config->isActive()) {
            return;
        }

        /** @var list<SalesChannelProductEntity> $work */
        $work = [];
        foreach ($products as $product) {
            if (!$product instanceof SalesChannelProductEntity) {
                continue;
            }
            $existing = $product->getExtension(NfVariantenListing::EXTENSION);
            if ($existing instanceof ProductVariantsStruct && $existing->isLoaded()) {
                continue;
            }

            $struct = $this->configResolver->createProductStruct($product, $context, $options->navigationId);
            $struct->setLoaded(true);
            $struct->setExpanded($options->expanded);
            $struct->setPopup($options->popup);
            $struct->setParentId($product->getParentId() ?? ($product->getChildCount() > 0 ? $product->getId() : null));
            $product->addExtension(NfVariantenListing::EXTENSION, $struct);

            $isVariantProduct = $product->getParentId() !== null || $product->getChildCount() > 0;
            if (!$isVariantProduct) {
                $struct->setDisplayMode('none');
                $struct->setQuickBuy($struct->isQuickBuy() && $config->get('quickBuyForMainProducts'));
                continue;
            }

            if ($options->expanded) {
                $struct->setDisplayMode('all');
                $struct->setQuickBuy(true);
            }

            if ($struct->getDisplayMode() === 'none') {
                // nothing to render, but the quick buy popup needs to know that a choice is required
                $struct->setPartial(true);
            }

            $work[] = $product;
        }

        if ($work === []) {
            return;
        }

        try {
            $this->process($work, $context, $config, $options);
        } catch (\Throwable $e) {
            // never break the listing because of this plugin
            $this->logger->error('NfVariantenListing: loading variants failed: ' . $e->getMessage(), ['exception' => $e]);
            foreach ($work as $product) {
                $struct = $this->struct($product);
                $struct->setGroups(null);
                $struct->setMappings([]);
            }
        }
    }

    /**
     * @param list<SalesChannelProductEntity> $products
     */
    private function process(array $products, SalesChannelContext $context, ListingConfig $config, LoadOptions $options): void
    {
        $parentIds = array_map(fn (SalesChannelProductEntity $p) => (string) $this->struct($p)->getParentId(), $products);
        $index = $this->indexLoader->load($parentIds, $context);

        // 1. configurator groups (all groups, used for selection and display mode filtering)
        /** @var array<string, PropertyGroupCollection> $allGroups productKey => groups */
        $allGroups = [];
        foreach ($products as $key => $product) {
            $struct = $this->struct($product);
            $parentId = (string) $struct->getParentId();
            $struct->setHasAvailableVariant($index->hasAvailableVariant($parentId));

            $groups = $this->loadConfigurator($product, $parentId, $context);
            if ($groups === null || $groups->count() === 0 || !$index->hasParent($parentId)) {
                $struct->setGroups(null);
                unset($products[$key]);
                continue;
            }

            $allGroups[$key] = $groups;
            $struct->setTotalGroupCount($groups->count());
        }

        // 2. preselection (may replace the product data with another variant)
        if ($options->preselection && !$config->isDisablePreselection()) {
            $this->handlePreselection($products, $allGroups, $index, $context, $config, $options);
        }

        $entityIds = [];
        $coverIds = [];

        // 3. visible groups, options, mappings
        foreach ($products as $key => $product) {
            $struct = $this->struct($product);
            $parentId = (string) $struct->getParentId();
            $groups = $allGroups[$key];

            $optionToGroup = [];
            foreach ($groups as $group) {
                foreach ($group->getOptions() ?? [] as $option) {
                    $optionToGroup[$option->getId()] = $group->getId();
                }
            }

            $current = array_values(array_filter(
                array_map('strtolower', $product->getOptionIds() ?? []),
                static fn (string $id) => isset($optionToGroup[$id])
            ));

            $selection = [];
            foreach ($current as $optionId) {
                $selection[$optionToGroup[$optionId]] = $optionId;
            }
            $struct->setSelection($selection);

            if ($struct->getDisplayMode() === 'none') {
                $struct->setGroups(new PropertyGroupCollection());
                continue;
            }

            $visibleGroups = new PropertyGroupCollection();
            $position = 0;
            foreach ($groups as $group) {
                if ($this->configResolver->isGroupVisible($struct, $group, $position++)) {
                    $visibleGroups->add($group);
                }
            }
            if ($visibleGroups->count() < $groups->count()) {
                $struct->setPartial(true);
            }

            $preferExact = $struct->isQuickBuy()
                || ($index->isExpandedInListing($parentId) && $index->getMainVariantId($parentId) === null && !$index->isDisplayParent($parentId));
            $hideSoldOut = $config->isHideSoldOut() && $groups->count() === 1;
            $required = array_values(array_unique(array_merge($current, $options->pinnedOptions)));

            $mappings = [];
            $pinned = [];

            foreach ($visibleGroups as $group) {
                $groupConfig = $this->configResolver->createGroupConfig($group, $context);
                $group->addExtension(NfVariantenListing::EXTENSION, $groupConfig);

                $groupOptionIds = $group->getOptions()?->getIds() ?? [];
                $others = array_values(array_filter($current, static fn (string $id) => !isset($groupOptionIds[$id])));

                $kept = new PropertyGroupOptionCollection();
                foreach ($group->getOptions() ?? [] as $option) {
                    $mapping = $this->mapOption($index, $parentId, $option->getId(), $others, $preferExact);
                    if ($mapping === null) {
                        continue;
                    }
                    $option->setCombinable($mapping->isCombinable());
                    if ($hideSoldOut && !$mapping->isCombinable() && !\in_array($option->getId(), $current, true)) {
                        continue;
                    }
                    $mappings[$option->getId()] = $mapping;
                    $kept->add($option);
                }

                $groupConfig->setTotalEntries($kept->count());

                if (!$struct->isExpanded() && $groupConfig->getMaxEntries() > 0 && $kept->count() > $groupConfig->getMaxEntries()) {
                    [$kept, $pinnedHere] = $this->limitOptions($kept, $groupConfig->getMaxEntries(), $required);
                    array_push($pinned, ...$pinnedHere);
                }

                $group->setOptions($kept);

                foreach ($kept as $option) {
                    $mapping = $mappings[$option->getId()];
                    if ($config->isLoadAllEntities() || $groupConfig->isShowPrices()) {
                        $entityIds[] = $mapping->getVariantId();
                    }
                    if ($config->isSwitchImageOnHover() && $groupConfig->getDisplayType() !== 'dropdown') {
                        $coverIds[$mapping->getVariantId()] = $parentId;
                    }
                }
            }

            $struct->setGroups($visibleGroups);
            $struct->setMappings($mappings);
            $struct->setPinnedOptions($pinned);
        }

        $this->attachEntities($products, array_values(array_unique($entityIds)), $context);
        $this->attachCovers($products, $coverIds, $context);
    }

    /**
     * @param list<string> $others options of the shown variant in other groups
     */
    private function mapOption(VariantIndex $index, string $parentId, string $optionId, array $others, bool $preferExact): ?OptionMapping
    {
        $wanted = array_merge($others, [$optionId]);

        $id = $index->find($parentId, $wanted, true);
        if ($id !== null) {
            return new OptionMapping($id, true);
        }

        if ($preferExact) {
            $id = $index->find($parentId, $wanted, false) ?? $index->findClosest($parentId, $optionId, $wanted, false);

            return $id !== null ? new OptionMapping($id, false) : null;
        }

        $id = $index->find($parentId, [$optionId], true);
        if ($id !== null) {
            return new OptionMapping($id, true);
        }

        $id = $index->find($parentId, [$optionId], false);

        return $id !== null ? new OptionMapping($id, false) : null;
    }

    /**
     * Keeps the first $max options, but makes sure that required (selected/pinned) options stay visible.
     *
     * @param list<string> $required
     *
     * @return array{0: PropertyGroupOptionCollection, 1: list<string>}
     */
    private function limitOptions(PropertyGroupOptionCollection $options, int $max, array $required): array
    {
        $order = array_values($options->getIds());
        $visible = \array_slice($order, 0, $max);
        $pinned = [];

        foreach ($required as $requiredId) {
            if (!\in_array($requiredId, $order, true) || \in_array($requiredId, $visible, true)) {
                continue;
            }
            $pinned[] = $requiredId;

            // drop the last option that is not required itself
            for ($i = \count($visible) - 1; $i >= 0; --$i) {
                if (!\in_array($visible[$i], $required, true)) {
                    array_splice($visible, $i, 1);
                    break;
                }
            }
            $visible[] = $requiredId;
        }

        $result = new PropertyGroupOptionCollection();
        foreach ($order as $id) {
            if (\in_array($id, $visible, true)) {
                $result->add($options->get($id));
            }
        }

        return [$result, $pinned];
    }

    /**
     * @param array<int|string, SalesChannelProductEntity>  $products
     * @param array<int|string, PropertyGroupCollection>     $allGroups
     */
    private function handlePreselection(array $products, array $allGroups, VariantIndex $index, SalesChannelContext $context, ListingConfig $config, LoadOptions $options): void
    {
        $filteredOptionIds = $this->getFilteredPropertyIds();
        $replacements = [];

        foreach ($products as $key => $product) {
            $struct = $this->struct($product);
            $parentId = (string) $struct->getParentId();
            $target = null;

            if ($options->expanded) {
                if ($product->getParentId() !== null) {
                    continue; // keep the customer's selection when opening the popup
                }
                $main = $index->getMainVariantId($parentId);
                $mainAvailable = $main !== null && ($index->getVariant($parentId, $main)['available'] ?? false);
                $target = $mainAvailable ? $main : ($index->firstAvailable($parentId) ?? $main ?? $index->first($parentId));
            } else {
                if ($product->getParentId() === null) {
                    continue; // parent product shown on purpose ("display parent")
                }
                if ($filteredOptionIds !== [] && array_intersect($filteredOptionIds, $product->getOptionIds() ?? []) !== []) {
                    continue; // the shown variant matches the active property filter
                }
                if ($index->isExpandedInListing($parentId) && $index->getMainVariantId($parentId) === null && !$index->isDisplayParent($parentId)) {
                    continue; // every variant is its own listing entry
                }

                $target = $index->getMainVariantId($parentId);

                if ($target === null && $config->isPreselectFirstVariant()) {
                    $firstOption = $this->firstVisibleOption($struct, $allGroups[$key]);
                    if ($firstOption !== null) {
                        $target = $config->isAvoidSoldOutPreselection()
                            ? ($index->find($parentId, [$firstOption], true) ?? $index->find($parentId, [$firstOption], false))
                            : $index->find($parentId, [$firstOption], false);
                    }
                }

                $candidate = $target ?? $product->getId();
                $candidateAvailable = $index->getVariant($parentId, $candidate)['available'] ?? $product->getAvailable();
                if ($config->isAvoidSoldOutPreselection() && !$candidateAvailable) {
                    $target = $index->firstAvailable($parentId) ?? $target;
                }
            }

            if ($target !== null && $target !== $product->getId()) {
                $replacements[$key] = $target;
            }
        }

        if ($replacements === []) {
            return;
        }

        $criteria = new Criteria(array_values(array_unique($replacements)));
        $criteria->addAssociation('cover');
        $criteria->addAssociation('options.group');
        $criteria->addAssociation('properties.group');
        $criteria->setTitle('nf-varianten-listing::preselection');

        $loaded = $this->productRepository->search($criteria, $context)->getEntities();

        foreach ($replacements as $key => $variantId) {
            $variant = $loaded->get($variantId);
            if (!$variant instanceof SalesChannelProductEntity) {
                continue;
            }
            $this->replaceProductData($products[$key], $variant);
        }
    }

    private function replaceProductData(SalesChannelProductEntity $target, SalesChannelProductEntity $source): void
    {
        $extensions = $target->getExtensions();
        $vars = $source->getVars();
        unset($vars['extensions']);
        $target->assign($vars);

        foreach ($source->getExtensions() as $name => $extension) {
            if (!isset($extensions[$name])) {
                $extensions[$name] = $extension;
            }
        }
        $target->setExtensions($extensions);
    }

    /**
     * @param PropertyGroupCollection $groups all configurator groups of the product
     */
    private function firstVisibleOption(ProductVariantsStruct $struct, PropertyGroupCollection $groups): ?string
    {
        $position = 0;
        foreach ($groups as $group) {
            if (!$this->configResolver->isGroupVisible($struct, $group, $position++)) {
                continue;
            }
            $first = $group->getOptions()?->first();

            return $first instanceof PropertyGroupOptionEntity ? $first->getId() : null;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function getFilteredPropertyIds(): array
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null) {
            return [];
        }

        $raw = $request->query->all()['properties'] ?? $request->request->all()['properties'] ?? '';
        if (\is_array($raw)) {
            $raw = implode('|', array_filter($raw, 'is_string'));
        }

        return array_values(array_filter(
            array_map('strtolower', explode('|', (string) $raw)),
            [Uuid::class, 'isValid']
        ));
    }

    private function loadConfigurator(SalesChannelProductEntity $product, string $parentId, SalesChannelContext $context): ?PropertyGroupCollection
    {
        $cacheKey = $parentId . '-' . $context->getLanguageId() . '-' . $context->getSalesChannelId();

        if (!isset($this->configuratorCache[$cacheKey])) {
            // Shopware's loader works on a variant: for parent products use a clone without options
            $probe = clone $product;
            if ($probe->getParentId() === null) {
                $probe->setParentId($product->getId());
                $probe->setOptionIds([]);
                $probe->setOptions(new PropertyGroupOptionCollection());
            }

            try {
                $this->configuratorCache[$cacheKey] = $this->configuratorLoader->load($probe, $context);
            } catch (\Throwable $e) {
                $this->logger->warning('NfVariantenListing: configurator could not be loaded', [
                    'productId' => $product->getId(),
                    'exception' => $e,
                ]);
                $this->configuratorCache[$cacheKey] = new PropertyGroupCollection();
            }
        }

        return $this->cloneGroups($this->configuratorCache[$cacheKey]);
    }

    /**
     * Deep enough copy so that every product can filter its own options.
     */
    private function cloneGroups(PropertyGroupCollection $groups): PropertyGroupCollection
    {
        $result = new PropertyGroupCollection();

        foreach ($groups as $group) {
            /** @var PropertyGroupEntity $copy */
            $copy = clone $group;
            $options = new PropertyGroupOptionCollection();
            foreach ($group->getOptions() ?? [] as $option) {
                $options->add(clone $option);
            }
            $copy->setOptions($options);
            $result->add($copy);
        }

        return $result;
    }

    /**
     * @param array<int|string, SalesChannelProductEntity> $products
     * @param list<string>                                  $variantIds
     */
    private function attachEntities(array $products, array $variantIds, SalesChannelContext $context): void
    {
        if ($variantIds === []) {
            return;
        }

        $criteria = new Criteria($variantIds);
        $criteria->setTitle('nf-varianten-listing::option-prices');
        $variants = $this->productRepository->search($criteria, $context)->getEntities();

        foreach ($products as $product) {
            foreach ($this->struct($product)->getMappings() as $mapping) {
                $variant = $variants->get($mapping->getVariantId());
                if ($variant instanceof SalesChannelProductEntity) {
                    $mapping->setVariant($variant);
                }
            }
        }
    }

    /**
     * @param array<int|string, SalesChannelProductEntity> $products
     * @param array<string, string>                         $variantToParent
     */
    private function attachCovers(array $products, array $variantToParent, SalesChannelContext $context): void
    {
        if ($variantToParent === []) {
            return;
        }

        $productIds = array_values(array_unique(array_merge(array_keys($variantToParent), array_values($variantToParent))));

        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(pm.media_id)) AS media_id
             FROM product p
             INNER JOIN product_media pm ON pm.id = p.cover AND pm.version_id = p.version_id
             WHERE p.id IN (:ids) AND p.version_id = :version',
            [
                'ids' => Uuid::fromHexToBytesList($productIds),
                'version' => Uuid::fromHexToBytes($context->getContext()->getVersionId()),
            ],
            ['ids' => ArrayParameterType::BINARY]
        );

        $productMedia = [];
        foreach ($rows as $row) {
            $productMedia[$row['id']] = $row['media_id'];
        }
        if ($productMedia === []) {
            return;
        }

        $criteria = new Criteria(array_values(array_unique($productMedia)));
        $criteria->addAssociation('thumbnails');
        /** @var MediaCollection $media */
        $media = $this->mediaRepository->search($criteria, $context->getContext())->getEntities();

        foreach ($products as $product) {
            $parentId = (string) $this->struct($product)->getParentId();
            foreach ($this->struct($product)->getMappings() as $mapping) {
                $mediaId = $productMedia[$mapping->getVariantId()] ?? $productMedia[$parentId] ?? null;
                if ($mediaId !== null && $media->has($mediaId)) {
                    $mapping->setMedia($media->get($mediaId));
                }
            }
        }
    }

    private function struct(SalesChannelProductEntity $product): ProductVariantsStruct
    {
        /** @var ProductVariantsStruct $struct */
        $struct = $product->getExtension(NfVariantenListing::EXTENSION);

        return $struct;
    }
}
