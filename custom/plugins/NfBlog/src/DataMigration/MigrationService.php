<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use NaFreilich\Blog\DataMigration\Source\MigrationSourceInterface;
use NaFreilich\Blog\DataMigration\Source\SourceRecord;
use NaFreilich\Blog\Exception\NfBlogException;
use NaFreilich\Blog\Seo\PostSeoUrlRoute;
use NaFreilich\Blog\Subscriber\CacheInvalidationSubscriber;
use Shopware\Core\Content\Seo\SeoUrlUpdater;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Indexing\EntityIndexerRegistry;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Imports the content of a migration source into the blog.
 *
 * Used by the administration (MigrationController) and the command line (MigrateCommand).
 *
 * @phpstan-import-type Warning from MigrationWarning
 * @phpstan-import-type Run from MigrationStorage
 */
class MigrationService
{
    /**
     * Available for every source: import records again that are already in the blog.
     */
    public const OPTION_OVERWRITE = 'overwrite';

    private const MAX_ERROR_LENGTH = 500;

    /**
     * @var array<string, EntityRepository>
     */
    private readonly array $repositories;

    public function __construct(
        private readonly MigrationSourceRegistry $registry,
        private readonly MigrationStorage $storage,
        private readonly Connection $connection,
        EntityRepository $categoryRepository,
        EntityRepository $authorRepository,
        EntityRepository $postRepository,
        private readonly SeoUrlUpdater $seoUrlUpdater,
        private readonly CacheInvalidator $cacheInvalidator,
    ) {
        $this->repositories = [
            MigrationEntity::CATEGORY => $categoryRepository,
            MigrationEntity::AUTHOR => $authorRepository,
            MigrationEntity::POST => $postRepository,
        ];
    }

    /**
     * All registered sources with their options and their last run.
     *
     * @return list<array<string, mixed>>
     */
    public function getSources(): array
    {
        return array_values(array_map(fn (MigrationSourceInterface $source) => $this->describe($source), $this->registry->all()));
    }

    /**
     * @return list<Run>
     */
    public function getRuns(int $limit = 10): array
    {
        return $this->storage->getRuns($limit);
    }

    /**
     * Compares the source with the blog without changing anything: how many records exist,
     * how many are imported, and what to expect when importing the rest.
     *
     * @return array{source: string, available: bool, entities: array<string, array{total: int, imported: int, pending: int}>, pending: int, warnings: list<Warning>}
     */
    public function analyze(string $sourceKey, Context $context): array
    {
        $source = $this->registry->get($sourceKey);

        $analysis = [
            'source' => $source->getKey(),
            'available' => $source->isAvailable(),
            'entities' => [],
            'pending' => 0,
            'warnings' => [],
        ];

        if (!$analysis['available']) {
            return $analysis;
        }

        $mappings = [];
        $known = [];
        foreach (MigrationEntity::ORDER as $entity) {
            $sourceIds = $source->getSourceIds($entity);
            $mappings[$entity] = $this->storage->getMapping($source->getKey(), $entity);
            $known[$entity] = array_fill_keys($sourceIds, true);

            $imported = \count(array_intersect_key($known[$entity], $mappings[$entity]));
            $analysis['entities'][$entity] = [
                'total' => \count($sourceIds),
                'imported' => $imported,
                'pending' => \count($sourceIds) - $imported,
            ];
            $analysis['pending'] += \count($sourceIds) - $imported;
        }

        $warnings = $source->check();
        foreach (MigrationEntity::ORDER as $entity) {
            if ($analysis['entities'][$entity]['pending'] === 0) {
                continue;
            }

            foreach ($source->read($entity, $context) as $record) {
                if (isset($mappings[$entity][$record->sourceId])) {
                    continue;
                }

                array_push($warnings, ...$record->warnings);
                foreach ($this->references($record) as [$field, $referencedEntity, $referencedId]) {
                    if (!isset($known[$referencedEntity][$referencedId])) {
                        $warnings[] = $this->missingReference($record, $field, $referencedEntity, $referencedId);
                    }
                }
            }
        }

        $analysis['warnings'] = $warnings;

        return $analysis;
    }

    /**
     * Imports everything that is not in the blog yet (and, with the option "overwrite", everything else again).
     * One broken record does not stop the import, it is reported in the warnings of the run.
     *
     * @param array<string, mixed> $options option key => bool, missing options use their default
     *
     * @return Run
     */
    public function run(string $sourceKey, array $options, Context $context, ?string $userId = null): array
    {
        $source = $this->registry->get($sourceKey);
        if (!$source->isAvailable()) {
            throw NfBlogException::migrationSourceUnavailable($sourceKey);
        }

        $options = $this->resolveOptions($source, $options);
        $runId = $this->storage->startRun($source->getKey(), $source->getVersion(), $options, $userId);

        $result = ['entities' => []];
        $warnings = [];
        $failed = false;

        try {
            $writtenPostIds = $this->import($source, $options, $runId, $result, $warnings);

            $posts = $this->storage->getMapping($source->getKey(), MigrationEntity::POST);
            array_push($warnings, ...$source->finalize($options, $posts, $context));

            if ($source->transfersSeoUrls($options)) {
                $this->generateMissingSeoUrls($writtenPostIds);
            }
        } catch (\Throwable $e) {
            $failed = true;
            $warnings[] = MigrationWarning::create(
                MigrationWarning::ERROR,
                'run.failed',
                'The import was aborted: {error}',
                ['error' => $this->shorten($e->getMessage())]
            );
        }

        $this->cacheInvalidator->invalidate([CacheInvalidationSubscriber::CACHE_TAG]);
        $this->storage->finishRun($runId, $this->status($result, $failed), $result, $warnings);

        $run = $this->storage->getRun($runId);
        \assert($run !== null);

        return $run;
    }

    /**
     * @param array<string, bool> $options
     * @param array<string, mixed> $result filled with the counters per entity
     * @param list<Warning> $warnings
     *
     * @return list<string> ids of the posts written in this run
     */
    private function import(MigrationSourceInterface $source, array $options, string $runId, array &$result, array &$warnings): array
    {
        $context = Context::createDefaultContext();
        $overwrite = $options[self::OPTION_OVERWRITE];
        $disableIndexing = $source->transfersSeoUrls($options);

        $writtenPostIds = [];
        $resolved = [];

        foreach (MigrationEntity::ORDER as $entity) {
            $counters = ['total' => 0, 'imported' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
            $resolved[$entity] = $this->storage->getMapping($source->getKey(), $entity);
            $result['entities'][$entity] = $counters;

            foreach ($source->read($entity, $context) as $record) {
                ++$counters['total'];

                $mappedId = $resolved[$entity][$record->sourceId] ?? null;
                $targetId = $mappedId ?? $this->newTargetId($record);
                $exists = $mappedId !== null || $this->storage->existingTargetIds($entity, [$targetId]) !== [];

                if ($exists && !$overwrite) {
                    ++$counters['skipped'];
                    if ($mappedId === null) {
                        // already in the blog under the id of the source, e.g. imported before the mapping existed
                        $this->storage->saveMapping($source->getKey(), $entity, $record->sourceId, $targetId, $runId);
                        $resolved[$entity][$record->sourceId] = $targetId;
                    }
                    $result['entities'][$entity] = $counters;

                    continue;
                }

                $recordWarnings = $record->warnings;
                $payload = $this->resolveReferences($record, $resolved, $recordWarnings);
                $payload['id'] = $targetId;

                try {
                    $this->write($entity, $payload, $exists, $context, $disableIndexing && $entity === MigrationEntity::POST);
                } catch (\Throwable $e) {
                    ++$counters['failed'];
                    $result['entities'][$entity] = $counters;
                    $warnings[] = MigrationWarning::create(
                        MigrationWarning::ERROR,
                        'record.failed',
                        'Could not be imported: {error}',
                        ['error' => $this->shorten($e->getMessage())],
                        $entity,
                        $record->sourceId,
                        $record->label
                    );

                    continue;
                }

                $this->storage->saveMapping($source->getKey(), $entity, $record->sourceId, $targetId, $runId);
                $resolved[$entity][$record->sourceId] = $targetId;
                ++$counters[$exists ? 'updated' : 'imported'];
                $result['entities'][$entity] = $counters;
                foreach ($recordWarnings as $warning) {
                    $warnings[] = [...$warning, 'targetId' => $targetId];
                }

                if ($entity === MigrationEntity::POST) {
                    $writtenPostIds[] = $targetId;
                }
            }
        }

        return $writtenPostIds;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function write(string $entity, array $payload, bool $exists, Context $context, bool $disableIndexing): void
    {
        $repository = $this->repositories[$entity];

        $this->connection->transactional(function () use ($entity, $payload, $exists, $context, $disableIndexing, $repository): void {
            if ($exists && $entity === MigrationEntity::POST) {
                $this->removePostChildren($payload['id']);
            }

            $upsert = static function (Context $context) use ($repository, $payload): void {
                $repository->upsert([$payload], $context);
            };

            if ($disableIndexing) {
                $context->state($upsert, EntityIndexerRegistry::DISABLE_INDEXING);
            } else {
                $upsert($context);
            }
        });
    }

    /**
     * Sections, gallery and assignments are replaced as a whole when a post is imported again.
     */
    private function removePostChildren(string $postId): void
    {
        foreach (['nf_blog_post_section', 'nf_blog_post_media', 'nf_blog_post_category', 'nf_blog_post_product', 'nf_blog_post_tag'] as $table) {
            $this->connection->executeStatement(
                sprintf('DELETE FROM `%s` WHERE `post_id` = :id', $table),
                ['id' => Uuid::fromHexToBytes($postId)]
            );
        }
    }

    /**
     * Posts whose SEO URLs were not taken over from the source get them from the SEO URL template.
     *
     * @param list<string> $postIds
     */
    private function generateMissingSeoUrls(array $postIds): void
    {
        if ($postIds === []) {
            return;
        }

        $withUrl = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(`foreign_key`)) FROM `seo_url` WHERE `route_name` = :route AND `foreign_key` IN (:ids)',
            ['route' => PostSeoUrlRoute::ROUTE_NAME, 'ids' => Uuid::fromHexToBytesList($postIds)],
            ['ids' => ArrayParameterType::BINARY]
        );

        $missing = array_values(array_diff($postIds, array_map('strval', $withUrl)));
        if ($missing !== []) {
            $this->seoUrlUpdater->update(PostSeoUrlRoute::ROUTE_NAME, $missing);
        }
    }

    private function newTargetId(SourceRecord $record): string
    {
        if ($record->preferredId !== null && Uuid::isValid($record->preferredId)) {
            return strtolower($record->preferredId);
        }

        return Uuid::randomHex();
    }

    /**
     * @param array<string, array<string, string>> $resolved entity => id in the source => id in the blog
     * @param list<Warning> $warnings
     *
     * @return array<string, mixed>
     */
    private function resolveReferences(SourceRecord $record, array $resolved, array &$warnings): array
    {
        $payload = $record->payload;

        foreach ($record->references as $field => [$entity, $sourceId]) {
            $payload[$field] = $resolved[$entity][$sourceId] ?? null;
            if ($payload[$field] === null) {
                $warnings[] = $this->missingReference($record, $field, $entity, $sourceId);
            }
        }

        foreach ($record->referenceLists as $field => [$entity, $sourceIds]) {
            $payload[$field] = [];
            foreach ($sourceIds as $sourceId) {
                if (isset($resolved[$entity][$sourceId])) {
                    $payload[$field][] = ['id' => $resolved[$entity][$sourceId]];
                } else {
                    $warnings[] = $this->missingReference($record, $field, $entity, $sourceId);
                }
            }
        }

        return $payload;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> [field, entity, sourceId]
     */
    private function references(SourceRecord $record): array
    {
        $references = [];
        foreach ($record->references as $field => [$entity, $sourceId]) {
            $references[] = [$field, $entity, $sourceId];
        }
        foreach ($record->referenceLists as $field => [$entity, $sourceIds]) {
            foreach ($sourceIds as $sourceId) {
                $references[] = [$field, $entity, $sourceId];
            }
        }

        return $references;
    }

    /**
     * @return Warning
     */
    private function missingReference(SourceRecord $record, string $field, string $entity, string $sourceId): array
    {
        return MigrationWarning::create(
            MigrationWarning::WARNING,
            'reference.missing',
            'The assigned {entity} "{id}" does not exist in the source, "{field}" stays empty.',
            ['entity' => $entity, 'id' => $sourceId, 'field' => $field],
            $record->entity,
            $record->sourceId,
            $record->label
        );
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, bool>
     */
    private function resolveOptions(MigrationSourceInterface $source, array $options): array
    {
        $resolved = [];
        foreach ($this->optionDefaults($source) as $name => $default) {
            $resolved[$name] = \array_key_exists($name, $options)
                ? filter_var($options[$name], \FILTER_VALIDATE_BOOLEAN)
                : $default;
        }

        return $resolved;
    }

    /**
     * @return array<string, bool>
     */
    private function optionDefaults(MigrationSourceInterface $source): array
    {
        return [...$source->getOptions(), self::OPTION_OVERWRITE => false];
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(MigrationSourceInterface $source): array
    {
        $options = [];
        foreach ($this->optionDefaults($source) as $name => $default) {
            $options[] = ['name' => $name, 'default' => $default];
        }

        $available = $source->isAvailable();

        return [
            'key' => $source->getKey(),
            'name' => $source->getName(),
            'available' => $available,
            'version' => $available ? $source->getVersion() : null,
            'options' => $options,
            'lastRun' => $this->storage->getLastRun($source->getKey()),
        ];
    }

    /**
     * @param array<string, mixed> $result
     */
    private function status(array $result, bool $aborted): string
    {
        $written = 0;
        $failed = 0;
        foreach ($result['entities'] as $counters) {
            $written += $counters['imported'] + $counters['updated'];
            $failed += $counters['failed'];
        }

        if (!$aborted && $failed === 0) {
            return MigrationStorage::STATUS_SUCCESS;
        }

        return $written > 0 ? MigrationStorage::STATUS_PARTIAL : MigrationStorage::STATUS_FAILED;
    }

    private function shorten(string $message): string
    {
        return mb_strlen($message) > self::MAX_ERROR_LENGTH
            ? mb_substr($message, 0, self::MAX_ERROR_LENGTH) . ' …'
            : $message;
    }
}
