<?php declare(strict_types=1);

namespace NaFreilich\Blog\Admin;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\Common\IterableQuery;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\Common\IteratorFactory;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Elasticsearch\Admin\Indexer\AbstractAdminIndexer;

/**
 * Makes blog posts findable in the administration's global search when the
 * Elasticsearch admin search is enabled. Only registered if the Elasticsearch bundle is present.
 */
class PostAdminSearchIndexer extends AbstractAdminIndexer
{
    /**
     * @param EntityRepository<PostCollection> $repository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly IteratorFactory $iteratorFactory,
        private readonly EntityRepository $repository,
        private readonly int $batchSize,
    ) {
    }

    public function getDecorated(): AbstractAdminIndexer
    {
        throw new DecorationPatternException(self::class);
    }

    public function getEntity(): string
    {
        return PostDefinition::ENTITY_NAME;
    }

    public function getName(): string
    {
        return 'nf-blog-post-listing';
    }

    public function getIterator(): IterableQuery
    {
        return $this->iteratorFactory->createIterator($this->getEntity(), null, $this->batchSize);
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array{total: int, data: PostCollection}
     */
    public function globalData(array $result, Context $context): array
    {
        $ids = array_column($result['hits'], 'id');

        /** @var PostCollection $posts */
        $posts = $this->repository->search(new Criteria($ids), $context)->getEntities();

        return ['total' => (int) $result['total'], 'data' => $posts];
    }

    /**
     * @param array<string> $ids
     *
     * @return array<string, array{id: string, text: string}>
     */
    public function fetch(array $ids): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS id,
                    GROUP_CONCAT(DISTINCT t.`title` SEPARATOR " ") AS title,
                    GROUP_CONCAT(DISTINCT t.`slug` SEPARATOR " ") AS slug
               FROM `nf_blog_post` p
               LEFT JOIN `nf_blog_post_translation` t ON t.`nf_blog_post_id` = p.`id`
              WHERE p.`id` IN (:ids)
              GROUP BY p.`id`',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY]
        );

        $mapped = [];
        foreach ($rows as $row) {
            $id = (string) $row['id'];
            $mapped[$id] = [
                'id' => $id,
                'text' => mb_strtolower(trim(($row['title'] ?? '') . ' ' . ($row['slug'] ?? ''))),
            ];
        }

        return $mapped;
    }
}
