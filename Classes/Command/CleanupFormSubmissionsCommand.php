<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;
use Webconsulting\WebconTemplates\Form\Retention\SubmissionCleanupService;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * Deletes stored form submissions older than a retention period, the same
 * work as the scheduler task "Delete old form submissions":
 *
 *     ddev typo3 webcon-templates:forms:cleanup --dry-run
 *     ddev typo3 webcon-templates:forms:cleanup --pids=7920,7921 --older-than="3 months"
 *     ddev typo3 webcon-templates:forms:cleanup --older-than=90d
 *
 * Without --pids: the ten "Form data" folders (7920-7929).
 */
#[AsCommand(
    name: 'webcon-templates:forms:cleanup',
    description: 'Delete stored form submissions of the template sites that are older than the retention period (default 3 months).',
)]
final class CleanupFormSubmissionsCommand extends Command
{
    public function __construct(
        private readonly SubmissionCleanupService $cleanupService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('pids', null, InputOption::VALUE_REQUIRED, 'Storage folders (page uids), comma-separated', implode(',', ReservedBlocks::formDataUids()))
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Retention period: "3 months", "90 days", "12 weeks", "1 year", "90d", "P3M"', RetentionPeriod::default()->describe())
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count only: report what would be deleted, delete nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pidsOption = $input->getOption('pids');
        $periodOption = $input->getOption('older-than');
        try {
            $pids = StoragePidList::fromString(is_string($pidsOption) ? $pidsOption : '');
            $period = RetentionPeriod::fromString(is_string($periodOption) ? $periodOption : '');
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());
            return Command::INVALID;
        }

        $result = $this->cleanupService->cleanup($pids, $period, (bool)$input->getOption('dry-run'));
        $io->writeln($result->summary());

        return Command::SUCCESS;
    }
}
