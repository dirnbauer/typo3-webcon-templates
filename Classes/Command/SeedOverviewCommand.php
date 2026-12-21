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
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconTemplates\Overview\OverviewDefinition;
use Webconsulting\WebconTemplates\Overview\OverviewReport;
use Webconsulting\WebconTemplates\Overview\OverviewSeeder;

/**
 * Seeds the lab's "Templates" overview page (/templates/) on the Desiderio
 * site from Resources/Private/Data/Overview/overview.json and the screenshots
 * in Resources/Private/Fixtures/Overview/. Lab only: the page is built from
 * Desiderio content elements, which the template sites never use.
 *
 *     ddev typo3 webcon-templates:overview:seed --dry-run -v
 *     ddev typo3 webcon-templates:overview:seed                 # a second run reports 0 changes
 *     ddev typo3 webcon-templates:overview:seed --parent=1068   # first run: below another page
 *     ddev typo3 webcon-templates:overview:seed --remove
 *
 * Runs after desiderio:styleguide:seed (the parent page /desiderio comes from
 * it) and before sitepackage:content:translate (docs/content/seeding.md in the
 * lab). DataHandler only, live workspace; refuses the Production context
 * unless --allow-production. Once the film pipeline has written
 * Fixtures/Overview/film/film.json, the next run adds the film.
 */
#[AsCommand(
    name: 'webcon-templates:overview:seed',
    description: 'Seed the lab\'s Templates overview page (/templates/) on the Desiderio site through DataHandler.',
)]
final class SeedOverviewCommand extends Command
{
    private const string LOCK_ID = 'webcon_templates_overview_seed';

    public function __construct(
        private readonly OverviewSeeder $seeder,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('parent', 'p', InputOption::VALUE_REQUIRED, 'Page uid to create the page below (default: the definition\'s parent slug, /desiderio); an existing page is not moved')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would change; write nothing')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Delete the page with its content and translations')
            ->addOption('allow-production', null, InputOption::VALUE_NONE, 'Run even in the Production application context');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (Environment::getContext()->isProduction() && !$input->getOption('allow-production')) {
            $io->error('Refusing to seed in the Production application context. Pass --allow-production if you mean it.');
            return Command::FAILURE;
        }
        $parentOption = $input->getOption('parent');
        $parent = is_string($parentOption) && $parentOption !== '' ? (int)$parentOption : null;
        if ($parent !== null && $parent <= 0) {
            $io->error('--parent takes a page uid.');
            return Command::INVALID;
        }

        try {
            $definition = OverviewDefinition::load(ExtensionManagementUtility::extPath(OverviewDefinition::EXTENSION_KEY));
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        Bootstrap::initializeBackendAuthentication();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof CommandLineUserAuthentication || !$backendUser->isAdmin()) {
            $io->error('No CLI admin backend user (_cli_) available.');
            return Command::FAILURE;
        }
        // Live rows only: the CLI user starts without a workspace (-99) or in the one stored on _cli_.
        $backendUser->setTemporaryWorkspace(0);
        if ($backendUser->workspace !== 0) {
            $io->error('Could not switch the CLI backend user to the live workspace.');
            return Command::FAILURE;
        }

        $flags = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $locker = $this->lockFactory->createLocker(self::LOCK_ID, $flags);
        try {
            $acquired = $locker->acquire($flags);
        } catch (LockAcquireWouldBlockException) {
            $acquired = false;
        }
        if (!$acquired) {
            $io->error('Another overview seed run is in progress.');
            return Command::FAILURE;
        }

        try {
            $dryRun = (bool)$input->getOption('dry-run');
            $report = $input->getOption('remove')
                ? $this->seeder->remove($definition, $dryRun)
                : $this->seeder->seed($definition, $dryRun, $parent);
        } catch (\RuntimeException $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        } finally {
            $locker->release();
        }

        return $this->render($io, $report, (bool)$input->getOption('dry-run'));
    }

    private function render(SymfonyStyle $io, OverviewReport $report, bool $dryRun): int
    {
        if ($io->isVerbose() || $dryRun) {
            foreach ($report->lines() as $line) {
                $io->writeln('  ' . $line);
            }
        }
        if ($report->notes() !== []) {
            $io->note(array_merge(['Left out until their files exist:'], $report->notes()));
        }
        if ($report->errors() !== []) {
            $io->error($report->errors());
            return Command::FAILURE;
        }
        $io->success(($dryRun ? '[dry run] ' : '') . $report->summary());
        if (!$dryRun && $report->changes() > 0) {
            $io->writeln('Next: sitepackage:content:translate --site=desiderio (de, zh, hu from the translation memories).');
        }

        return Command::SUCCESS;
    }
}
