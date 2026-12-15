<?php declare(strict_types=1);

namespace NaFreilich\Blog;

use Doctrine\DBAL\Connection;
use NaFreilich\Blog\Core\Content\Post\PostDefinition;
use NaFreilich\Blog\Seo\PostSeoUrlRoute;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;

class NfBlog extends Plugin
{
    public const MEDIA_FOLDER_NAME = 'Blog';

    /**
     * Tables in drop order (children first).
     */
    private const TABLES = [
        'nf_blog_migration_mapping',
        'nf_blog_migration_run',
        'nf_blog_post_media',
        'nf_blog_post_section_translation',
        'nf_blog_post_section',
        'nf_blog_post_tag',
        'nf_blog_post_product',
        'nf_blog_post_category',
        'nf_blog_post_translation',
        'nf_blog_post',
        'nf_blog_author_translation',
        'nf_blog_author',
        'nf_blog_category_translation',
        'nf_blog_category',
    ];

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // admin search indexer is optional – only wire it when the Elasticsearch bundle exists
        if (class_exists(\Shopware\Elasticsearch\Admin\Indexer\AbstractAdminIndexer::class)) {
            $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/Resources/config'));
            $loader->load('elasticsearch.xml');
        }
    }

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->ensureMediaFolder($installContext->getContext());
    }

    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->ensureMediaFolder($updateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = $this->container->get(Connection::class);
        foreach (self::TABLES as $table) {
            $connection->executeStatement(sprintf('DROP TABLE IF EXISTS `%s`', $table));
        }

        $connection->executeStatement(
            'DELETE FROM `seo_url` WHERE `route_name` = :route',
            ['route' => PostSeoUrlRoute::ROUTE_NAME]
        );
        $connection->executeStatement(
            'DELETE FROM `seo_url_template` WHERE `route_name` = :route',
            ['route' => PostSeoUrlRoute::ROUTE_NAME]
        );

        // the folder and its images stay in the media library, only the blog default is removed
        $defaultFolderId = Uuid::fromHexToBytes(self::defaultFolderId());
        $connection->executeStatement('UPDATE `media_folder` SET `default_folder_id` = NULL WHERE `default_folder_id` = :id', ['id' => $defaultFolderId]);
        $connection->executeStatement('DELETE FROM `media_default_folder` WHERE `id` = :id', ['id' => $defaultFolderId]);

        $this->removeMigrations();
    }

    public static function defaultFolderId(): string
    {
        return Uuid::fromStringToHex('nf_blog.media_default_folder');
    }

    private function ensureMediaFolder(Context $context): void
    {
        /** @var EntityRepository $defaultFolderRepository */
        $defaultFolderRepository = $this->container->get('media_default_folder.repository');
        $connection = $this->container->get(Connection::class);

        $exists = $connection->fetchOne(
            'SELECT 1 FROM `media_default_folder` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(self::defaultFolderId())]
        );
        if ($exists) {
            return;
        }

        $thumbnailSizeIds = $connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `media_thumbnail_size` WHERE `width` IN (400, 800, 1920)'
        );

        $defaultFolderRepository->create([[
            'id' => self::defaultFolderId(),
            'entity' => PostDefinition::ENTITY_NAME,
            'folder' => [
                'name' => self::MEDIA_FOLDER_NAME,
                'useParentConfiguration' => false,
                'configuration' => [
                    'createThumbnails' => true,
                    'keepAspectRatio' => true,
                    'thumbnailQuality' => 80,
                    'mediaThumbnailSizes' => array_map(static fn (string $id) => ['id' => $id], $thumbnailSizeIds),
                ],
            ],
        ]], $context);
    }
}
