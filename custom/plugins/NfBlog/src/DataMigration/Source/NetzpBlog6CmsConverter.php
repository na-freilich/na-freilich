<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration\Source;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Cms\PostListingCmsElementResolver;
use NaFreilich\Blog\Cms\PostPartCmsElementResolver;
use NaFreilich\Blog\DataMigration\MigrationWarning;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Replaces NetzpBlog6 shopping experience slots with the matching NfBlog elements.
 * Theme elements (`single-blog`) are left as they are.
 *
 * @phpstan-import-type Warning from MigrationWarning
 */
class NetzpBlog6CmsConverter
{
    private const LISTING = 'netzp-blog6';
    private const DETAIL = 'netzp-blog6-detail';
    private const THEME = 'single-blog';

    private const BLOCKS = [
        'netzp-blog6-block' => 'nf-blog-listing',
        'netzp-blog6-detail-block' => 'nf-blog-post-part',
    ];

    private const PARTS = [
        'title' => 'title',
        'teaser' => 'teaser',
        'image' => 'image',
        'meta' => 'meta',
        'contents' => 'content',
        'custom' => 'extraContent',
        'items' => 'sections',
        'media' => 'gallery',
        'products' => 'products',
        'author' => 'author',
        'social' => 'share',
        'tags' => 'tags',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly CacheInvalidator $cacheInvalidator,
    ) {
    }

    public function netzpSlotCount(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `cms_slot` WHERE `type` IN (:types) AND `version_id` = :version',
            [
                'types' => [self::LISTING, self::DETAIL],
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ],
            ['types' => ArrayParameterType::STRING]
        );
    }

    public function themeSlotCount(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `cms_slot` WHERE `type` = :type AND `version_id` = :version',
            [
                'type' => self::THEME,
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ]
        );
    }

    /**
     * @return list<Warning>
     */
    public function convert(): array
    {
        $slots = $this->slots();
        if ($slots === []) {
            return [];
        }

        $warnings = [];
        $converted = 0;
        $pages = [];
        $pageIds = [];
        $blockIds = [];

        foreach ($slots as $slot) {
            $page = $slot['pageName'] !== '' ? $slot['pageName'] : $slot['pageId'];
            $pages[$page] = $page;
            $pageIds[$slot['pageId']] = $slot['pageId'];
            $blockIds[$slot['blockId']] = $slot['blockType'];

            foreach ($this->translations($slot['id']) as $languageId => $config) {
                $convertedConfig = $slot['type'] === self::DETAIL
                    ? $this->detailConfig($config, $page, $warnings)
                    : $this->listingConfig($config, $page, $warnings);

                $this->connection->update('cms_slot_translation', [
                    'config' => json_encode($convertedConfig, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
                    'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                ], [
                    'cms_slot_id' => Uuid::fromHexToBytes($slot['id']),
                    'cms_slot_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                    'language_id' => Uuid::fromHexToBytes($languageId),
                ]);
            }

            $this->connection->update('cms_slot', [
                'type' => $slot['type'] === self::DETAIL
                    ? PostPartCmsElementResolver::TYPE
                    : PostListingCmsElementResolver::TYPE,
                'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ], [
                'id' => Uuid::fromHexToBytes($slot['id']),
                'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ]);

            ++$converted;
        }

        foreach ($blockIds as $blockId => $blockType) {
            $newType = self::BLOCKS[$blockType] ?? null;
            if ($newType === null) {
                continue;
            }

            $this->connection->update('cms_block', [
                'type' => $newType,
                'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ], [
                'id' => Uuid::fromHexToBytes($blockId),
                'version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ]);
        }

        $this->cacheInvalidator->invalidate(array_map(
            static fn (string $id) => 'cms-page-' . $id,
            array_values($pageIds)
        ));

        $warnings[] = MigrationWarning::create(
            MigrationWarning::INFO,
            'netzp.cms_elements_converted',
            '{count} shopping experience element(s) were converted to the blog elements ({pages}).',
            ['count' => $converted, 'pages' => implode(', ', array_values($pages))]
        );

        return $warnings;
    }

    /**
     * @param array<string, mixed> $config
     * @param list<Warning> $warnings
     *
     * @return array<string, array{source: string, value: mixed}>
     */
    private function listingConfig(array $config, string $page, array &$warnings): array
    {
        $layout = (string) $this->value($config, 'layout', 'cards');
        $template = trim((string) $this->value($config, 'customTemplate', ''));
        $customPath = $this->twigPath($template);

        if ($layout === 'tpl' && $customPath === null && $template !== '') {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'netzp.cms_custom_template_inline',
                'The listing on "{page}" uses an inline Twig template. That is not supported; the listing is shown as a list instead.',
                ['page' => $page]
            );
            $layout = 'list';
            $template = '';
        } elseif ($layout === 'tpl' && $customPath !== null) {
            $layout = 'custom';
            $template = $customPath;
        } else {
            $layout = match ($layout) {
                'list' => 'list',
                'slider' => 'slider',
                'custom' => $customPath !== null ? 'custom' : 'grid',
                default => 'grid',
            };
            if ($layout !== 'custom') {
                $template = '';
            }
        }

        $heading = (string) $this->value($config, 'titleTag', 'h4');
        if (!\in_array($heading, ['h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $heading = 'h4';
        }

        $image = (string) $this->value($config, 'imageMode', 'cover');
        $image = \in_array($image, ['cover', 'contain', 'none'], true) ? $image : 'cover';

        $background = trim((string) $this->value($config, 'backgroundColor', ''));
        if ($background !== '') {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::INFO,
                'netzp.cms_background_color_dropped',
                'The background colour of the listing on "{page}" is not available on the blog listing element and was dropped.',
                ['page' => $page]
            );
        }

        $postId = $this->id($this->value($config, 'blogPost', null));
        $limit = (int) $this->value($config, 'numberOfPosts', 9);

        return [
            'layout' => $this->field($layout),
            'customTemplate' => $this->field($template),
            'columns' => $this->field(3),
            'limit' => $this->field($limit),
            'pagination' => $this->field(!$this->bool($config, 'noPagination', false)),
            'sorting' => $this->field($this->value($config, 'sortOrder', 'desc') === 'asc' ? 'oldest' : 'newest'),
            'categoryId' => $this->field($this->id($this->value($config, 'category', null))),
            'authorId' => $this->field($this->id($this->value($config, 'author', null))),
            'tagIds' => $this->field($this->ids($this->value($config, 'tags', null))),
            'postIds' => $this->field($postId !== null ? [$postId] : null),
            'filterCategories' => $this->field($this->bool($config, 'filterCategory', true)),
            'filterTags' => $this->field($this->bool($config, 'filterTags', false)),
            'filterAuthors' => $this->field($this->bool($config, 'filterAuthor', false)),
            'imageDisplay' => $this->field($image),
            'headingLevel' => $this->field($heading),
            'showTeaser' => $this->field(true),
            'showMeta' => $this->field(true),
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param list<Warning> $warnings
     *
     * @return array<string, array{source: string, value: mixed}>
     */
    private function detailConfig(array $config, string $page, array &$warnings): array
    {
        $part = (string) $this->value($config, 'part', 'title');
        $mapped = self::PARTS[$part] ?? null;
        if ($mapped === null) {
            $warnings[] = MigrationWarning::create(
                MigrationWarning::WARNING,
                'netzp.cms_part_unknown',
                'The post part "{part}" on "{page}" has no equivalent and is shown as the title.',
                ['part' => $part, 'page' => $page]
            );
            $mapped = 'title';
        }

        $heading = (string) $this->value($config, 'titleTag', 'h1');
        if (!\in_array($heading, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $heading = 'h1';
        }

        $imageSource = $this->value($config, 'imageType', 'post') === 'preview' ? 'teaser' : 'cover';
        $imageDisplay = match ((string) $this->value($config, 'imageMode', 'full')) {
            'fullcontain', 'contain' => 'contain',
            'responsive' => 'natural',
            default => 'cover',
        };

        $productDisplay = (string) $this->value($config, 'productDisplayMode', 'cover');
        if (!\in_array($productDisplay, ['standard', 'cover', 'contain'], true)) {
            $productDisplay = 'cover';
        }

        $productLayout = (string) $this->value($config, 'productLayout', 'standard');
        if (!\in_array($productLayout, ['standard', 'image', 'minimal'], true)) {
            $productLayout = 'standard';
        }

        return [
            'part' => $this->field($mapped),
            'headingLevel' => $this->field($heading),
            'imageSource' => $this->field($imageSource),
            'imageDisplay' => $this->field($imageDisplay),
            'imageMinHeight' => $this->field(360),
            'metaShowDate' => $this->field($this->bool($config, 'showDate', true)),
            'metaShowAuthor' => $this->field($this->bool($config, 'showAuthor', true)),
            'metaShowCategories' => $this->field($this->bool($config, 'showCategory', true)),
            'metaShowTags' => $this->field($this->bool($config, 'showTags', true)),
            'metaShowReadingTime' => $this->field(true),
            'authorShowAvatar' => $this->field($this->bool($config, 'showAuthorAvatar', true)),
            'authorShowBio' => $this->field($this->bool($config, 'showAuthorBio', true)),
            'productBoxLayout' => $this->field($productLayout),
            'productDisplayMode' => $this->field($productDisplay),
            'productMinWidth' => $this->field((int) $this->value($config, 'productMinWidth', 260)),
            'galleryColumns' => $this->field(4),
            'galleryShowCaptions' => $this->field($this->bool($config, 'showGalleryCaption', true)),
            'relatedLimit' => $this->field(3),
        ];
    }

    /**
     * @return list<array{id: string, type: string, blockId: string, blockType: string, pageId: string, pageName: string}>
     */
    private function slots(): array
    {
        $version = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.`id`)) AS `id`, s.`type`, LOWER(HEX(s.`cms_block_id`)) AS `blockId`, b.`type` AS `blockType`,
                    LOWER(HEX(p.`id`)) AS `pageId`,
                    COALESCE(
                        (SELECT pt.`name` FROM `cms_page_translation` pt
                         WHERE pt.`cms_page_id` = p.`id` AND pt.`cms_page_version_id` = p.`version_id`
                           AND pt.`language_id` = :system LIMIT 1),
                        (SELECT pt.`name` FROM `cms_page_translation` pt
                         WHERE pt.`cms_page_id` = p.`id` AND pt.`cms_page_version_id` = p.`version_id` LIMIT 1),
                        \'\'
                    ) AS `pageName`
             FROM `cms_slot` s
             INNER JOIN `cms_block` b ON b.`id` = s.`cms_block_id` AND b.`version_id` = s.`version_id`
             INNER JOIN `cms_section` sec ON sec.`id` = b.`cms_section_id` AND sec.`version_id` = b.`version_id`
             INNER JOIN `cms_page` p ON p.`id` = sec.`cms_page_id` AND p.`version_id` = sec.`version_id`
             WHERE s.`type` IN (:types) AND s.`version_id` = :version',
            [
                'types' => [self::LISTING, self::DETAIL],
                'version' => $version,
                'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
            ['types' => ArrayParameterType::STRING]
        );

        return array_map(static fn (array $row) => [
            'id' => (string) $row['id'],
            'type' => (string) $row['type'],
            'blockId' => (string) $row['blockId'],
            'blockType' => (string) $row['blockType'],
            'pageId' => (string) $row['pageId'],
            'pageName' => trim((string) $row['pageName']),
        ], $rows);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function translations(string $slotId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`language_id`)) AS `languageId`, `config`
             FROM `cms_slot_translation`
             WHERE `cms_slot_id` = :id AND `cms_slot_version_id` = :version',
            [
                'id' => Uuid::fromHexToBytes($slotId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
            ]
        );

        $translations = [];
        foreach ($rows as $row) {
            $config = $row['config'] ?? null;
            if (\is_string($config) && $config !== '') {
                $decoded = json_decode($config, true);
                $config = \is_array($decoded) ? $decoded : [];
            } else {
                $config = [];
            }
            $translations[(string) $row['languageId']] = $config;
        }

        return $translations;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function value(array $config, string $key, mixed $default): mixed
    {
        $field = $config[$key] ?? null;
        if (!\is_array($field)) {
            return $default;
        }

        return \array_key_exists('value', $field) ? $field['value'] : $default;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function bool(array $config, string $key, bool $default): bool
    {
        $value = $this->value($config, $key, $default);

        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{source: string, value: mixed}
     */
    private function field(mixed $value): array
    {
        return ['source' => 'static', 'value' => $value];
    }

    private function id(mixed $value): ?string
    {
        if (\is_string($value)) {
            $value = strtolower(str_replace('-', '', trim($value)));

            return Uuid::isValid($value) && trim($value, '0') !== '' ? $value : null;
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function ids(mixed $value): ?array
    {
        if (!\is_array($value)) {
            return null;
        }

        $ids = [];
        foreach ($value as $item) {
            $id = $this->id($item);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids !== [] ? array_values(array_unique($ids)) : null;
    }

    /**
     * NfBlog custom templates are Twig files, NetzpBlog6 also allowed inline Twig.
     */
    private function twigPath(string $template): ?string
    {
        $template = trim($template);
        if ($template === '') {
            return null;
        }

        if (str_contains($template, '{%') || str_contains($template, '{{')) {
            return null;
        }

        return str_contains($template, '.html.twig') || str_starts_with($template, '@') ? $template : null;
    }
}
