<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post\Aggregate\PostSection;

use NaFreilich\Blog\Core\Content\Post\Aggregate\PostSectionTranslation\PostSectionTranslationDefinition;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class PostSectionDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'nf_blog_post_section';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return PostSectionEntity::class;
    }

    public function getCollectionClass(): string
    {
        return PostSectionCollection::class;
    }

    public function getDefaults(): array
    {
        return ['position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new ApiAware(), new PrimaryKey(), new Required()),
            (new FkField('post_id', 'postId', PostDefinition::class))->addFlags(new ApiAware(), new Required()),
            (new FkField('media_id', 'mediaId', MediaDefinition::class))->addFlags(new ApiAware()),
            (new IntField('position', 'position'))->addFlags(new ApiAware()),

            (new TranslatedField('title'))->addFlags(new ApiAware()),
            (new TranslatedField('content'))->addFlags(new ApiAware()),

            (new ManyToOneAssociationField('post', 'post_id', PostDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('media', 'media_id', MediaDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new TranslationsAssociationField(PostSectionTranslationDefinition::class, 'nf_blog_post_section_id'))->addFlags(new ApiAware()),
        ]);
    }
}
