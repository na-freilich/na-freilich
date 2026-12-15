<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration\Source;

use NaFreilich\Blog\DataMigration\MigrationWarning;

/**
 * One record of a source, already converted into the write format of the blog.
 *
 * @phpstan-import-type Warning from MigrationWarning
 */
final class SourceRecord
{
    /**
     * @param string $entity one of the MigrationEntity constants
     * @param string $sourceId id of the record in the source, unique per entity
     * @param string $label title or name, shown with warnings
     * @param array<string, mixed> $payload DAL write payload without `id` and without the fields listed in $references / $referenceLists
     * @param string|null $preferredId hex id to use for a new record, e.g. to keep the id of the source
     * @param array<string, array{0: string, 1: string}> $references payload field => [entity, sourceId], resolved to the id in the blog
     * @param array<string, array{0: string, 1: list<string>}> $referenceLists payload field => [entity, sourceIds], resolved to `[['id' => ...], ...]`
     * @param list<Warning> $warnings
     */
    public function __construct(
        public readonly string $entity,
        public readonly string $sourceId,
        public readonly string $label,
        public readonly array $payload,
        public readonly ?string $preferredId = null,
        public readonly array $references = [],
        public readonly array $referenceLists = [],
        public readonly array $warnings = [],
    ) {
    }
}
