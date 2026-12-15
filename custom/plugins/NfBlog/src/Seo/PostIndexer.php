<?php declare(strict_types=1);

namespace NaFreilich\Blog\Seo;

use NaFreilich\Blog\Core\Content\Post\Aggregate\PostTranslation\PostTranslationDefinition;
use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Content\Seo\SeoUrlUpdater;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\Common\IteratorFactory;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexer;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexingMessage;
use Shopware\Core\Framework\Plugin\Exception\DecorationPatternException;

/**
 * Keeps the SEO URLs of blog posts up to date – on every write and on "dal:refresh:index".
 */
class PostIndexer extends EntityIndexer
{
    /**
     * @param EntityRepository<PostCollection> $repository
     */
    public function __construct(
        private readonly IteratorFactory $iteratorFactory,
        private readonly EntityRepository $repository,
        private readonly SeoUrlUpdater $seoUrlUpdater,
    ) {
    }

    public function getName(): string
    {
        return 'nf_blog_post.indexer';
    }

    public function iterate(?array $offset): ?EntityIndexingMessage
    {
        $iterator = $this->iteratorFactory->createIterator($this->repository->getDefinition(), $offset);
        $ids = $iterator->fetch();

        if ($ids === []) {
            return null;
        }

        return new EntityIndexingMessage(array_values($ids), $iterator->getOffset());
    }

    public function update(EntityWrittenContainerEvent $event): ?EntityIndexingMessage
    {
        $ids = $event->getPrimaryKeys(PostDefinition::ENTITY_NAME);

        foreach ($event->getPrimaryKeys(PostTranslationDefinition::ENTITY_NAME) as $key) {
            if (\is_array($key) && isset($key['nfBlogPostId'])) {
                $ids[] = $key['nfBlogPostId'];
            }
        }

        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if ($ids === []) {
            return null;
        }

        return new EntityIndexingMessage($ids, null, $event->getContext());
    }

    public function handle(EntityIndexingMessage $message): void
    {
        $ids = array_values(array_unique(array_filter((array) $message->getData(), 'is_string')));
        if ($ids === []) {
            return;
        }

        $this->seoUrlUpdater->update(PostSeoUrlRoute::ROUTE_NAME, $ids);
    }

    public function getTotal(): int
    {
        return $this->iteratorFactory->createIterator($this->repository->getDefinition())->fetchCount();
    }

    public function getDecorated(): EntityIndexer
    {
        throw new DecorationPatternException(self::class);
    }
}
