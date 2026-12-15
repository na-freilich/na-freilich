<?php declare(strict_types=1);

namespace NaFreilich\Blog\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Initial schema of the na freilich blog.
 */
class Migration1797206400CreateBlogSchema extends MigrationStep
{
    private const TABLE_OPTIONS = 'ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci';

    public function getCreationTimestamp(): int
    {
        return 1797206400;
    }

    public function update(Connection $connection): void
    {
        foreach ($this->statements() as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /**
     * @return list<string>
     */
    private function statements(): array
    {
        $options = self::TABLE_OPTIONS;

        return [
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_category` (
                `id` BINARY(16) NOT NULL,
                `position` INT NOT NULL DEFAULT 0,
                `sales_channel_id` BINARY(16) NULL,
                `customer_group_id` BINARY(16) NULL,
                `only_logged_in` TINYINT(1) NOT NULL DEFAULT 0,
                `in_feed` TINYINT(1) NOT NULL DEFAULT 1,
                `cms_page_id` BINARY(16) NULL,
                `navigation_category_id` BINARY(16) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `fk.nf_blog_category.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_category.customer_group_id` FOREIGN KEY (`customer_group_id`)
                    REFERENCES `customer_group` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_category_translation` (
                `nf_blog_category_id` BINARY(16) NOT NULL,
                `language_id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NULL,
                `description` LONGTEXT NULL,
                `custom_fields` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`nf_blog_category_id`, `language_id`),
                CONSTRAINT `json.nf_blog_category_translation.custom_fields` CHECK (JSON_VALID(`custom_fields`)),
                CONSTRAINT `fk.nf_blog_category_translation.nf_blog_category_id` FOREIGN KEY (`nf_blog_category_id`)
                    REFERENCES `nf_blog_category` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_category_translation.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_author` (
                `id` BINARY(16) NOT NULL,
                `avatar_media_id` BINARY(16) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `fk.nf_blog_author.avatar_media_id` FOREIGN KEY (`avatar_media_id`)
                    REFERENCES `media` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_author_translation` (
                `nf_blog_author_id` BINARY(16) NOT NULL,
                `language_id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NULL,
                `job_title` VARCHAR(255) NULL,
                `bio` LONGTEXT NULL,
                `website_url` VARCHAR(2048) NULL,
                `custom_fields` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`nf_blog_author_id`, `language_id`),
                CONSTRAINT `json.nf_blog_author_translation.custom_fields` CHECK (JSON_VALID(`custom_fields`)),
                CONSTRAINT `fk.nf_blog_author_translation.nf_blog_author_id` FOREIGN KEY (`nf_blog_author_id`)
                    REFERENCES `nf_blog_author` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_author_translation.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post` (
                `id` BINARY(16) NOT NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `published_at` DATETIME(3) NOT NULL,
                `visible_from` DATETIME(3) NULL,
                `visible_until` DATETIME(3) NULL,
                `sticky` TINYINT(1) NOT NULL DEFAULT 0,
                `no_index` TINYINT(1) NOT NULL DEFAULT 0,
                `canonical_url` VARCHAR(2048) NULL,
                `product_assignment_type` VARCHAR(16) NOT NULL DEFAULT 'manual',
                `cover_media_id` BINARY(16) NULL,
                `teaser_media_id` BINARY(16) NULL,
                `main_category_id` BINARY(16) NULL,
                `author_id` BINARY(16) NULL,
                `product_stream_id` BINARY(16) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.nf_blog_post.listing` (`active`, `sticky`, `published_at`),
                CONSTRAINT `fk.nf_blog_post.cover_media_id` FOREIGN KEY (`cover_media_id`)
                    REFERENCES `media` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post.teaser_media_id` FOREIGN KEY (`teaser_media_id`)
                    REFERENCES `media` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post.main_category_id` FOREIGN KEY (`main_category_id`)
                    REFERENCES `nf_blog_category` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post.author_id` FOREIGN KEY (`author_id`)
                    REFERENCES `nf_blog_author` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post.product_stream_id` FOREIGN KEY (`product_stream_id`)
                    REFERENCES `product_stream` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_translation` (
                `nf_blog_post_id` BINARY(16) NOT NULL,
                `language_id` BINARY(16) NOT NULL,
                `title` VARCHAR(255) NULL,
                `slug` VARCHAR(255) NULL,
                `teaser` LONGTEXT NULL,
                `content` LONGTEXT NULL,
                `extra_content` LONGTEXT NULL,
                `meta_title` VARCHAR(255) NULL,
                `meta_description` LONGTEXT NULL,
                `custom_fields` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`nf_blog_post_id`, `language_id`),
                CONSTRAINT `json.nf_blog_post_translation.custom_fields` CHECK (JSON_VALID(`custom_fields`)),
                CONSTRAINT `fk.nf_blog_post_translation.nf_blog_post_id` FOREIGN KEY (`nf_blog_post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_translation.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_category` (
                `post_id` BINARY(16) NOT NULL,
                `category_id` BINARY(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`post_id`, `category_id`),
                CONSTRAINT `fk.nf_blog_post_category.post_id` FOREIGN KEY (`post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_category.category_id` FOREIGN KEY (`category_id`)
                    REFERENCES `nf_blog_category` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_product` (
                `post_id` BINARY(16) NOT NULL,
                `product_id` BINARY(16) NOT NULL,
                `product_version_id` BINARY(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`post_id`, `product_id`, `product_version_id`),
                CONSTRAINT `fk.nf_blog_post_product.post_id` FOREIGN KEY (`post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_product.product` FOREIGN KEY (`product_id`, `product_version_id`)
                    REFERENCES `product` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_tag` (
                `post_id` BINARY(16) NOT NULL,
                `tag_id` BINARY(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`post_id`, `tag_id`),
                CONSTRAINT `fk.nf_blog_post_tag.post_id` FOREIGN KEY (`post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_tag.tag_id` FOREIGN KEY (`tag_id`)
                    REFERENCES `tag` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_section` (
                `id` BINARY(16) NOT NULL,
                `post_id` BINARY(16) NOT NULL,
                `media_id` BINARY(16) NULL,
                `position` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `fk.nf_blog_post_section.post_id` FOREIGN KEY (`post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_section.media_id` FOREIGN KEY (`media_id`)
                    REFERENCES `media` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_section_translation` (
                `nf_blog_post_section_id` BINARY(16) NOT NULL,
                `language_id` BINARY(16) NOT NULL,
                `title` VARCHAR(255) NULL,
                `content` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`nf_blog_post_section_id`, `language_id`),
                CONSTRAINT `fk.nf_blog_post_section_translation.section_id` FOREIGN KEY (`nf_blog_post_section_id`)
                    REFERENCES `nf_blog_post_section` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_section_translation.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
            <<<SQL
            CREATE TABLE IF NOT EXISTS `nf_blog_post_media` (
                `id` BINARY(16) NOT NULL,
                `post_id` BINARY(16) NOT NULL,
                `media_id` BINARY(16) NOT NULL,
                `position` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `fk.nf_blog_post_media.post_id` FOREIGN KEY (`post_id`)
                    REFERENCES `nf_blog_post` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.nf_blog_post_media.media_id` FOREIGN KEY (`media_id`)
                    REFERENCES `media` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) {$options}
            SQL,
        ];
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
