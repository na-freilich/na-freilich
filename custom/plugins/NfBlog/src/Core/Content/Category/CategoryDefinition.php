<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Category;

use NaFreilich\Blog\Core\Content\Category\Aggregate\CategoryTranslation\CategoryTranslationDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostCategory\PostCategoryDefinition;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupDefinition;
use Shopware\Core\Content\Category\CategoryDefinition as ShopCategoryDefinition;
use Shopware\Core\Content\Cms\CmsPageDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SetNullOnDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\SalesChannel\SalesChannelDefinition;

class CategoryDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'nf_blog_category';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return CategoryEntity::class;
    }

    public function getCollectionClass(): string
    {
        return CategoryCollection::class;
    }

    public function getDefaults(): array
    {
        return [
            'position' => 0,
            'onlyLoggedIn' => false,
            'inFeed' => true,
        ];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new ApiAware(), new PrimaryKey(), new Required()),
            (new IntField('position', 'position'))->addFlags(new ApiAware()),
            (new FkField('sales_channel_id', 'salesChannelId', SalesChannelDefinition::class))->addFlags(new ApiAware()),
            (new FkField('customer_group_id', 'customerGroupId', CustomerGroupDefinition::class))->addFlags(new ApiAware()),
            (new BoolField('only_logged_in', 'onlyLoggedIn'))->addFlags(new ApiAware()),
            (new BoolField('in_feed', 'inFeed'))->addFlags(new ApiAware()),
            // plain id references: cms_page and category are version aware, the version is resolved at runtime
            (new FkField('cms_page_id', 'cmsPageId', CmsPageDefinition::class))->addFlags(new ApiAware()),
            (new FkField('navigation_category_id', 'navigationCategoryId', ShopCategoryDefinition::class))->addFlags(new ApiAware()),

            (new TranslatedField('name'))->addFlags(new ApiAware(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new TranslatedField('description'))->addFlags(new ApiAware()),
            (new TranslatedField('customFields'))->addFlags(new ApiAware()),

            (new ManyToOneAssociationField('salesChannel', 'sales_channel_id', SalesChannelDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('customerGroup', 'customer_group_id', CustomerGroupDefinition::class, 'id', false))->addFlags(new ApiAware()),

            (new OneToManyAssociationField('mainPosts', PostDefinition::class, 'main_category_id'))->addFlags(new SetNullOnDelete()),
            new ManyToManyAssociationField('posts', PostDefinition::class, PostCategoryDefinition::class, 'category_id', 'post_id'),

            (new TranslationsAssociationField(CategoryTranslationDefinition::class, 'nf_blog_category_id'))->addFlags(new ApiAware(), new Required()),
        ]);
    }
}
