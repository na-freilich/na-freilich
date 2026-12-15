<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Author\Aggregate\AuthorTranslation;

use NaFreilich\Blog\Core\Content\Author\AuthorDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityTranslationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\CustomFields;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\AllowHtml;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class AuthorTranslationDefinition extends EntityTranslationDefinition
{
    public const ENTITY_NAME = 'nf_blog_author_translation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function getParentDefinitionClass(): string
    {
        return AuthorDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new StringField('name', 'name'))->addFlags(new ApiAware(), new Required()),
            (new StringField('job_title', 'jobTitle'))->addFlags(new ApiAware()),
            (new LongTextField('bio', 'bio'))->addFlags(new ApiAware(), new AllowHtml()),
            (new StringField('website_url', 'websiteUrl', 2048))->addFlags(new ApiAware()),
            (new CustomFields())->addFlags(new ApiAware()),
        ]);
    }
}
