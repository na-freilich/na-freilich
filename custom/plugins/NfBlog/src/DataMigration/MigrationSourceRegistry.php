<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration;

use NaFreilich\Blog\DataMigration\Source\MigrationSourceInterface;
use NaFreilich\Blog\Exception\NfBlogException;

/**
 * All services tagged with `nf_blog.migration_source`.
 */
class MigrationSourceRegistry
{
    /**
     * @var array<string, MigrationSourceInterface>
     */
    private array $sources = [];

    /**
     * @param iterable<MigrationSourceInterface> $sources
     */
    public function __construct(iterable $sources)
    {
        foreach ($sources as $source) {
            $this->sources[$source->getKey()] = $source;
        }
    }

    /**
     * @return array<string, MigrationSourceInterface>
     */
    public function all(): array
    {
        return $this->sources;
    }

    public function get(string $key): MigrationSourceInterface
    {
        return $this->sources[$key] ?? throw NfBlogException::migrationSourceNotFound($key);
    }
}
