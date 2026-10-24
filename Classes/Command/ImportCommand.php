<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconTemplates\Importer\ImporterException;
use Webconsulting\WebconTemplates\Importer\ImportOptions;
use Webconsulting\WebconTemplates\Importer\ImportReport;
use Webconsulting\WebconTemplates\Importer\ImportRunner;

/**
 * The mini importer (contract §6, step 2): re-runs the filter chain on the
 * frozen snapshot of Build/Templates/<slug>/ and writes fixtures, theme CSS,
 * site JSON, XLIFF units and (with --write-templates) first-draft Fluid into
 * this extension. A development tool: it writes into the package, so it
 * refuses to run in the Production context.
 *
 * Exit codes: 0 ok, 1 errors (nothing written), 2 invalid invocation.
 */
#[AsCommand(
    name: 'webcon-templates:import',
    description: 'Import a harvested template snapshot: strip, scope, assets, links, text, labels, css, fluid (contract §6).'
)]
final class ImportCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'Template slug (Build/Templates/<slug>/), e.g. odera.')
            ->addOption('filter', null, InputOption::VALUE_REQUIRED, 'Comma-separated filters to run (default: all): ' . implode(',', ImportOptions::FILTERS) . '.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Report what would change; write nothing.')
            ->addOption('write-templates', null, InputOption::VALUE_NONE, 'Write first-draft Fluid skins/organisms where no file exists yet (never overwrites).')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite generated data files that were edited by hand since the last import.')
            ->addOption('propose-assets', null, InputOption::VALUE_NONE, 'Write Build/Templates/<slug>/assets.proposed.yaml (stub rows for unlisted snapshot assets; also in a dry run, also without mapping.yaml).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (Environment::getContext()->isProduction()) {
            $io->error('webcon-templates:import writes into the extension package; it does not run in the Production context.');

            return self::FAILURE;
        }
        $slug = $input->getArgument('slug');
        $filter = $input->getOption('filter');
        if (!is_string($slug) || ($filter !== null && !is_string($filter))) {
            return self::INVALID;
        }
        try {
            $options = new ImportOptions(
                slug: $slug,
                filters: ImportOptions::parseFilters($filter),
                dryRun: (bool)$input->getOption('dry-run'),
                writeTemplates: (bool)$input->getOption('write-templates'),
                force: (bool)$input->getOption('force'),
                proposeAssets: (bool)$input->getOption('propose-assets'),
            );
        } catch (ImporterException $exception) {
            $io->error($exception->getMessage());

            return self::INVALID;
        }

        try {
            $report = (new ImportRunner(rtrim(ExtensionManagementUtility::extPath('webcon_templates'), '/')))->run($options);
        } catch (ImporterException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->render($io, $options, $report);

        return $report->hasErrors() ? self::FAILURE : self::SUCCESS;
    }

    private function render(SymfonyStyle $io, ImportOptions $options, ImportReport $report): void
    {
        $io->title(sprintf('webcon-templates:import %s%s [%s]', $options->slug, $options->dryRun ? ' (dry run)' : '', implode(',', $options->filters)));
        foreach ($options->filters as $filter) {
            $lines = [];
            foreach ($report->counts()[$filter] ?? [] as $counter => $value) {
                $lines[] = sprintf('%s: %d', $counter, $value);
            }
            foreach ($report->notes()[$filter] ?? [] as $note) {
                $lines[] = $note;
            }
            $io->section($filter);
            $io->listing($lines !== [] ? $lines : ['(nothing to do)']);
            foreach ($report->warnings()[$filter] ?? [] as $warning) {
                $io->warning($warning);
            }
            foreach ($report->errors()[$filter] ?? [] as $error) {
                $io->error($error);
            }
        }

        $rows = [];
        $actions = [];
        foreach ($report->plan() as $path => $entry) {
            $actions[$entry['action']] = ($actions[$entry['action']] ?? 0) + 1;
            if ($entry['action'] !== 'unchanged' || $io->isVerbose()) {
                $rows[] = [$entry['action'], $entry['filter'], $path, number_format($entry['bytes'] / 1024, 1) . ' KB'];
            }
        }
        $io->section('files');
        if ($rows !== []) {
            $io->table(['action', 'filter', 'path', 'size'], $rows);
        }
        ksort($actions);
        $io->text(implode(', ', array_map(static fn(string $a, int $n): string => $a . ' ' . $n, array_keys($actions), $actions)) ?: 'no files');

        if ($report->hasErrors()) {
            $io->error(sprintf('%d error(s): nothing was written.', array_sum(array_map('count', $report->errors()))));
        } elseif ($options->dryRun) {
            $io->success('Dry run: nothing was written.');
        } else {
            $io->success(sprintf('%d file(s) written.', $report->written()));
        }
    }
}
