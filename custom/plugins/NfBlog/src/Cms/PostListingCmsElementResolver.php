<?php declare(strict_types=1);

namespace NaFreilich\Blog\Cms;

use NaFreilich\Blog\Cms\Struct\ListingStruct;
use NaFreilich\Blog\Core\Content\Author\AuthorCollection;
use NaFreilich\Blog\Core\Content\Author\AuthorDefinition;
use NaFreilich\Blog\Core\Content\Category\CategoryCollection;
use NaFreilich\Blog\Core\Content\Category\CategoryDefinition;
use NaFreilich\Blog\Exception\NfBlogException;
use NaFreilich\Blog\Route\AbstractPostListRoute;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\DataResolver\CriteriaCollection;
use Shopware\Core\Content\Cms\DataResolver\Element\AbstractCmsElementResolver;
use Shopware\Core\Content\Cms\DataResolver\Element\ElementDataCollection;
use Shopware\Core\Content\Cms\DataResolver\FieldConfigCollection;
use Shopware\Core\Content\Cms\DataResolver\ResolverContext\ResolverContext;
use Shopware\Core\Framework\DataAbstractionLayer\Search\AggregationResult\Metric\EntityResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Aggregation\Metric\EntityAggregation;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Tag\TagCollection;
use Symfony\Component\HttpFoundation\Request;

/**
 * Blog listing element: preset filters from the element config, optional visitor filters
 * (category, tag, author) and pagination via plain GET parameters.
 */
class PostListingCmsElementResolver extends AbstractCmsElementResolver
{
    public const TYPE = 'nf-blog-listing';

    public const PARAM_PAGE = 'nfb-p';
    public const PARAM_CATEGORIES = 'nfb-c';
    public const PARAM_TAGS = 'nfb-t';
    public const PARAM_AUTHORS = 'nfb-a';

    private const SHOW_ALL_LIMIT = 500;

    private const AGG_MAIN_CATEGORIES = 'nf-blog-main-categories';
    private const AGG_CATEGORIES = 'nf-blog-categories';
    private const AGG_TAGS = 'nf-blog-tags';
    private const AGG_AUTHORS = 'nf-blog-authors';

    public function __construct(
        private readonly AbstractPostListRoute $listRoute,
        private readonly PostCriteriaBuilder $criteriaBuilder,
    ) {
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function collect(CmsSlotEntity $slot, ResolverContext $resolverContext): ?CriteriaCollection
    {
        return null;
    }

    public function enrich(CmsSlotEntity $slot, ResolverContext $resolverContext, ElementDataCollection $result): void
    {
        $config = $slot->getFieldConfig();
        $request = $resolverContext->getRequest();

        $configuredLimit = $config->get('limit')?->getIntValue() ?? 9;
        $limit = $configuredLimit > 0 ? $configuredLimit : self::SHOW_ALL_LIMIT;
        $postIds = $this->validIds($this->configArray($config, 'postIds'));
        $paginate = ($config->get('pagination')?->getBoolValue() ?? true) && $postIds === [];
        $page = $paginate ? max(1, $request->query->getInt(self::PARAM_PAGE, 1)) : 1;

        $criteria = new Criteria();
        $criteria->setTitle('cms::nf-blog-listing');
        $criteria->setLimit($limit);
        $criteria->setOffset(($page - 1) * $limit);
        $criteria->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT);

        $this->addPresetFilters($criteria, $config, $postIds);

        $activeCategoryIds = $activeTagIds = $activeAuthorIds = [];
        if ($postIds === []) {
            $activeCategoryIds = $this->addVisitorFilter($criteria, $config, $request, 'filterCategories', self::PARAM_CATEGORIES, ['mainCategoryId', 'categories.id']);
            $activeTagIds = $this->addVisitorFilter($criteria, $config, $request, 'filterTags', self::PARAM_TAGS, ['tags.id']);
            $activeAuthorIds = $this->addVisitorFilter($criteria, $config, $request, 'filterAuthors', self::PARAM_AUTHORS, ['authorId']);
            $this->addFilterAggregations($criteria, $config);
        }

        $sorting = $config->get('sorting')?->getStringValue() ?? PostCriteriaBuilder::SORT_NEWEST;
        $searchResult = $this->listRoute->load(new Request(), $resolverContext->getSalesChannelContext(), $this->withSorting($criteria, $sorting, $postIds))->getResult();

        if ($postIds !== []) {
            $searchResult->getEntities()->sortByIdArray($postIds);
        }

        $totalPages = max(1, (int) ceil($searchResult->getTotal() / $limit));
        if ($paginate && $page > $totalPages) {
            throw NfBlogException::pageOutOfRange($page, $totalPages);
        }

        $slot->setData(new ListingStruct(
            $searchResult,
            $page,
            $paginate ? $totalPages : 1,
            $this->categoriesFromAggregations($searchResult),
            $this->entitiesFromAggregation($searchResult, self::AGG_TAGS, new TagCollection()),
            $this->entitiesFromAggregation($searchResult, self::AGG_AUTHORS, new AuthorCollection()),
            $activeCategoryIds,
            $activeTagIds,
            $activeAuthorIds,
            self::PARAM_PAGE,
        ));
    }

    /**
     * @param list<string> $postIds
     */
    private function addPresetFilters(Criteria $criteria, FieldConfigCollection $config, array $postIds): void
    {
        if ($postIds !== []) {
            $criteria->addFilter(new EqualsAnyFilter('id', $postIds));

            return;
        }

        $categoryId = $config->get('categoryId')?->getStringValue();
        if ($categoryId !== null && Uuid::isValid($categoryId)) {
            $criteria->addFilter(new OrFilter([
                new EqualsFilter('mainCategoryId', $categoryId),
                new EqualsFilter('categories.id', $categoryId),
            ]));
        }

        $authorId = $config->get('authorId')?->getStringValue();
        if ($authorId !== null && Uuid::isValid($authorId)) {
            $criteria->addFilter(new EqualsFilter('authorId', $authorId));
        }

        $tagIds = $this->validIds($this->configArray($config, 'tagIds'));
        if ($tagIds !== []) {
            $criteria->addFilter(new EqualsAnyFilter('tags.id', $tagIds));
        }
    }

    /**
     * Visitor filters are post filters, so the aggregations still offer all values of the preset selection.
     *
     * @param list<string> $fields
     *
     * @return list<string>
     */
    private function addVisitorFilter(Criteria $criteria, FieldConfigCollection $config, Request $request, string $configKey, string $param, array $fields): array
    {
        if (!($config->get($configKey)?->getBoolValue() ?? false)) {
            return [];
        }

        $ids = $this->validIds(explode('|', (string) $request->query->get($param, '')));
        if ($ids === []) {
            return [];
        }

        $criteria->addPostFilter(new OrFilter(array_map(
            static fn (string $field) => new EqualsAnyFilter($field, $ids),
            $fields
        )));

        return $ids;
    }

    private function addFilterAggregations(Criteria $criteria, FieldConfigCollection $config): void
    {
        if ($config->get('filterCategories')?->getBoolValue() ?? false) {
            $criteria->addAggregation(new EntityAggregation(self::AGG_MAIN_CATEGORIES, 'mainCategoryId', CategoryDefinition::ENTITY_NAME));
            $criteria->addAggregation(new EntityAggregation(self::AGG_CATEGORIES, 'categories.id', CategoryDefinition::ENTITY_NAME));
        }
        if ($config->get('filterTags')?->getBoolValue() ?? false) {
            $criteria->addAggregation(new EntityAggregation(self::AGG_TAGS, 'tags.id', 'tag'));
        }
        if ($config->get('filterAuthors')?->getBoolValue() ?? false) {
            $criteria->addAggregation(new EntityAggregation(self::AGG_AUTHORS, 'authorId', AuthorDefinition::ENTITY_NAME));
        }
    }

    /**
     * @param list<string> $postIds
     */
    private function withSorting(Criteria $criteria, string $sorting, array $postIds): Criteria
    {
        // a manual selection keeps its own order (applied after loading)
        if ($postIds === []) {
            $this->criteriaBuilder->addSorting($criteria, $sorting);
        }

        return $criteria;
    }

    private function categoriesFromAggregations(EntitySearchResult $result): CategoryCollection
    {
        $categories = new CategoryCollection();
        foreach ([self::AGG_MAIN_CATEGORIES, self::AGG_CATEGORIES] as $name) {
            $aggregation = $result->getAggregations()->get($name);
            if ($aggregation instanceof EntityResult) {
                foreach ($aggregation->getEntities() as $category) {
                    $categories->add($category);
                }
            }
        }

        $categories->sort(static fn ($a, $b): int => [$a->getPosition(), (string) $a->getTranslation('name')]
            <=> [$b->getPosition(), (string) $b->getTranslation('name')]);

        return $categories;
    }

    /**
     * @template T of \Shopware\Core\Framework\DataAbstractionLayer\EntityCollection
     *
     * @param T $collection
     *
     * @return T
     */
    private function entitiesFromAggregation(EntitySearchResult $result, string $name, $collection)
    {
        $aggregation = $result->getAggregations()->get($name);
        if ($aggregation instanceof EntityResult) {
            foreach ($aggregation->getEntities() as $entity) {
                $collection->add($entity);
            }
        }

        return $collection;
    }

    /**
     * CMS defaults use `value: null` for optional arrays; getArrayValue() throws on null.
     *
     * @return list<mixed>
     */
    private function configArray(FieldConfigCollection $config, string $key): array
    {
        $field = $config->get($key);
        if ($field === null) {
            return [];
        }

        $value = $field->getValue();

        return \is_array($value) ? array_values($value) : [];
    }

    /**
     * @param array<mixed> $ids
     *
     * @return list<string>
     */
    private function validIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($id) => strtolower(trim((string) $id)), $ids),
            static fn (string $id) => Uuid::isValid($id)
        )));
    }
}
