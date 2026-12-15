<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<PostEntity>
 */
class PostCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return PostEntity::class;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_post_collection';
    }
}
