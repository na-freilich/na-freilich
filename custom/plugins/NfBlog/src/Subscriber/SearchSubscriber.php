<?php declare(strict_types=1);

namespace NaFreilich\Blog\Subscriber;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Service\BlogConfig;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Search\SearchPageLoadedEvent;
use Shopware\Storefront\Page\Suggest\SuggestPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Adds matching blog posts to the storefront search page and the search suggest dropdown.
 * Every search word must occur in title, teaser or content (AND across words).
 */
class SearchSubscriber implements EventSubscriberInterface
{
    public const EXTENSION_SEARCH = 'nfBlogSearch';
    public const EXTENSION_SUGGEST = 'nfBlogSuggest';

    private const SUGGEST_LIMIT = 3;
    private const MAX_TERMS = 8;
    private const MIN_TERM_LENGTH = 2;

    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly BlogConfig $config,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            SearchPageLoadedEvent::class => 'onSearchPageLoaded',
            SuggestPageLoadedEvent::class => 'onSuggestPageLoaded',
        ];
    }

    public function onSearchPageLoaded(SearchPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $limit = max(1, $this->config->int('searchLimit', $context->getSalesChannelId(), 6));
        $result = $this->search($event->getRequest(), $context, $limit);

        if ($result !== null) {
            $event->getPage()->addExtension(self::EXTENSION_SEARCH, $result);
        }
    }

    public function onSuggestPageLoaded(SuggestPageLoadedEvent $event): void
    {
        $result = $this->search($event->getRequest(), $event->getSalesChannelContext(), self::SUGGEST_LIMIT);

        if ($result !== null) {
            $event->getPage()->addExtension(self::EXTENSION_SUGGEST, $result);
        }
    }

    /**
     * @return EntitySearchResult<PostCollection>|null
     */
    private function search(Request $request, SalesChannelContext $context, int $limit): ?EntitySearchResult
    {
        if (!$this->config->bool('includeInSearch', $context->getSalesChannelId(), true)) {
            return null;
        }

        $terms = $this->terms((string) $request->query->get('search', ''));
        if ($terms === []) {
            return null;
        }

        $this->dispatcher->dispatch(new AddCacheTagEvent(CacheInvalidationSubscriber::CACHE_TAG));

        $criteria = new Criteria();
        $criteria->setTitle('nf-blog::search');
        $criteria->setLimit($limit);
        $criteria->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT);
        foreach ($terms as $term) {
            $criteria->addFilter(new OrFilter([
                new ContainsFilter('title', $term),
                new ContainsFilter('teaser', $term),
                new ContainsFilter('content', $term),
            ]));
        }

        $this->criteriaBuilder->addPublicFilters($criteria, $context);
        $this->criteriaBuilder->addListingAssociations($criteria);
        $this->criteriaBuilder->addSorting($criteria);

        $result = $this->postRepository->search($criteria, $context->getContext());

        return $result->getTotal() > 0 ? $result : null;
    }

    /**
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        if (preg_match('/^"(.+)"$/u', $query, $match) === 1) {
            return [trim($match[1])];
        }

        $terms = preg_split('/\s+/u', $query) ?: [];
        $terms = array_filter($terms, static fn (string $term) => mb_strlen($term) >= self::MIN_TERM_LENGTH);

        return \array_slice(array_values(array_unique($terms)), 0, self::MAX_TERMS);
    }
}
