<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedOptions;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Exception\ValidationException;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;
use Webconsulting\WebconTemplates\Seeding\Run\SeedReport;
use Webconsulting\WebconTemplates\Seeding\SiteDefinitionLoader;
use Webconsulting\WebconTemplates\Seeding\SiteSeeder;

/**
 * Seeds the demo website of a template from
 * Resources/Private/Data/Sites/<slug>.json (Architecture.md section 7).
 *
 *     ddev typo3 webcon-templates:site:seed --template=odera --dry-run
 *     ddev typo3 webcon-templates:site:seed --template=odera
 *     ddev typo3 webcon-templates:site:seed --all
 *     ddev typo3 webcon-templates:site:seed --reserve-only
 *     ddev typo3 webcon-templates:site:seed --scratch            (the seeder's own test site)
 *     ddev typo3 webcon-templates:site:seed --scratch --remove --purge --force
 *
 * DataHandler only, live workspace, refuses the Production context unless
 * --allow-production. Two runs never overlap: a second run waits for the
 * first one's lock. A second run in a row changes nothing.
 */
#[AsCommand(
    name: 'webcon-templates:site:seed',
    description: 'Seed (or remove) the demo website of a webcon_templates template through DataHandler.',
)]
final class SeedSiteCommand extends Command
{
    /** Also taken by webcon-templates:files:purge, so a purge never runs while a seed imports files. */
    public const string LOCK_ID = 'webcon_templates_site_seed';

    public function __construct(
        private readonly SiteSeeder $seeder,
        private readonly SiteDefinitionLoader $loader,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('template', 't', InputOption::VALUE_REQUIRED, 'Template slug: ' . implode(', ', ReservedBlocks::slugs()))
            ->addOption('all', null, InputOption::VALUE_NONE, 'Every template that has a site definition')
            ->addOption('scratch', null, InputOption::VALUE_NONE, 'The seeder\'s test site (_scratch.json, core content only); skips the ten-block reservation')
            ->addOption('reserve-only', null, InputOption::VALUE_NONE, 'Only reserve the uid blocks 7000-7099 (hidden placeholder pages)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would change; write nothing')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite records an editor changed, re-create records an editor deleted')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Remove the site\'s seeded records (reserved pages become placeholders again)')
            ->addOption('purge', null, InputOption::VALUE_NONE, 'With --remove: delete for good (hard delete) and drop the site\'s unreferenced files')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Run even in the Production application context');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $templateOption = $input->getOption('template');
        $template = is_string($templateOption) ? trim($templateOption) : '';
        $all = (bool)$input->getOption('all');
        $scratch = (bool)$input->getOption('scratch');
        $reserveOnly = (bool)$input->getOption('reserve-only');
        $options = new SeedOptions(
            dryRun: (bool)$input->getOption('dry-run'),
            force: (bool)$input->getOption('force'),
            scratch: $scratch,
            remove: (bool)$input->getOption('remove'),
            purge: (bool)$input->getOption('purge'),
        );

        $problem = $this->optionProblem($template, $all, $scratch, $reserveOnly, $options);
        if ($problem !== null) {
            $io->error($problem);
            return Command::INVALID;
        }
        if (Environment::getContext()->isProduction() && !$input->getOption('allow-production')) {
            $io->error('Refusing to seed in the Production application context. Pass --allow-production if you mean it.');
            return Command::FAILURE;
        }

        Bootstrap::initializeBackendAuthentication();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof CommandLineUserAuthentication || !$backendUser->isAdmin()) {
            $io->error('No CLI admin backend user (_cli_) available.');
            return Command::FAILURE;
        }
        // Seeders write live rows. The CLI user starts without a workspace (-99)
        // or with the one stored on _cli_; DataHandler would inherit either.
        $backendUser->setTemporaryWorkspace(0);
        if ($backendUser->workspace !== 0) {
            $io->error('Could not switch the CLI backend user to the live workspace.');
            return Command::FAILURE;
        }

        $locker = $this->lockFactory->createLocker(self::LOCK_ID, LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        try {
            $acquired = $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockAcquireWouldBlockException) {
            $acquired = false;
        }
        if (!$acquired) {
            $io->note('Another seed run holds the lock; waiting for it to finish …');
            $locker->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE);
        }

        try {
            return $this->seed($io, $template, $all, $scratch, $reserveOnly, $options);
        } finally {
            $locker->release();
        }
    }

    private function seed(SymfonyStyle $io, string $template, bool $all, bool $scratch, bool $reserveOnly, SeedOptions $options): int
    {
        $foreign = $this->seeder->foreignReservedPages();
        if ($foreign !== []) {
            $io->error(sprintf('The reserved uid range %d-%d holds page(s) that belong neither to the reservation nor to a seeded site. Move or delete them first.', ReservedBlocks::FIRST_UID, ReservedBlocks::LAST_UID));
            $io->listing($foreign);
            return Command::FAILURE;
        }

        try {
            if (!$scratch && !$options->remove) {
                $this->render($io, $this->seeder->reserve($options->dryRun), 'Reserved uid blocks');
            }
        } catch (SeedingException $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }
        if ($reserveOnly) {
            return Command::SUCCESS;
        }

        $slugs = match (true) {
            $scratch => [SiteDefinitionLoader::SCRATCH_SLUG],
            $all => $this->loader->availableSlugs(),
            default => [$template],
        };
        if ($slugs === []) {
            $io->warning('No site definition exists yet (Resources/Private/Data/Sites/<slug>.json).');
            return Command::SUCCESS;
        }

        $failed = false;
        foreach ($slugs as $slug) {
            try {
                $report = $options->remove
                    ? $this->seeder->remove($slug, $options)
                    : $this->seeder->seed($this->loader->load($slug, $scratch), $options);
                $this->render($io, $report, sprintf('%s %s', $options->remove ? 'Removing' : 'Seeding', $slug));
                $failed = $failed || $report->hasErrors();
            } catch (ValidationException $exception) {
                $io->error(sprintf('%s is invalid (%d problem(s)); nothing was written.', $exception->getSource(), count($exception->getErrors())));
                $io->listing($exception->getErrors());
                $failed = true;
            } catch (SeedingException $exception) {
                $io->error(sprintf('%s: %s', $slug, $exception->getMessage()));
                $failed = true;
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function optionProblem(string $template, bool $all, bool $scratch, bool $reserveOnly, SeedOptions $options): ?string
    {
        $targets = (int)($template !== '') + (int)$all + (int)$scratch + (int)$reserveOnly;
        if ($targets !== 1) {
            return 'Pass exactly one of --template=<slug>, --all, --scratch or --reserve-only.';
        }
        if ($template !== '' && ReservedBlocks::rootUid($template) === null) {
            return sprintf('Unknown template "%s". Templates: %s (the test site: --scratch).', $template, implode(', ', ReservedBlocks::slugs()));
        }
        if ($options->purge && !$options->remove) {
            return '--purge only works together with --remove.';
        }
        if ($options->remove && ($all || $reserveOnly)) {
            return '--remove takes one site: --template=<slug> or --scratch.';
        }

        return null;
    }

    private function render(SymfonyStyle $io, SeedReport $report, string $title): void
    {
        $io->section($title . ($report->dryRun ? ' (dry run)' : ''));
        if ($io->isVerbose()) {
            foreach ($report->logLines() as $line) {
                $io->writeln('  ' . $line);
            }
        }
        $rows = [];
        foreach ($report->counts() as $action => $tables) {
            foreach ($tables as $table => $count) {
                $rows[] = [$action, $table, (string)$count];
            }
        }
        if ($rows !== []) {
            $io->table(['action', 'table', 'records'], $rows);
        }
        $files = sprintf(
            'files: %d imported, %d reused%s; file references: %d written, %d deleted',
            $report->filesImported,
            $report->filesReused,
            $report->filesPurged > 0 ? ', ' . $report->filesPurged . ' purged' : '',
            $report->referencesWritten,
            $report->referencesDeleted,
        );
        $io->writeln('  ' . $files);
        if ($report->skipped() !== []) {
            $io->warning(sprintf('%d record(s) skipped:', count($report->skipped())));
            $io->listing($report->skipped());
        }
        foreach ($report->warnings() as $warning) {
            $io->warning($warning);
        }
        foreach ($report->errors() as $error) {
            $io->error($error);
        }
        $changes = $report->changes();
        $io->writeln(sprintf('  <info>%d change(s)%s</info>', $changes, $report->dryRun ? ' planned' : ''));
    }
}
