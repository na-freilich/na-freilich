<?php declare(strict_types=1);

namespace NaFreilich\Blog\Storefront\Page;

use NaFreilich\Blog\Core\Content\Post\PostEntity;
use NaFreilich\Blog\Route\AbstractPostDetailRoute;
use NaFreilich\Blog\Service\BlogConfig;
use NaFreilich\Blog\Service\RelatedPostLoader;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Cms\CmsPageEntity;
use Shopware\Core\Content\Cms\SalesChannel\SalesChannelCmsPageLoaderInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\GenericPageLoaderInterface;
use Shopware\Storefront\Page\MetaInformation;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

class BlogPostPageLoader
{
    /**
     * Request attribute holding the current post while its shopping experience layout is resolved,
     * read by the "nf-blog-post-part" CMS element.
     */
    public const POST_ATTRIBUTE = '_nfBlogPost';

    /**
     * @param SalesChannelRepository<CategoryCollection> $categoryRepository
     */
    public function __construct(
        private readonly GenericPageLoaderInterface $genericPageLoader,
        private readonly AbstractPostDetailRoute $detailRoute,
        private readonly SalesChannelCmsPageLoaderInterface $cmsPageLoader,
        private readonly SalesChannelRepository $categoryRepository,
        private readonly RelatedPostLoader $relatedPostLoader,
        private readonly BlogConfig $config,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function load(Request $request, SalesChannelContext $context, string $postId): BlogPostPage
    {
        $post = $this->detailRoute->load($postId, $request, $context, new Criteria())->getPost();
        $salesChannelId = $context->getSalesChannelId();

        $page = BlogPostPage::createFrom($this->genericPageLoader->load($request, $context));
        $page->setPost($post);
        $page->setMetaInformation($this->buildMetaInformation($post, $page->getMetaInformation()));

        $cmsPageId = $post->getMainCategory()?->getCmsPageId() ?? $this->config->string('detailCmsPageId', $salesChannelId);
        if ($cmsPageId !== null) {
            $page->setCmsPage($this->loadCmsPage($cmsPageId, $post, $request, $context));
        }

        $navigationCategoryId = $post->getMainCategory()?->getNavigationCategoryId()
            ?? $this->config->string('breadcrumbCategoryId', $salesChannelId);
        $page->setNavigationCategory($this->loadNavigationCategory($navigationCategoryId, $context));

        if ($page->getCmsPage() === null && $this->config->bool('showRelated', $salesChannelId, true)) {
            $page->setRelatedPosts(
                $this->relatedPostLoader->load($post, $context, $this->config->int('relatedLimit', $salesChannelId, 3))
            );
        }

        $this->dispatcher->dispatch(new BlogPostPageLoadedEvent($page, $context, $request));

        return $page;
    }

    private function buildMetaInformation(PostEntity $post, ?MetaInformation $meta): MetaInformation
    {
        $meta ??= new MetaInformation();
        $translated = $post->getTranslated();

        $title = $translated['metaTitle'] ?? null;
        $meta->setMetaTitle(\is_string($title) && $title !== '' ? $title : (string) ($translated['title'] ?? ''));

        $description = $translated['metaDescription'] ?? null;
        if (!\is_string($description) || $description === '') {
            $description = trim(strip_tags((string) ($translated['teaser'] ?? '')));
        }
        $meta->setMetaDescription(mb_substr($description, 0, 255));

        $authorName = $post->getAuthor()?->getTranslation('name');
        if (\is_string($authorName) && $authorName !== '') {
            $meta->setAuthor($authorName);
        }

        $meta->setRobots($post->isNoIndex() ? 'noindex,follow' : 'index,follow');

        return $meta;
    }

    private function loadCmsPage(string $cmsPageId, PostEntity $post, Request $request, SalesChannelContext $context): ?CmsPageEntity
    {
        if (!Uuid::isValid($cmsPageId)) {
            return null;
        }

        $request->attributes->set(self::POST_ATTRIBUTE, $post);

        try {
            $cmsPage = $this->cmsPageLoader->load($request, new Criteria([$cmsPageId]), $context)->getEntities()->first();
        } finally {
            $request->attributes->remove(self::POST_ATTRIBUTE);
        }

        return $cmsPage instanceof CmsPageEntity ? $cmsPage : null;
    }

    private function loadNavigationCategory(?string $categoryId, SalesChannelContext $context): ?CategoryEntity
    {
        if ($categoryId === null || !Uuid::isValid($categoryId)) {
            return null;
        }

        $category = $this->categoryRepository->search(new Criteria([$categoryId]), $context)->getEntities()->first();

        return $category instanceof CategoryEntity ? $category : null;
    }
}
