<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Author;

use NaFreilich\Blog\Core\Content\Author\Aggregate\AuthorTranslation\AuthorTranslationDefinition;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SetNullOnDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class AuthorDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'nf_blog_author';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return AuthorEntity::class;
    }

    public function getCollectionClass(): string
    {
        return AuthorCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new ApiAware(), new PrimaryKey(), new Required()),
            (new FkField('avatar_media_id', 'avatarMediaId', MediaDefinition::class))->addFlags(new ApiAware()),

            (new TranslatedField('name'))->addFlags(new ApiAware(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new TranslatedField('jobTitle'))->addFlags(new ApiAware()),
            (new TranslatedField('bio'))->addFlags(new ApiAware()),
            (new TranslatedField('websiteUrl'))->addFlags(new ApiAware()),
            (new TranslatedField('customFields'))->addFlags(new ApiAware()),

            (new ManyToOneAssociationField('avatar', 'avatar_media_id', MediaDefinition::class, 'id', true))->addFlags(new ApiAware()),
            (new OneToManyAssociationField('posts', PostDefinition::class, 'author_id'))->addFlags(new SetNullOnDelete()),

            (new TranslationsAssociationField(AuthorTranslationDefinition::class, 'nf_blog_author_id'))->addFlags(new ApiAware(), new Required()),
        ]);
    }
}
