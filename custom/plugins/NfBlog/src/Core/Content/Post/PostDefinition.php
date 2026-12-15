<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post;

use NaFreilich\Blog\Core\Content\Author\AuthorDefinition;
use NaFreilich\Blog\Core\Content\Category\CategoryDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostCategory\PostCategoryDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostMedia\PostMediaDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostProduct\PostProductDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostSection\PostSectionDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostTag\PostTagDefinition;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostTranslation\PostTranslationDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Content\ProductStream\ProductStreamDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Tag\TagDefinition;

class PostDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'nf_blog_post';

    public const PRODUCTS_MANUAL = 'manual';
    public const PRODUCTS_STREAM = 'stream';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return PostEntity::class;
    }

    public function getCollectionClass(): string
    {
        return PostCollection::class;
    }

    public function getDefaults(): array
    {
        return [
            'active' => true,
            'sticky' => false,
            'noIndex' => false,
            'productAssignmentType' => self::PRODUCTS_MANUAL,
        ];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new ApiAware(), new PrimaryKey(), new Required()),

            (new BoolField('active', 'active'))->addFlags(new ApiAware()),
            (new DateTimeField('published_at', 'publishedAt'))->addFlags(new ApiAware(), new Required()),
            (new DateTimeField('visible_from', 'visibleFrom'))->addFlags(new ApiAware()),
            (new DateTimeField('visible_until', 'visibleUntil'))->addFlags(new ApiAware()),
            (new BoolField('sticky', 'sticky'))->addFlags(new ApiAware()),
            (new BoolField('no_index', 'noIndex'))->addFlags(new ApiAware()),
            (new StringField('canonical_url', 'canonicalUrl', 2048))->addFlags(new ApiAware()),
            (new StringField('product_assignment_type', 'productAssignmentType', 16))->addFlags(new ApiAware()),

            (new FkField('cover_media_id', 'coverMediaId', MediaDefinition::class))->addFlags(new ApiAware()),
            (new FkField('teaser_media_id', 'teaserMediaId', MediaDefinition::class))->addFlags(new ApiAware()),
            (new FkField('main_category_id', 'mainCategoryId', CategoryDefinition::class))->addFlags(new ApiAware()),
            (new FkField('author_id', 'authorId', AuthorDefinition::class))->addFlags(new ApiAware()),
            (new FkField('product_stream_id', 'productStreamId', ProductStreamDefinition::class))->addFlags(new ApiAware()),

            (new TranslatedField('title'))->addFlags(new ApiAware(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new TranslatedField('slug'))->addFlags(new ApiAware(), new SearchRanking(SearchRanking::MIDDLE_SEARCH_RANKING)),
            (new TranslatedField('teaser'))->addFlags(new ApiAware(), new SearchRanking(SearchRanking::LOW_SEARCH_RANKING)),
            (new TranslatedField('content'))->addFlags(new ApiAware()),
            (new TranslatedField('extraContent'))->addFlags(new ApiAware()),
            (new TranslatedField('metaTitle'))->addFlags(new ApiAware()),
            (new TranslatedField('metaDescription'))->addFlags(new ApiAware()),
            (new TranslatedField('customFields'))->addFlags(new ApiAware()),

            (new ManyToOneAssociationField('cover', 'cover_media_id', MediaDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('teaserMedia', 'teaser_media_id', MediaDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('mainCategory', 'main_category_id', CategoryDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('author', 'author_id', AuthorDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('productStream', 'product_stream_id', ProductStreamDefinition::class, 'id', false))->addFlags(new ApiAware()),

            (new ManyToManyAssociationField('categories', CategoryDefinition::class, PostCategoryDefinition::class, 'post_id', 'category_id'))->addFlags(new ApiAware()),
            (new ManyToManyAssociationField('products', ProductDefinition::class, PostProductDefinition::class, 'post_id', 'product_id'))->addFlags(new ApiAware()),
            (new ManyToManyAssociationField('tags', TagDefinition::class, PostTagDefinition::class, 'post_id', 'tag_id'))->addFlags(new ApiAware()),

            (new OneToManyAssociationField('sections', PostSectionDefinition::class, 'post_id'))->addFlags(new ApiAware(), new CascadeDelete()),
            (new OneToManyAssociationField('gallery', PostMediaDefinition::class, 'post_id'))->addFlags(new ApiAware(), new CascadeDelete()),

            (new TranslationsAssociationField(PostTranslationDefinition::class, 'nf_blog_post_id'))->addFlags(new ApiAware(), new Required()),
        ]);
    }
}
