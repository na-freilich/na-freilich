<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Author;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<AuthorEntity>
 */
class AuthorCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return AuthorEntity::class;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_author_collection';
    }
}
