<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration\Source;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use NaFreilich\Blog\DataMigration\MigrationEntity;
use NaFreilich\Blog\DataMigration\MigrationWarning;
use NaFreilich\Blog\Seo\PostSeoUrlRoute;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Imports the blog of the plugin "NetzpBlog6" (Netzperfekt, "Blog Premium for SW 6").
 *
 * Reads the tables `s_plugin_netzp_blog*` directly, so the plugin itself may already be
 * deactivated. Records keep their ids, which keeps references from CMS elements valid.
 *
 * @phpstan-import-type Warning from MigrationWarning
 */
class NetzpBlog6Source implements MigrationSourceInterface
{
    public const KEY = 'netzp_blog6';

    public const OPTION_SEO_URLS = 'seoUrls';
    public const OPTION_CUSTOM_FIELD_SETS = 'customFieldSets';
    public const OPTION_CMS_ELEMENTS = 'cmsElements';

    private const PLUGIN_NAME = 'NetzpBlog6';
    private const ROUTE_NAME = 'frontend.blog.post';

    private const TABLES = [
        MigrationEntity::CATEGORY => 's_plugin_netzp_blog_category',
        MigrationEntity::AUTHOR => 's_plugin_netzp_blog_author',
        MigrationEntity::POST => 's_plugin_netzp_blog',
    ];

    /**
     * Entity names custom field sets are assigned to: NetzpBlog6 => blog.
     */
    private const CUSTOM_FIELD_ENTITIES = [
        's_plugin_netzp_blog' => 'nf_blog_post',
        's_plugin_netzp_blog_category' => 'nf_blog_category',
        's_plugin_netzp_blog_author' => 'nf_blog_author',
    ];

    /**
     * @var array<string, true>|null
     */
    private ?array $tables = null;

    /**
     * @var array<string, true>|null
     */
    private ?array $languages = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly NetzpBlog6CmsConverter $cmsConverter,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return 'NetzpBlog6 (Netzperfekt Blog)';
    }

    public function isAvailable(): bool
    {
        return $this->hasTable(self::TABLES[MigrationEntity::POST]);
    }

    public function getVersion(): ?string
    {
        $version = $this->connection->fetchOne('SELECT `version` FROM `plugin` WHERE `name` = :name', ['name' => self::PLUGIN_NAME]);

        return \is_string($version) && $version !== '' ? $version : null;
    }

    public function getOptions(): array
    {
        return [
            self::OPTION_SEO_URLS => true,
            self::OPTION_CUSTOM_FIELD_SETS => true,
            self::OPTION_CMS_ELEMENTS => true,
        ];
    }

    public function getSourceIds(string $entity): array
    {
        if (!$this->hasTable(self::TABLES[$entity])) {
            return [];
        }

        return array_map('strval', $this->connection->fetchFirstColumn(
            sprintf('SELECT LOWER(HEX(`id`)) FROM `%s`', self::TABLES[$entity])
        ));
    }

    public function read(string $entity, Context $context): iterable
    {
        return match ($entity) {
            MigrationEntity::CATEGORY => $this->readCategories(),
            MigrationEntity::AUTHOR => $this->readAuthors(),
            MigrationEntity::POST => $this->readPosts(),
            default => [],
        };
    }

    public function check(): array
    {
        $warnings = [];

        $active = $this->connection->fetchOne('SELECT `active` FROM `plugin` WHERE `name` = :name', ['name' => self::PLUGIN_NAME]);
        if ((int) $active === 1) {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'netzp.plugin_active',
                'NetzpBlog6 is still active. Saving a post there or rebuilding the indexes takes the SEO URLs back from the imported posts. Deactivate NetzpBlog6 once the import is checked.'
            );
        }

        $elements = $this->cmsConverter->netzpSlotCount();
        if ($elements > 0) {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'netzp.cms_elements',
                '{count} shopping experience element(s) still use NetzpBlog6. They are converted during the import if the option is enabled.',
                ['count' => $elements]
            );
        }

        $themeElements = $this->cmsConverter->themeSlotCount();
        if ($themeElements > 0) {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'netzp.theme_cms_elements',
                '{count} shopping experience element(s) of the theme still use NetzpBlog6. They are not converted.',
                ['count' => $themeElements]
            );
        }

        return $warnings;
    }

    public function transfersSeoUrls(array $options): bool
    {
        return $options[self::OPTION_SEO_URLS] ?? false;
    }

    public function finalize(array $options, array $posts, Context $context): array
    {
        $warnings = [];

        if ($options[self::OPTION_CUSTOM_FIELD_SETS] ?? false) {
            array_push($warnings, ...$this->assignCustomFieldSets());
        }

        if ($options[self::OPTION_SEO_URLS] ?? false) {
            array_push($warnings, ...$this->copySeoUrlTemplates());
            array_push($warnings, ...$this->transferSeoUrls($posts));
        }

        if ($options[self::OPTION_CMS_ELEMENTS] ?? false) {
            array_push($warnings, ...$this->cmsConverter->convert());
        }

        return $warnings;
    }

    /**
     * @return \Generator<SourceRecord>
     */
    private function readCategories(): \Generator
    {
        $rows = $this->rows('s_plugin_netzp_blog_category');
        $translations = $this->translations('s_plugin_netzp_blog_category_translation', 's_plugin_netzp_blog_category_id');

        $salesChannels = $this->existing('sales_channel', $this->column($rows, 'saleschannel_id'));
        $customerGroups = $this->existing('customer_group', $this->column($rows, 'customergroup_id'));
        $navigationCategories = $this->existing('category', $this->column($rows, 'navigationcategoryid'), true);
        $cmsPages = $this->existing('cms_page', array_filter(array_map(
            static fn (array $row) => self::hexString($row['cmspageid'] ?? null),
            $rows
        )), true);

        $categories = [];
        foreach ($rows as $row) {
            $id = self::hex($row['id']);
            if ($id === null) {
                continue;
            }

            $categories[] = [$id, $row, $this->label($translations[$id] ?? [], 'title')];
        }
        // NetzpBlog6 has no position, the alphabetical order keeps the import repeatable
        usort($categories, static fn (array $a, array $b) => strcasecmp($a[2], $b[2]));

        foreach ($categories as $position => [$id, $row, $label]) {
            $warnings = [];
            $translated = [];
            foreach ($translations[$id] ?? [] as $languageId => $translation) {
                $translated[$languageId] = [
                    'name' => self::text($translation['title'] ?? null),
                    'description' => self::text($translation['teaser'] ?? null),
                    'customFields' => self::customFields($translation['custom_fields'] ?? null),
                ];
            }
            $translated = $this->withDefaultLanguage($translated, ['name' => $label !== '' ? $label : $id], MigrationEntity::CATEGORY, $id, $label, $warnings);

            $salesChannelId = self::hex($row['saleschannel_id'] ?? null);
            $customerGroupId = self::hex($row['customergroup_id'] ?? null);
            $navigationCategoryId = self::hex($row['navigationcategoryid'] ?? null);
            $cmsPageId = self::hexString($row['cmspageid'] ?? null);

            yield new SourceRecord(
                MigrationEntity::CATEGORY,
                $id,
                $label,
                [
                    'position' => $position + 1,
                    'salesChannelId' => self::keep($salesChannelId, $salesChannels),
                    'customerGroupId' => self::keep($customerGroupId, $customerGroups),
                    'onlyLoggedIn' => (bool) ($row['onlyloggedin'] ?? false),
                    'inFeed' => (bool) ($row['includeinrss'] ?? false),
                    'cmsPageId' => self::keep($cmsPageId, $cmsPages),
                    'navigationCategoryId' => self::keep($navigationCategoryId, $navigationCategories),
                    'translations' => $translated,
                ],
                $id,
                [],
                [],
                $warnings
            );
        }
    }

    /**
     * @return \Generator<SourceRecord>
     */
    private function readAuthors(): \Generator
    {
        $rows = $this->rows('s_plugin_netzp_blog_author');
        $translations = $this->translations('s_plugin_netzp_blog_author_translation', 's_plugin_netzp_blog_author_id');
        $media = $this->existing('media', $this->column($rows, 'imageid'));

        foreach ($rows as $row) {
            $id = self::hex($row['id']);
            if ($id === null) {
                continue;
            }

            $label = $this->label($translations[$id] ?? [], 'name');
            $warnings = [];
            $translated = [];
            foreach ($translations[$id] ?? [] as $languageId => $translation) {
                $translated[$languageId] = [
                    'name' => self::text($translation['name'] ?? null),
                    'bio' => self::text($translation['bio'] ?? null),
                    'websiteUrl' => self::text($translation['link'] ?? null) ?? self::text($row['link'] ?? null),
                    'customFields' => self::customFields($translation['custom_fields'] ?? null),
                ];
            }
            $translated = $this->withDefaultLanguage($translated, ['name' => $label !== '' ? $label : $id], MigrationEntity::AUTHOR, $id, $label, $warnings);

            $avatarId = self::hex($row['imageid'] ?? null);
            if ($avatarId !== null && !isset($media[$avatarId])) {
                $warnings[] = $this->mediaMissing(MigrationEntity::AUTHOR, $id, $label, 'avatar');
                $avatarId = null;
            }

            yield new SourceRecord(
                MigrationEntity::AUTHOR,
                $id,
                $label,
                ['avatarMediaId' => $avatarId, 'translations' => $translated],
                $id,
                [],
                [],
                $warnings
            );
        }
    }

    /**
     * @return \Generator<SourceRecord>
     */
    private function readPosts(): \Generator
    {
        $rows = $this->rows('s_plugin_netzp_blog', '`postdate`, `created_at`, `id`');
        $translations = $this->translations('s_plugin_netzp_blog_translation', 's_plugin_netzp_blog_id');

        $items = $this->grouped('s_plugin_netzp_blog_item', 'blog_id', '`number`, `created_at`');
        $itemTranslations = $this->translations('s_plugin_netzp_blog_item_translation', 's_plugin_netzp_blog_item_id');
        $gallery = $this->grouped('s_plugin_netzp_blog_media', 'blog_id', '`number`, `created_at`');
        $products = $this->grouped('s_plugin_netzp_blog_product', 'blog_id');
        $tags = $this->grouped('s_plugin_netzp_blog_tag', 'blog_id');
        $categories = $this->grouped('s_plugin_netzp_blog_categories', 'blog_id');

        $media = $this->existing('media', [
            ...$this->column($rows, 'imageid'),
            ...$this->column($rows, 'imagepreviewid'),
            ...$this->column(array_merge(...array_values($items)), 'image_id'),
            ...$this->column(array_merge(...array_values($gallery)), 'media_id'),
        ]);
        $existingProducts = $this->existing('product', $this->column(array_merge(...array_values($products)), 'product_id'), true);
        $existingTags = $this->existing('tag', $this->column(array_merge(...array_values($tags)), 'tag_id'));
        $productStreams = $this->existing('product_stream', $this->column($rows, 'productstreamid'));

        $slugCounts = [];
        foreach ($translations as $postTranslations) {
            $slug = self::slug($postTranslations[Defaults::LANGUAGE_SYSTEM]['slug'] ?? null);
            if ($slug !== null) {
                $slugCounts[$slug] = ($slugCounts[$slug] ?? 0) + 1;
            }
        }

        foreach ($rows as $row) {
            $id = self::hex($row['id']);
            if ($id === null) {
                continue;
            }

            $label = $this->label($translations[$id] ?? [], 'title');
            $warnings = [];

            $translated = [];
            foreach ($translations[$id] ?? [] as $languageId => $translation) {
                $translated[$languageId] = [
                    'title' => self::text($translation['title'] ?? null),
                    'slug' => self::slug($translation['slug'] ?? null),
                    'teaser' => self::text($translation['teaser'] ?? null),
                    'content' => self::text($translation['contents'] ?? null),
                    'extraContent' => self::text($translation['custom'] ?? null),
                    'metaTitle' => self::text($translation['metatitle'] ?? null),
                    'metaDescription' => self::text($translation['metadescription'] ?? null),
                    'customFields' => self::customFields($translation['custom_fields'] ?? null),
                ];
            }
            $title = $label !== '' ? $label : $id;
            $translated = $this->withDefaultLanguage($translated, ['title' => $title, 'slug' => self::slugify($title)], MigrationEntity::POST, $id, $label, $warnings);

            $slug = $translated[Defaults::LANGUAGE_SYSTEM]['slug'];
            if (($slugCounts[$slug] ?? 0) > 1) {
                $warnings[] = MigrationWarning::create(
                    MigrationWarning::WARNING,
                    'post.duplicate_slug',
                    'The URL slug "{slug}" is used by {count} posts, only one of them can be reached under this SEO URL.',
                    ['slug' => $slug, 'count' => $slugCounts[$slug]],
                    MigrationEntity::POST,
                    $id,
                    $label
                );
            }

            $coverId = self::hex($row['imageid'] ?? null);
            if ($coverId !== null && !isset($media[$coverId])) {
                $warnings[] = $this->mediaMissing(MigrationEntity::POST, $id, $label, 'cover');
                $coverId = null;
            }
            $teaserId = self::hex($row['imagepreviewid'] ?? null);
            if ($teaserId !== null && !isset($media[$teaserId])) {
                $warnings[] = $this->mediaMissing(MigrationEntity::POST, $id, $label, 'teaser');
                $teaserId = null;
            }

            $streamId = self::keep(self::hex($row['productstreamid'] ?? null), $productStreams);
            $useStream = (bool) ($row['isproductstream'] ?? false) && $streamId !== null;

            $productIds = [];
            foreach ($products[$id] ?? [] as $product) {
                $productId = self::hex($product['product_id'] ?? null);
                if ($productId !== null && isset($existingProducts[$productId])) {
                    $productIds[$productId] = ['id' => $productId];
                }
            }
            $missingProducts = \count($products[$id] ?? []) - \count($productIds);
            if ($missingProducts > 0) {
                $warnings[] = MigrationWarning::create(
                    MigrationWarning::INFO,
                    'post.products_missing',
                    '{count} assigned product(s) do not exist any more and are skipped.',
                    ['count' => $missingProducts],
                    MigrationEntity::POST,
                    $id,
                    $label
                );
            }

            $tagIds = [];
            foreach ($tags[$id] ?? [] as $tag) {
                $tagId = self::hex($tag['tag_id'] ?? null);
                if ($tagId !== null && isset($existingTags[$tagId])) {
                    $tagIds[$tagId] = ['id' => $tagId];
                }
            }

            $sections = [];
            foreach ($items[$id] ?? [] as $item) {
                $itemId = self::hex($item['id']);
                if ($itemId === null) {
                    continue;
                }

                $section = ['id' => $itemId, 'position' => (int) ($item['number'] ?? 0), 'mediaId' => null];
                $imageId = self::hex($item['image_id'] ?? null);
                if ($imageId !== null && isset($media[$imageId])) {
                    $section['mediaId'] = $imageId;
                } elseif ($imageId !== null) {
                    $warnings[] = $this->mediaMissing(MigrationEntity::POST, $id, $label, 'section');
                }

                foreach ($itemTranslations[$itemId] ?? [] as $languageId => $translation) {
                    $section['translations'][$languageId] = [
                        'title' => self::text($translation['title'] ?? null),
                        'content' => self::text($translation['content'] ?? null),
                    ];
                }
                $sections[] = $section;
            }

            $galleryItems = [];
            foreach ($gallery[$id] ?? [] as $image) {
                $imageRowId = self::hex($image['id']);
                $mediaId = self::hex($image['media_id'] ?? null);
                if ($imageRowId === null || $mediaId === null) {
                    continue;
                }
                if (!isset($media[$mediaId])) {
                    $warnings[] = $this->mediaMissing(MigrationEntity::POST, $id, $label, 'gallery');

                    continue;
                }
                $galleryItems[] = ['id' => $imageRowId, 'mediaId' => $mediaId, 'position' => (int) ($image['number'] ?? 0)];
            }

            $references = [];
            $categoryId = self::hex($row['categoryid'] ?? null);
            if ($categoryId !== null) {
                $references['mainCategoryId'] = [MigrationEntity::CATEGORY, $categoryId];
            } else {
                $warnings[] = MigrationWarning::create(
                    MigrationWarning::INFO,
                    'post.no_category',
                    'The post has no category. It is imported without a main category and is visible in all sales channels.',
                    [],
                    MigrationEntity::POST,
                    $id,
                    $label
                );
            }
            $authorId = self::hex($row['authorid'] ?? null);
            if ($authorId !== null) {
                $references['authorId'] = [MigrationEntity::AUTHOR, $authorId];
            }

            $additionalCategoryIds = [];
            foreach ($categories[$id] ?? [] as $assignment) {
                $additionalCategoryId = self::hex($assignment['category_id'] ?? null);
                if ($additionalCategoryId !== null && $additionalCategoryId !== $categoryId) {
                    $additionalCategoryIds[$additionalCategoryId] = $additionalCategoryId;
                }
            }

            yield new SourceRecord(
                MigrationEntity::POST,
                $id,
                $label,
                [
                    'active' => true,
                    'publishedAt' => self::date($row['postdate'] ?? null) ?? self::dateTime($row['created_at'] ?? null),
                    'visibleFrom' => self::date($row['showfrom'] ?? null),
                    // NetzpBlog6 shows a post up to and including this day
                    'visibleUntil' => self::date($row['showuntil'] ?? null, '23:59:59'),
                    'sticky' => (bool) ($row['sticky'] ?? false),
                    'noIndex' => (bool) ($row['noindex'] ?? false),
                    'canonicalUrl' => self::text($row['canonicalUrl'] ?? null),
                    'coverMediaId' => $coverId,
                    'teaserMediaId' => $teaserId,
                    'productAssignmentType' => $useStream ? PostDefinition::PRODUCTS_STREAM : PostDefinition::PRODUCTS_MANUAL,
                    'productStreamId' => $streamId,
                    'translations' => $translated,
                    'products' => array_values($productIds),
                    'tags' => array_values($tagIds),
                    'sections' => $sections,
                    'gallery' => $galleryItems,
                ],
                $id,
                $references,
                ['categories' => [MigrationEntity::CATEGORY, array_values($additionalCategoryIds)]],
                $warnings
            );
        }
    }

    /**
     * Custom field sets assigned to the NetzpBlog6 entities are assigned to the blog entities as well,
     * so the imported custom field values can be edited in the administration.
     *
     * @return list<Warning>
     */
    private function assignCustomFieldSets(): array
    {
        $assigned = 0;

        foreach (self::CUSTOM_FIELD_ENTITIES as $sourceEntity => $targetEntity) {
            $setIds = $this->connection->fetchFirstColumn(
                'SELECT r.`set_id` FROM `custom_field_set_relation` r
                 WHERE r.`entity_name` = :source
                   AND NOT EXISTS (
                       SELECT 1 FROM `custom_field_set_relation` t
                       WHERE t.`set_id` = r.`set_id` AND t.`entity_name` = :target
                   )',
                ['source' => $sourceEntity, 'target' => $targetEntity]
            );

            foreach ($setIds as $setId) {
                $this->connection->insert('custom_field_set_relation', [
                    'id' => Uuid::randomBytes(),
                    'set_id' => $setId,
                    'entity_name' => $targetEntity,
                    'created_at' => $this->now(),
                ]);
                ++$assigned;
            }
        }

        if ($assigned === 0) {
            return [];
        }

        return [MigrationWarning::create(
            MigrationWarning::INFO,
            'netzp.custom_field_sets_assigned',
            '{count} custom field set assignment(s) were added for the blog.',
            ['count' => $assigned]
        )];
    }

    /**
     * Uses the SEO URL template of NetzpBlog6 for the blog, as long as the template of the blog
     * is untouched. Otherwise the next save of a post would move it to a new URL.
     *
     * @return list<Warning>
     */
    private function copySeoUrlTemplates(): array
    {
        $warnings = [];
        $templates = $this->connection->fetchAllAssociative(
            'SELECT `sales_channel_id`, `template` FROM `seo_url_template` WHERE `route_name` = :route',
            ['route' => self::ROUTE_NAME]
        );

        foreach ($templates as $row) {
            $template = trim((string) $row['template']);
            if ($template === '') {
                continue;
            }

            $converted = self::convertSeoUrlTemplate($template);
            if ($converted === null) {
                $warnings[] = MigrationWarning::create(
                    MigrationWarning::WARNING,
                    'netzp.seo_template_not_copied',
                    'The SEO URL template "{template}" could not be converted. Check the template for blog posts under Settings > SEO.',
                    ['template' => $template]
                );

                continue;
            }

            $existing = $this->connection->fetchAssociative(
                'SELECT `id`, `template` FROM `seo_url_template` WHERE `route_name` = :route AND `sales_channel_id` <=> :salesChannelId',
                ['route' => PostSeoUrlRoute::ROUTE_NAME, 'salesChannelId' => $row['sales_channel_id']]
            );

            if ($existing === false) {
                $this->connection->insert('seo_url_template', [
                    'id' => Uuid::randomBytes(),
                    'sales_channel_id' => $row['sales_channel_id'],
                    'route_name' => PostSeoUrlRoute::ROUTE_NAME,
                    'entity_name' => PostDefinition::ENTITY_NAME,
                    'template' => $converted,
                    'is_valid' => 1,
                    'created_at' => $this->now(),
                ]);
            } elseif ($existing['template'] === PostSeoUrlRoute::DEFAULT_TEMPLATE && $converted !== PostSeoUrlRoute::DEFAULT_TEMPLATE) {
                $this->connection->update(
                    'seo_url_template',
                    ['template' => $converted, 'is_valid' => 1, 'updated_at' => $this->now()],
                    ['id' => $existing['id']]
                );
            } else {
                continue;
            }

            $warnings[] = MigrationWarning::create(
                MigrationWarning::INFO,
                'netzp.seo_template_copied',
                'The SEO URL template for blog posts was set to "{template}", as in NetzpBlog6.',
                ['template' => $converted]
            );
        }

        return $warnings;
    }

    /**
     * Points the SEO URLs of the NetzpBlog6 posts, including old URLs that redirect, to the imported posts.
     *
     * @param array<string, string> $posts id in NetzpBlog6 => id in the blog
     *
     * @return list<Warning>
     */
    private function transferSeoUrls(array $posts): array
    {
        $transferred = 0;

        foreach ($posts as $sourceId => $targetId) {
            if (!Uuid::isValid($sourceId)) {
                continue;
            }

            // IGNORE: a URL the post already has in the blog is kept, the old one stays untouched
            $transferred += (int) $this->connection->executeStatement(
                'UPDATE IGNORE `seo_url`
                 SET `route_name` = :route, `path_info` = :pathInfo, `foreign_key` = :targetId, `updated_at` = :now
                 WHERE `route_name` = :sourceRoute AND `foreign_key` = :sourceId',
                [
                    'route' => PostSeoUrlRoute::ROUTE_NAME,
                    'pathInfo' => '/nf-blog/post/' . $targetId,
                    'targetId' => Uuid::fromHexToBytes($targetId),
                    'now' => $this->now(),
                    'sourceRoute' => self::ROUTE_NAME,
                    'sourceId' => Uuid::fromHexToBytes($sourceId),
                ]
            );
        }

        if ($transferred === 0) {
            return [];
        }

        return [MigrationWarning::create(
            MigrationWarning::INFO,
            'netzp.seo_urls_transferred',
            '{count} SEO URL(s) now point to the imported posts.',
            ['count' => $transferred]
        )];
    }

    /**
     * `{{ blogpost.translated.slug }}` => `{{ post.translated.slug }}`. Only templates built from
     * fields that exist under the same name in the blog are converted.
     */
    private static function convertSeoUrlTemplate(string $template): ?string
    {
        if (str_contains($template, '{%')) {
            return null;
        }

        $converted = (string) preg_replace('/\bblogpost\b/', 'post', $template);

        preg_match_all('/\{\{(.*?)\}\}/s', $converted, $matches);
        foreach ($matches[1] as $expression) {
            if (!preg_match('/^post\.(id|slug|title|translated\.(slug|title))$/', trim($expression))) {
                return null;
            }
        }

        return $converted;
    }

    /**
     * Every record needs its required fields in the system language.
     *
     * @param array<string, array<string, mixed>> $translations
     * @param array<string, string> $required field => fallback
     * @param list<Warning> $warnings
     *
     * @return array<string, array<string, mixed>>
     */
    private function withDefaultLanguage(array $translations, array $required, string $entity, string $id, string $label, array &$warnings): array
    {
        if (!isset($translations[Defaults::LANGUAGE_SYSTEM])) {
            $translations[Defaults::LANGUAGE_SYSTEM] = $translations === [] ? [] : reset($translations);
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'record.no_default_translation',
                'There is no text in the default language of the shop, it is filled from another language.',
                [],
                $entity,
                $id,
                $label
            );
        }

        foreach ($required as $field => $fallback) {
            if (($translations[Defaults::LANGUAGE_SYSTEM][$field] ?? null) === null) {
                $translations[Defaults::LANGUAGE_SYSTEM][$field] = $fallback;
                $warnings[] = MigrationWarning::create(
                    MigrationWarning::WARNING,
                    'record.field_generated',
                    'The required field "{field}" is empty and was set to "{value}".',
                    ['field' => $field, 'value' => $fallback],
                    $entity,
                    $id,
                    $label
                );
            }
        }

        return $translations;
    }

    /**
     * @return Warning
     */
    private function mediaMissing(string $entity, string $id, string $label, string $usage): array
    {
        return MigrationWarning::create(
            MigrationWarning::WARNING,
            'record.media_missing',
            'An assigned image ({usage}) does not exist in the media library any more and is skipped.',
            ['usage' => $usage],
            $entity,
            $id,
            $label
        );
    }

    /**
     * Name of a record in the system language, or in any other language.
     *
     * @param array<string, array<string, mixed>> $translations
     */
    private function label(array $translations, string $field): string
    {
        $label = self::text($translations[Defaults::LANGUAGE_SYSTEM][$field] ?? null);
        if ($label !== null) {
            return $label;
        }

        foreach ($translations as $translation) {
            $label = self::text($translation[$field] ?? null);
            if ($label !== null) {
                return $label;
            }
        }

        return '';
    }

    /**
     * Translation rows by id of the parent and language, without languages that were deleted.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function translations(string $table, string $parentColumn): array
    {
        $translations = [];
        foreach ($this->rows($table) as $row) {
            $parentId = self::hex($row[$parentColumn] ?? null);
            $languageId = self::hex($row['language_id'] ?? null);
            if ($parentId === null || $languageId === null || !isset($this->languages()[$languageId])) {
                continue;
            }

            $translations[$parentId][$languageId] = $row;
        }

        return $translations;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function grouped(string $table, string $parentColumn, ?string $orderBy = null): array
    {
        $grouped = [];
        foreach ($this->rows($table, $orderBy) as $row) {
            $parentId = self::hex($row[$parentColumn] ?? null);
            if ($parentId !== null) {
                $grouped[$parentId][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * All rows of a table. Tables added in later versions of NetzpBlog6 may be missing.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, ?string $orderBy = null): array
    {
        if (!$this->hasTable($table)) {
            return [];
        }

        return $this->connection->fetchAllAssociative(
            sprintf('SELECT * FROM `%s`%s', $table, $orderBy !== null ? ' ORDER BY ' . $orderBy : '')
        );
    }

    /**
     * Hex ids of a binary id column.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<string>
     */
    private function column(array $rows, string $column): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = self::hex($row[$column] ?? null);
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Which of the ids still exist in a Shopware table.
     *
     * @param array<string|null> $ids
     *
     * @return array<string, true>
     */
    private function existing(string $table, array $ids, bool $versioned = false): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (?string $id) => $id !== null && Uuid::isValid($id))));
        if ($ids === []) {
            return [];
        }

        $sql = sprintf('SELECT LOWER(HEX(`id`)) FROM `%s` WHERE `id` IN (:ids)', $table);
        $parameters = ['ids' => Uuid::fromHexToBytesList($ids)];
        if ($versioned) {
            $sql .= ' AND `version_id` = :version';
            $parameters['version'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        }

        $found = $this->connection->fetchFirstColumn($sql, $parameters, ['ids' => ArrayParameterType::BINARY]);

        return array_fill_keys(array_map('strval', $found), true);
    }

    private function hasTable(string $table): bool
    {
        if ($this->tables === null) {
            $this->tables = array_fill_keys(
                array_map('strval', $this->connection->fetchFirstColumn("SHOW TABLES LIKE 's\\_plugin\\_netzp\\_blog%'")),
                true
            );
        }

        return isset($this->tables[$table]);
    }

    /**
     * @return array<string, true>
     */
    private function languages(): array
    {
        return $this->languages ??= array_fill_keys(
            array_map('strval', $this->connection->fetchFirstColumn('SELECT LOWER(HEX(`id`)) FROM `language`')),
            true
        );
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }

    /**
     * Binary id => hex. NetzpBlog6 stores "not set" partly as NULL and partly as an id of zeros.
     */
    private static function hex(mixed $binary): ?string
    {
        if (!\is_string($binary) || \strlen($binary) !== 16) {
            return null;
        }

        $hex = bin2hex($binary);

        return trim($hex, '0') === '' ? null : $hex;
    }

    /**
     * The id, if the record it points to still exists.
     *
     * @param array<string, true> $existing
     */
    private static function keep(?string $id, array $existing): ?string
    {
        return $id !== null && isset($existing[$id]) ? $id : null;
    }

    /**
     * Id stored as text, e.g. the layout of a category.
     */
    private static function hexString(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        $value = strtolower(str_replace('-', '', trim($value)));

        return Uuid::isValid($value) && trim($value, '0') !== '' ? $value : null;
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        return $value;
    }

    /**
     * NetzpBlog6 allows a leading slash in the slug, the SEO URL is the same without it.
     */
    private static function slug(mixed $value): ?string
    {
        $slug = self::text($value);
        if ($slug === null) {
            return null;
        }

        $slug = trim(trim($slug), '/');

        return $slug !== '' ? $slug : null;
    }

    private static function slugify(string $value): string
    {
        $value = strtr(mb_strtolower($value), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $value), '-');

        return $slug !== '' ? $slug : 'post';
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function customFields(mixed $json): ?array
    {
        if (!\is_string($json) || $json === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return \is_array($decoded) && $decoded !== [] ? $decoded : null;
    }

    /**
     * Date without time (stored in UTC) => date time.
     */
    private static function date(mixed $date, string $time = '00:00:00'): ?string
    {
        if (!\is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $date) || str_starts_with($date, '0000')) {
            return null;
        }

        return substr($date, 0, 10) . 'T' . $time . '+00:00';
    }

    private static function dateTime(mixed $dateTime): string
    {
        try {
            $date = \is_string($dateTime) ? new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC')) : null;
        } catch (\Exception) {
            $date = null;
        }

        return ($date ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
