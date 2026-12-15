<?php declare(strict_types=1);

namespace NaFreilich\Blog\Command;

use NaFreilich\Blog\DataMigration\MigrationService;
use NaFreilich\Blog\DataMigration\MigrationStorage;
use NaFreilich\Blog\DataMigration\MigrationWarning;
use Shopware\Core\Framework\Context;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Command line counterpart of the tab "Migration" in the administration.
 *
 * @phpstan-import-type Warning from MigrationWarning
 */
#[AsCommand(name: 'nf-blog:migrate', description: 'Imports blog content from another blog plugin')]
class MigrateCommand extends Command
{
    public function __construct(private readonly MigrationService $migrationService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('source', InputArgument::OPTIONAL, 'Key of the source, e.g. "netzp_blog6". Without it, the sources are listed')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would be imported')
            ->addOption('with', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Switch an option of the source on, e.g. --with=overwrite')
            ->addOption('without', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Switch an option of the source off, e.g. --without=seoUrls');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sourceKey = $input->getArgument('source');

        if (!\is_string($sourceKey) || $sourceKey === '') {
            $this->listSources($io);

            return self::SUCCESS;
        }

        $context = Context::createCLIContext();
        $analysis = $this->migrationService->analyze($sourceKey, $context);

        if (!$analysis['available']) {
            $io->error(sprintf('Source "%s" was not found in this shop, there is nothing to import.', $sourceKey));

            return self::FAILURE;
        }

        $rows = [];
        foreach ($analysis['entities'] as $entity => $counters) {
            $rows[] = [$entity, $counters['total'], $counters['imported'], $counters['pending']];
        }
        $io->table(['Entity', 'In source', 'Imported', 'New'], $rows);

        if ($input->getOption('dry-run')) {
            $this->printWarnings($io, $analysis['warnings']);
            $io->note('Dry run, nothing was imported.');

            return self::SUCCESS;
        }

        $options = array_fill_keys((array) $input->getOption('with'), true) + array_fill_keys((array) $input->getOption('without'), false);
        $run = $this->migrationService->run($sourceKey, $options, $context);

        $rows = [];
        foreach ($run['result']['entities'] ?? [] as $entity => $counters) {
            $rows[] = [$entity, $counters['imported'], $counters['updated'], $counters['skipped'], $counters['failed']];
        }
        $io->table(['Entity', 'Imported', 'Updated', 'Skipped', 'Failed'], $rows);
        $this->printWarnings($io, $run['warnings']);

        if ($run['status'] === MigrationStorage::STATUS_SUCCESS) {
            $io->success('Import finished.');

            return self::SUCCESS;
        }

        $io->error(sprintf('Import finished with status "%s".', $run['status']));

        return self::FAILURE;
    }

    private function listSources(SymfonyStyle $io): void
    {
        $rows = [];
        foreach ($this->migrationService->getSources() as $source) {
            $lastRun = $source['lastRun'];
            $rows[] = [
                $source['key'],
                $source['name'],
                $source['available'] ? 'yes' . ($source['version'] ? ' (' . $source['version'] . ')' : '') : 'no',
                implode(', ', array_map(
                    static fn (array $option) => $option['name'] . ($option['default'] ? ' [on]' : ' [off]'),
                    $source['options']
                )),
                $lastRun !== null ? $lastRun['startedAt'] . ' ' . $lastRun['status'] : '-',
            ];
        }

        $io->table(['Key', 'Source', 'Available', 'Options', 'Last run'], $rows);
    }

    /**
     * @param list<Warning> $warnings
     */
    private function printWarnings(SymfonyStyle $io, array $warnings): void
    {
        foreach ($warnings as $warning) {
            $subject = $warning['label'] ?? $warning['sourceId'];
            $io->writeln(sprintf(
                ' <%1$s>[%2$s]</%1$s> %3$s%4$s',
                $warning['level'] === MigrationWarning::ERROR ? 'error' : ($warning['level'] === MigrationWarning::WARNING ? 'comment' : 'info'),
                $warning['level'],
                $subject !== null && $subject !== '' ? sprintf('%s "%s": ', $warning['entity'], $subject) : '',
                $warning['message']
            ));
        }

        if ($warnings !== []) {
            $io->newLine();
        }
    }
}
