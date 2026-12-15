<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Category;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<CategoryEntity>
 */
class CategoryCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return CategoryEntity::class;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_category_collection';
    }
}
