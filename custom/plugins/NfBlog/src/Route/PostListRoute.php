<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use NaFreilich\Blog\Subscriber\CacheInvalidationSubscriber;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['store-api']])]
class PostListRoute extends AbstractPostListRoute
{
    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function getDecorated(): AbstractPostListRoute
    {
        throw new DecorationPatternException(self::class);
    }

    /**
     * Lists all posts visible for the current context. Accepts a regular Store-API criteria
     * (filter, sort, limit, page, associations).
     */
    #[Route(
        path: '/store-api/nf-blog/posts',
        name: 'store-api.nf-blog.posts',
        defaults: ['_entity' => 'nf_blog_post', '_httpCache' => true],
        methods: ['GET', 'POST']
    )]
    public function load(Request $request, SalesChannelContext $context, Criteria $criteria): PostListRouteResponse
    {
        $this->dispatcher->dispatch(new AddCacheTagEvent(CacheInvalidationSubscriber::CACHE_TAG));

        $this->criteriaBuilder->addVisibilityFilters($criteria, $context);
        $this->criteriaBuilder->addListingAssociations($criteria);

        if ($criteria->getSorting() === []) {
            $this->criteriaBuilder->addSorting($criteria);
        }

        return new PostListRouteResponse($this->postRepository->search($criteria, $context->getContext()));
    }
}
