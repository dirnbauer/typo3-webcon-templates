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
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;
use Webconsulting\WebconTemplates\Seeding\DataHandlerExecutor;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;
use Webconsulting\WebconTemplates\Task\DeleteOldFormSubmissionsTask;

/**
 * Provisions the scheduler task "Delete old form submissions" once:
 *
 *     ddev typo3 webcon-templates:forms:schedule-cleanup [--dry-run]
 *
 * Creates the task group "Privacy & retention" if there is none, then one
 * task (the ten "Form data" folders, 3 months, daily at 03:30, no parallel
 * runs) through DataHandler, so core's scheduler hook builds the execution
 * exactly as the Scheduler module's form would. If a task of this type
 * exists (also a disabled one), nothing is written: change folders, period
 * or timing in the Scheduler module. Recording a schedule does not run it:
 * something must call `scheduler:run` (Documentation/Developer/Architecture.md §3).
 */
#[AsCommand(
    name: 'webcon-templates:forms:schedule-cleanup',
    description: 'Create the "Delete old form submissions" scheduler task (ten Form data folders, 3 months, daily) unless one exists.',
)]
final class ScheduleCleanupTaskCommand extends Command
{
    public const string GROUP = 'Privacy & retention';
    public const string FREQUENCY = '30 3 * * *';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly DataHandlerExecutor $executor,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('pids', null, InputOption::VALUE_REQUIRED, 'Storage folders (page uids), comma-separated', implode(',', ReservedBlocks::formDataUids()))
            ->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Retention period, e.g. "3 months"', RetentionPeriod::default()->describe())
            ->addOption('frequency', null, InputOption::VALUE_REQUIRED, 'Cron expression', self::FREQUENCY)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be created; write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!ExtensionManagementUtility::isLoaded('scheduler') || !$this->tcaSchemaFactory->has('tx_scheduler_task')) {
            $io->warning('EXT:scheduler is not installed; use webcon-templates:forms:cleanup instead.');
            return Command::SUCCESS;
        }
        $pidsOption = $input->getOption('pids');
        $periodOption = $input->getOption('older-than');
        $frequencyOption = $input->getOption('frequency');
        try {
            $pids = StoragePidList::fromString(is_string($pidsOption) ? $pidsOption : '');
            $period = RetentionPeriod::fromString(is_string($periodOption) ? $periodOption : '');
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());
            return Command::INVALID;
        }
        $frequency = is_string($frequencyOption) && trim($frequencyOption) !== '' ? trim($frequencyOption) : self::FREQUENCY;

        $existing = $this->existingTask();
        if ($existing !== null) {
            $io->writeln(sprintf('The task exists already: tx_scheduler_task:%d%s. Nothing changed; edit it in the Scheduler module.', $existing['uid'], $existing['disable'] ? ' (disabled)' : ''));
            return Command::SUCCESS;
        }
        $groupUid = $this->groupUid();
        $description = sprintf('Template sites (webcon_templates): stored form submissions are deleted after %s, as every form\'s privacy note says. Folders %s. Provisioned by webcon-templates:forms:schedule-cleanup.', $period->describe(), $pids->describe());
        $io->writeln(sprintf('%s the task "Delete old form submissions": folders %s, older than %s, cron "%s"%s.', $input->getOption('dry-run') ? 'Would create' : 'Creating', $pids->describe(), $period->describe(), $frequency, $groupUid === null ? sprintf(', in a new group "%s"', self::GROUP) : sprintf(', group %d', $groupUid)));
        if ($input->getOption('dry-run')) {
            return Command::SUCCESS;
        }

        Bootstrap::initializeBackendAuthentication();
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (!$backendUser instanceof CommandLineUserAuthentication || !$backendUser->isAdmin()) {
            $io->error('No CLI admin backend user (_cli_) available.');
            return Command::FAILURE;
        }
        $backendUser->setTemporaryWorkspace(0);
        // core's scheduler hook translates its messages
        $GLOBALS['LANG'] ??= $this->languageServiceFactory->createFromUserPreferences($backendUser);

        if ($groupUid === null) {
            // A pass of its own: core's scheduler hook casts task_group to int, so a NEW id would become 0.
            $groupResult = $this->executor->process(['tx_scheduler_task_group' => ['NEWwebconTemplatesGroup' => [
                'pid' => 0,
                'groupName' => self::GROUP,
                'description' => 'Deletion and anonymisation jobs with a documented retention period.',
            ]]]);
            $groupUid = $groupResult->uidOf('NEWwebconTemplatesGroup');
            if ($groupResult->errors !== [] || $groupUid === null) {
                $io->error(['The task group could not be created.', ...$groupResult->errors]);
                return Command::FAILURE;
            }
        }
        $dataMap = [];
        $dataMap['tx_scheduler_task']['NEWwebconTemplatesCleanup'] = [
            'pid' => 0,
            'tasktype' => DeleteOldFormSubmissionsTask::class,
            'task_group' => $groupUid,
            'description' => $description,
            'disable' => 0,
            'execution_details' => [
                'start' => time(),
                'end' => 0,
                'frequency' => $frequency,
                'runningType' => 2,
                'multiple' => false,
            ],
            DeleteOldFormSubmissionsTask::FIELD_PIDS => $pids->toString(),
            DeleteOldFormSubmissionsTask::FIELD_AMOUNT => $period->amount,
            DeleteOldFormSubmissionsTask::FIELD_UNIT => $period->unit->value,
            DeleteOldFormSubmissionsTask::FIELD_DRY_RUN => 0,
        ];
        $result = $this->executor->process($dataMap);
        $taskUid = $result->uidOf('NEWwebconTemplatesCleanup');
        if ($result->errors !== [] || $taskUid === null) {
            $io->error(['The scheduler did not accept the task.', ...$result->errors]);
            return Command::FAILURE;
        }
        $io->success(sprintf('Created tx_scheduler_task:%d (group "%s"). Run it now with: typo3 scheduler:execute --task=%d', $taskUid, self::GROUP, $taskUid));

        return Command::SUCCESS;
    }

    /**
     * @return array{uid: int, disable: bool}|null
     */
    private function existingTask(): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_scheduler_task');
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('uid', 'disable')
            ->from('tx_scheduler_task')
            ->where(
                $queryBuilder->expr()->eq('tasktype', $queryBuilder->createNamedParameter(DeleteOldFormSubmissionsTask::class)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : ['uid' => (int)$row['uid'], 'disable' => (bool)$row['disable']];
    }

    private function groupUid(): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tx_scheduler_task_group');
        $uid = $queryBuilder
            ->select('uid')
            ->from('tx_scheduler_task_group')
            ->where($queryBuilder->expr()->eq('groupName', $queryBuilder->createNamedParameter(self::GROUP)))
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int)$uid : null;
    }
}
