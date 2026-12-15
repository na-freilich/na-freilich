<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Extension;

use NaFreilich\Blog\Core\Content\Post\Aggregate\PostProduct\PostProductDefinition;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class ProductExtension extends EntityExtension
{
    public const PROPERTY = 'nfBlogPosts';

    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(
            new ManyToManyAssociationField(self::PROPERTY, PostDefinition::class, PostProductDefinition::class, 'product_id', 'post_id')
        );
    }

    public function getEntityName(): string
    {
        return ProductDefinition::ENTITY_NAME;
    }
}
