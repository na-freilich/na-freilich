<?php declare(strict_types=1);

namespace NaFreilich\Blog\Service;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * "Weitere Beiträge": posts sharing a category or tag with the given post, newest first,
 * topped up with the latest posts if there are not enough matches.
 */
class RelatedPostLoader
{
    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
    ) {
    }

    public function load(PostEntity $post, SalesChannelContext $context, int $limit): PostCollection
    {
        if ($limit < 1) {
            return new PostCollection();
        }

        $categoryIds = $post->getAllCategories()->getIds();
        $tagIds = $post->getTags()?->getIds() ?? [];

        $related = new PostCollection();
        if ($categoryIds !== [] || $tagIds !== []) {
            $matches = [];
            if ($categoryIds !== []) {
                $matches[] = new EqualsAnyFilter('mainCategoryId', array_values($categoryIds));
                $matches[] = new EqualsAnyFilter('categories.id', array_values($categoryIds));
            }
            if ($tagIds !== []) {
                $matches[] = new EqualsAnyFilter('tags.id', array_values($tagIds));
            }

            $related = $this->search($post, $context, $limit, new OrFilter($matches));
        }

        if ($related->count() < $limit) {
            $exclude = array_values($related->getIds());
            $fill = $this->search($post, $context, $limit - $related->count(), null, $exclude);
            foreach ($fill as $item) {
                $related->add($item);
            }
        }

        return $related;
    }

    /**
     * @param list<string> $excludeIds
     */
    private function search(PostEntity $post, SalesChannelContext $context, int $limit, ?OrFilter $match, array $excludeIds = []): PostCollection
    {
        $criteria = new Criteria();
        $criteria->setTitle('nf-blog::related-posts');
        $criteria->setLimit($limit);
        $criteria->addFilter(new NotFilter(NotFilter::CONNECTION_OR, [
            new EqualsAnyFilter('id', array_merge([$post->getId()], $excludeIds)),
        ]));
        if ($match !== null) {
            $criteria->addFilter($match);
        }

        $this->criteriaBuilder->addVisibilityFilters($criteria, $context);
        $this->criteriaBuilder->addListingAssociations($criteria);
        $criteria->addSorting(...$this->sortingNewestFirst());

        /** @var PostCollection $posts */
        $posts = $this->postRepository->search($criteria, $context->getContext())->getEntities();

        return $posts;
    }

    /**
     * Related posts ignore "sticky" – a pinned post should not dominate every recommendation.
     *
     * @return list<FieldSorting>
     */
    private function sortingNewestFirst(): array
    {
        return [
            new FieldSorting('publishedAt', FieldSorting::DESCENDING),
        ];
    }
}
