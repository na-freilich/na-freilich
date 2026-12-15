<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post\Aggregate\PostMedia;

use Shopware\Core\Content\Media\MediaCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<PostMediaEntity>
 */
class PostMediaCollection extends EntityCollection
{
    public function sortByPosition(): void
    {
        $this->sort(static fn (PostMediaEntity $a, PostMediaEntity $b): int => $a->getPosition() <=> $b->getPosition());
    }

    public function getMediaCollection(): MediaCollection
    {
        return new MediaCollection(
            array_values(array_filter($this->fmap(static fn (PostMediaEntity $item) => $item->getMedia())))
        );
    }

    protected function getExpectedClass(): string
    {
        return PostMediaEntity::class;
    }
}
