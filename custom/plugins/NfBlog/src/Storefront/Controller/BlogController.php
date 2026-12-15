<?php declare(strict_types=1);

namespace NaFreilich\Blog\Storefront\Controller;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Exception\NfBlogException;
use NaFreilich\Blog\Service\BlogConfig;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use NaFreilich\Blog\Storefront\Page\BlogPostPageLoader;
use NaFreilich\Blog\Subscriber\CacheInvalidationSubscriber;
use Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class BlogController extends StorefrontController
{
    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly BlogPostPageLoader $pageLoader,
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly BlogConfig $config,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    #[Route(path: '/nf-blog/post/{postId}', name: 'frontend.nf_blog.post', defaults: ['_httpCache' => true], methods: ['GET'])]
    public function post(string $postId, Request $request, SalesChannelContext $context): Response
    {
        $page = $this->pageLoader->load($request, $context, $postId);

        return $this->renderStorefront('@NfBlog/storefront/page/nf-blog/detail.html.twig', ['page' => $page]);
    }

    #[Route(path: '/nf-blog/feed.xml', name: 'frontend.nf_blog.feed', defaults: ['_httpCache' => true], methods: ['GET'])]
    public function feed(SalesChannelContext $context): Response
    {
        $salesChannelId = $context->getSalesChannelId();
        if (!$this->config->bool('feedEnabled', $salesChannelId, true)) {
            throw NfBlogException::feedDisabled();
        }

        $this->dispatcher->dispatch(new AddCacheTagEvent(CacheInvalidationSubscriber::CACHE_TAG));

        $criteria = new Criteria();
        $criteria->setTitle('nf-blog::feed');
        $criteria->setLimit(max(1, $this->config->int('feedLimit', $salesChannelId, 30)));
        $criteria->addAssociations(['cover.thumbnails', 'mainCategory', 'categories', 'author']);
        $criteria->addFilter(new OrFilter([
            new EqualsFilter('mainCategoryId', null),
            new EqualsFilter('mainCategory.inFeed', true),
        ]));
        $this->criteriaBuilder->addPublicFilters($criteria, $context);
        // feeds are chronological, "sticky" is ignored on purpose
        $criteria->addSorting(new FieldSorting('publishedAt', FieldSorting::DESCENDING));

        $response = $this->renderStorefront('@NfBlog/storefront/page/nf-blog/feed.xml.twig', [
            'posts' => $this->postRepository->search($criteria, $context->getContext())->getEntities(),
        ]);
        $response->headers->set('Content-Type', 'application/rss+xml; charset=utf-8');

        return $response;
    }
}
