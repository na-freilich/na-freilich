<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post\Aggregate\PostSection;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<PostSectionEntity>
 */
class PostSectionCollection extends EntityCollection
{
    public function sortByPosition(): void
    {
        $this->sort(static fn (PostSectionEntity $a, PostSectionEntity $b): int => $a->getPosition() <=> $b->getPosition());
    }

    protected function getExpectedClass(): string
    {
        return PostSectionEntity::class;
    }
}
