<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration;

use NaFreilich\Blog\Core\Content\Author\AuthorDefinition;
use NaFreilich\Blog\Core\Content\Category\CategoryDefinition;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;

/**
 * The kinds of records a source can deliver.
 */
final class MigrationEntity
{
    public const CATEGORY = 'category';
    public const AUTHOR = 'author';
    public const POST = 'post';

    /**
     * Import order: posts reference categories and authors.
     */
    public const ORDER = [self::CATEGORY, self::AUTHOR, self::POST];

    /**
     * Blog entity (and table) each kind is written to.
     */
    public const TARGETS = [
        self::CATEGORY => CategoryDefinition::ENTITY_NAME,
        self::AUTHOR => AuthorDefinition::ENTITY_NAME,
        self::POST => PostDefinition::ENTITY_NAME,
    ];

    private function __construct()
    {
    }
}
