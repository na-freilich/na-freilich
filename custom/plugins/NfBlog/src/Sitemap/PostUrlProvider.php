<?php declare(strict_types=1);

namespace NaFreilich\Blog\Sitemap;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use NaFreilich\Blog\Seo\PostSeoUrlRoute;
use NaFreilich\Blog\Service\BlogConfig;
use NaFreilich\Blog\Service\PostCriteriaBuilder;
use NaFreilich\Blog\Storefront\Page\BlogPostPage;
use Shopware\Core\Content\Sitemap\Provider\AbstractUrlProvider;
use Shopware\Core\Content\Sitemap\Struct\Url;
use Shopware\Core\Content\Sitemap\Struct\UrlResult;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

class PostUrlProvider extends AbstractUrlProvider
{
    private const CHANGE_FREQUENCY = 'weekly';
    private const PRIORITY = 0.6;

    /**
     * @param EntityRepository<PostCollection> $postRepository
     */
    public function __construct(
        private readonly EntityRepository $postRepository,
        private readonly PostCriteriaBuilder $criteriaBuilder,
        private readonly BlogConfig $config,
        private readonly Connection $connection,
        private readonly RouterInterface $router,
    ) {
    }

    public function getDecorated(): AbstractUrlProvider
    {
        throw new DecorationPatternException(self::class);
    }

    public function getName(): string
    {
        return 'nf_blog_post';
    }

    public function getUrls(SalesChannelContext $context, int $limit, ?int $offset = null): UrlResult
    {
        if ($this->config->bool('excludeFromSitemap', $context->getSalesChannelId())) {
            return new UrlResult([], null);
        }

        $criteria = new Criteria();
        $criteria->setTitle('nf-blog::sitemap');
        $criteria->setLimit($limit);
        $criteria->setOffset($offset ?? 0);
        $criteria->addSorting(new FieldSorting('id'));
        $this->criteriaBuilder->addPublicFilters($criteria, $context);

        /** @var PostCollection $posts */
        $posts = $this->postRepository->search($criteria, $context->getContext())->getEntities();
        if ($posts->count() === 0) {
            return new UrlResult([], null);
        }

        $seoPaths = $this->seoPaths(array_values($posts->getIds()), $context);

        $urls = [];
        foreach ($posts as $post) {
            $url = new Url();
            $url->setLoc($seoPaths[$post->getId()] ?? $this->fallbackPath($post));
            $url->setLastmod($post->getUpdatedAt() ?? $post->getCreatedAt() ?? new \DateTime());
            $url->setChangefreq(self::CHANGE_FREQUENCY);
            $url->setPriority(self::PRIORITY);
            $url->setResource(BlogPostPage::class);
            $url->setIdentifier($post->getId());
            $urls[] = $url;
        }

        $nextOffset = \count($urls) < $limit ? null : ($offset ?? 0) + $limit;

        return new UrlResult($urls, $nextOffset);
    }

    /**
     * @param list<string> $postIds
     *
     * @return array<string, string>
     */
    private function seoPaths(array $postIds, SalesChannelContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`foreign_key`)) AS id, `seo_path_info` AS path
               FROM `seo_url`
              WHERE `route_name` = :route
                AND `foreign_key` IN (:ids)
                AND `sales_channel_id` = :salesChannelId
                AND `language_id` = :languageId
                AND `is_canonical` = 1
                AND `is_deleted` = 0',
            [
                'route' => PostSeoUrlRoute::ROUTE_NAME,
                'ids' => Uuid::fromHexToBytesList($postIds),
                'salesChannelId' => Uuid::fromHexToBytes($context->getSalesChannelId()),
                'languageId' => Uuid::fromHexToBytes($context->getLanguageId()),
            ],
            ['ids' => ArrayParameterType::BINARY]
        );

        return array_column($rows, 'path', 'id');
    }

    private function fallbackPath(PostEntity $post): string
    {
        $path = $this->router->generate(
            PostSeoUrlRoute::ROUTE_NAME,
            ['postId' => $post->getId()],
            UrlGeneratorInterface::ABSOLUTE_PATH
        );

        return ltrim($path, '/');
    }
}
