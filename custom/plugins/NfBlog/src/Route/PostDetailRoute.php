<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use NaFreilich\Blog\Exception\NfBlogException;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use NaFreilich\Blog\Service\PostProductLoader;
use NaFreilich\Blog\Subscriber\CacheInvalidationSubscriber;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['store-api']])]
class PostDetailRoute extends AbstractPostDetailRoute
{
    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly PostProductLoader $productLoader,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function getDecorated(): AbstractPostDetailRoute
    {
        throw new DecorationPatternException(self::class);
    }

    /**
     * Loads a single visible post including sections, gallery and the products available in the sales channel.
     */
    #[Route(
        path: '/store-api/nf-blog/post/{postId}',
        name: 'store-api.nf-blog.post',
        defaults: ['_entity' => 'nf_blog_post', '_httpCache' => true],
        methods: ['GET', 'POST']
    )]
    public function load(string $postId, Request $request, SalesChannelContext $context, Criteria $criteria): PostDetailRouteResponse
    {
        if (!Uuid::isValid($postId)) {
            throw NfBlogException::postNotFound($postId);
        }

        $this->dispatcher->dispatch(new AddCacheTagEvent(CacheInvalidationSubscriber::CACHE_TAG));

        $criteria->setIds([$postId]);
        $criteria->setLimit(1);
        $this->criteriaBuilder->addVisibilityFilters($criteria, $context);
        $this->criteriaBuilder->addDetailAssociations($criteria);

        $post = $this->postRepository->search($criteria, $context->getContext())->getEntities()->first();
        if (!$post instanceof PostEntity) {
            throw NfBlogException::postNotFound($postId);
        }

        $post->setProducts($this->productLoader->load($post, $context));

        return new PostDetailRouteResponse($post);
    }
}
