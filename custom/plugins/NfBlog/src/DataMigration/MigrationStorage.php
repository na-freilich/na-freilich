<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reads and writes the run history (`nf_blog_migration_run`) and the id mapping
 * (`nf_blog_migration_mapping`).
 *
 * @phpstan-import-type Warning from MigrationWarning
 * @phpstan-type Run array{id: string, source: string, sourceVersion: string|null, status: string, options: array<string, bool>, result: array<string, mixed>, warnings: list<Warning>, userId: string|null, userName: string|null, startedAt: string, finishedAt: string|null}
 */
class MigrationStorage
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED = 'failed';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, bool> $options
     */
    public function startRun(string $source, ?string $sourceVersion, array $options, ?string $userId): string
    {
        $id = Uuid::randomHex();
        $now = $this->now();

        $this->connection->insert('nf_blog_migration_run', [
            'id' => Uuid::fromHexToBytes($id),
            'source' => $source,
            'source_version' => $sourceVersion,
            'status' => self::STATUS_RUNNING,
            'options' => json_encode($options, \JSON_THROW_ON_ERROR),
            'user_id' => $userId !== null && Uuid::isValid($userId) ? Uuid::fromHexToBytes($userId) : null,
            'started_at' => $now,
            'created_at' => $now,
        ]);

        return $id;
    }

    /**
     * @param array<string, mixed> $result
     * @param list<Warning> $warnings
     */
    public function finishRun(string $runId, string $status, array $result, array $warnings): void
    {
        $now = $this->now();
        $flags = \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_UNICODE;

        $this->connection->update('nf_blog_migration_run', [
            'status' => $status,
            'result' => json_encode($result, $flags),
            'warnings' => json_encode($warnings, $flags),
            'finished_at' => $now,
            'updated_at' => $now,
        ], ['id' => Uuid::fromHexToBytes($runId)]);
    }

    /**
     * @return Run|null
     */
    public function getRun(string $runId): ?array
    {
        $rows = $this->fetchRuns('r.`id` = :id', ['id' => Uuid::fromHexToBytes($runId)], 1);

        return $rows[0] ?? null;
    }

    /**
     * @return Run|null
     */
    public function getLastRun(string $source): ?array
    {
        $rows = $this->fetchRuns('r.`source` = :source', ['source' => $source], 1);

        return $rows[0] ?? null;
    }

    /**
     * Newest runs first.
     *
     * @return list<Run>
     */
    public function getRuns(int $limit = 10): array
    {
        return $this->fetchRuns('1 = 1', [], $limit);
    }

    /**
     * Ids in the source => ids in the blog, only for records that still exist in the blog.
     *
     * @return array<string, string>
     */
    public function getMapping(string $source, string $entity): array
    {
        $table = MigrationEntity::TARGETS[$entity];

        /** @var array<string, string> $mapping */
        $mapping = $this->connection->fetchAllKeyValue(
            sprintf(
                'SELECT m.`source_id`, LOWER(HEX(m.`target_id`))
                 FROM `nf_blog_migration_mapping` m
                 INNER JOIN `%s` t ON t.`id` = m.`target_id`
                 WHERE m.`source` = :source AND m.`entity` = :entity',
                $table
            ),
            ['source' => $source, 'entity' => $entity]
        );

        return array_map('strval', $mapping);
    }

    public function saveMapping(string $source, string $entity, string $sourceId, string $targetId, string $runId): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `nf_blog_migration_mapping` (`id`, `source`, `entity`, `source_id`, `target_id`, `run_id`, `created_at`)
             VALUES (:id, :source, :entity, :sourceId, :targetId, :runId, :now)
             ON DUPLICATE KEY UPDATE `target_id` = VALUES(`target_id`), `run_id` = VALUES(`run_id`), `updated_at` = VALUES(`created_at`)',
            [
                'id' => Uuid::randomBytes(),
                'source' => $source,
                'entity' => $entity,
                'sourceId' => $sourceId,
                'targetId' => Uuid::fromHexToBytes($targetId),
                'runId' => Uuid::fromHexToBytes($runId),
                'now' => $this->now(),
            ]
        );
    }

    /**
     * Which of the given ids exist in the blog table of the entity.
     *
     * @param list<string> $ids
     *
     * @return array<string, true>
     */
    public function existingTargetIds(string $entity, array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (string $id) => Uuid::isValid($id)));
        if ($ids === []) {
            return [];
        }

        $found = $this->connection->fetchFirstColumn(
            sprintf('SELECT LOWER(HEX(`id`)) FROM `%s` WHERE `id` IN (:ids)', MigrationEntity::TARGETS[$entity]),
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY]
        );

        return array_fill_keys(array_map('strval', $found), true);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<Run>
     */
    private function fetchRuns(string $where, array $parameters, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf(
                'SELECT LOWER(HEX(r.`id`)) AS id, r.`source`, r.`source_version`, r.`status`, r.`options`, r.`result`,
                        r.`warnings`, LOWER(HEX(r.`user_id`)) AS user_id, r.`started_at`, r.`finished_at`,
                        u.`first_name`, u.`last_name`, u.`username`
                 FROM `nf_blog_migration_run` r
                 LEFT JOIN `user` u ON u.`id` = r.`user_id`
                 WHERE %s
                 ORDER BY r.`started_at` DESC
                 LIMIT %d',
                $where,
                max(1, $limit)
            ),
            $parameters
        );

        return array_map(fn (array $row) => $this->hydrateRun($row), $rows);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Run
     */
    private function hydrateRun(array $row): array
    {
        $userName = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
        if ($userName === '') {
            $userName = (string) ($row['username'] ?? '');
        }

        return [
            'id' => (string) $row['id'],
            'source' => (string) $row['source'],
            'sourceVersion' => $row['source_version'] !== null ? (string) $row['source_version'] : null,
            'status' => (string) $row['status'],
            'options' => $this->decode($row['options']),
            'result' => $this->decode($row['result']),
            'warnings' => array_values($this->decode($row['warnings'])),
            'userId' => $row['user_id'] !== null ? (string) $row['user_id'] : null,
            'userName' => $userName !== '' ? $userName : null,
            'startedAt' => $this->toIso((string) $row['started_at']),
            'finishedAt' => $row['finished_at'] !== null ? $this->toIso((string) $row['finished_at']) : null,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $json): array
    {
        if (!\is_string($json) || $json === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return \is_array($decoded) ? $decoded : [];
    }

    private function toIso(string $storageDate): string
    {
        return (new \DateTimeImmutable($storageDate, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
