<?php declare(strict_types=1);

namespace NaFreilich\Blog\DataMigration\Source;

use NaFreilich\Blog\DataMigration\MigrationWarning;
use Shopware\Core\Framework\Context;

/**
 * A place blog content can be imported from, e.g. the tables of another blog plugin.
 *
 * To add a source, implement this interface and tag the service with `nf_blog.migration_source`.
 * The source only reads and converts; writing, the id mapping and the run history are handled
 * by the MigrationService.
 *
 * @phpstan-import-type Warning from MigrationWarning
 */
interface MigrationSourceInterface
{
    /**
     * Technical key, stored with every run and mapping, e.g. "netzp_blog6".
     */
    public function getKey(): string;

    /**
     * Name shown in the administration and on the command line.
     */
    public function getName(): string;

    /**
     * Whether the data of the source can be read in this shop.
     */
    public function isAvailable(): bool;

    public function getVersion(): ?string;

    /**
     * Switches offered before an import: option key => default.
     * The option "overwrite" is always available and must not be listed here.
     *
     * @return array<string, bool>
     */
    public function getOptions(): array;

    /**
     * Ids of all records of one kind, to tell what is already imported.
     *
     * @param string $entity one of the MigrationEntity constants
     *
     * @return list<string>
     */
    public function getSourceIds(string $entity): array;

    /**
     * @param string $entity one of the MigrationEntity constants
     *
     * @return iterable<SourceRecord>
     */
    public function read(string $entity, Context $context): iterable;

    /**
     * Messages about the source as a whole, shown in the analysis.
     *
     * @return list<Warning>
     */
    public function check(): array;

    /**
     * Whether the source moves the existing SEO URLs to the imported posts in finalize().
     * If so, no new SEO URLs are generated while the posts are written.
     *
     * @param array<string, bool> $options
     */
    public function transfersSeoUrls(array $options): bool;

    /**
     * Runs once after the records are written, for everything that is not a record:
     * SEO URLs, custom field sets, settings.
     *
     * @param array<string, bool> $options
     * @param array<string, string> $posts id in the source => id in the blog, for all imported posts (not only of this run)
     *
     * @return list<Warning>
     */
    public function finalize(array $options, array $posts, Context $context): array;
}
