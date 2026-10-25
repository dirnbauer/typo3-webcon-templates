<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Task;

use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;
use Webconsulting\WebconTemplates\Form\Model\InvalidStoragePidException;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\RetentionUnit;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;
use Webconsulting\WebconTemplates\Form\Retention\SubmissionCleanupService;

/**
 * Scheduler task "Delete old form submissions" (a native TCA task type, TYPO3
 * 14: Configuration/TCA/Overrides/tx_scheduler_task_webcon_templates.php).
 * Its fields are real tx_scheduler_task columns:
 *
 *   webcon_templates_storage_pids       "7920,7921,…" (whole numbers only)
 *   webcon_templates_retention_amount   3
 *   webcon_templates_retention_unit     days | weeks | months | years
 *   webcon_templates_dry_run            count only
 *
 * The work is SubmissionCleanupService, which `webcon-templates:forms:cleanup`
 * shares. Registered only when EXT:scheduler is installed (the TCA override
 * checks for the table; the class is excluded from DI in Services.yaml).
 */
final class DeleteOldFormSubmissionsTask extends AbstractTask
{
    public const string FIELD_PIDS = 'webcon_templates_storage_pids';
    public const string FIELD_AMOUNT = 'webcon_templates_retention_amount';
    public const string FIELD_UNIT = 'webcon_templates_retention_unit';
    public const string FIELD_DRY_RUN = 'webcon_templates_dry_run';

    private const string LABELS = 'EXT:webcon_templates/Resources/Private/Language/forms.xlf';

    protected string $storagePids = '';
    protected int $retentionAmount = 3;
    protected string $retentionUnit = 'months';
    protected bool $dryRun = false;

    public function execute(): bool
    {
        // The service logs the counts (var/log/typo3_webcon_templates_forms_*.log).
        GeneralUtility::makeInstance(SubmissionCleanupService::class)->cleanup(
            StoragePidList::fromString($this->storagePids),
            $this->period(),
            $this->dryRun,
        );

        return true;
    }

    public function getAdditionalInformation(): string
    {
        try {
            $pids = StoragePidList::fromString($this->storagePids)->describe();
        } catch (InvalidStoragePidException) {
            $pids = $this->storagePids;
        }
        $period = $this->period()->describe();
        $text = $this->getLanguageService()?->translate('task.information', self::LABELS, ['pids' => $pids, 'period' => $period, 'dryRun' => $this->dryRun ? 'yes' : 'no']);

        return $text !== null && (string)$text !== ''
            ? (string)$text
            : sprintf('Folders %s; older than %s%s', $pids, $period, $this->dryRun ? '; count only' : '');
    }

    /**
     * @return array<string, int|string>
     */
    public function getTaskParameters(): array
    {
        return [
            self::FIELD_PIDS => $this->storagePids,
            self::FIELD_AMOUNT => $this->retentionAmount,
            self::FIELD_UNIT => $this->retentionUnit,
            self::FIELD_DRY_RUN => $this->dryRun ? 1 : 0,
        ];
    }

    /**
     * @param array<array-key, mixed> $parameters the task record (native TCA columns)
     */
    public function setTaskParameters(array $parameters): void
    {
        $pids = $parameters[self::FIELD_PIDS] ?? '';
        $this->storagePids = is_scalar($pids) ? trim((string)$pids) : '';
        $amount = $parameters[self::FIELD_AMOUNT] ?? 3;
        $this->retentionAmount = is_numeric($amount) ? (int)$amount : 3;
        $unit = $parameters[self::FIELD_UNIT] ?? 'months';
        $this->retentionUnit = is_string($unit) && RetentionUnit::tryFrom($unit) !== null ? $unit : RetentionUnit::Months->value;
        $this->dryRun = (bool)($parameters[self::FIELD_DRY_RUN] ?? false);
    }

    /**
     * Runs before FormEngine/DataHandler saves the task: the storage folders
     * must be whole numbers, the period at least 1.
     *
     * @param array<array-key, mixed> $parameters
     */
    public function validateTaskParameters(array $parameters): bool
    {
        $valid = true;
        $pids = $parameters[self::FIELD_PIDS] ?? '';
        try {
            StoragePidList::fromString(is_scalar($pids) ? (string)$pids : '');
        } catch (InvalidStoragePidException $exception) {
            $this->error('task.error.storagePids', ['value' => $exception->token], $exception->getMessage());
            $valid = false;
        }
        $amount = $parameters[self::FIELD_AMOUNT] ?? 3;
        $unit = $parameters[self::FIELD_UNIT] ?? 'months';
        try {
            new RetentionPeriod(
                is_numeric($amount) && (int)$amount == $amount ? (int)$amount : 0,
                RetentionUnit::tryFrom(is_string($unit) ? $unit : '') ?? RetentionUnit::Months,
            );
        } catch (\InvalidArgumentException $exception) {
            $this->error('task.error.retention', [], $exception->getMessage());
            $valid = false;
        }

        return $valid;
    }

    private function period(): RetentionPeriod
    {
        return new RetentionPeriod(
            max(1, min(RetentionPeriod::MAX_AMOUNT, $this->retentionAmount)),
            RetentionUnit::tryFrom($this->retentionUnit) ?? RetentionUnit::Months,
        );
    }

    /**
     * @param array<string, string> $arguments
     */
    private function error(string $key, array $arguments, string $fallback): void
    {
        $text = $this->getLanguageService()?->translate($key, self::LABELS, $arguments);
        GeneralUtility::makeInstance(FlashMessageService::class)->getMessageQueueByIdentifier()->addMessage(
            new FlashMessage($text !== null && (string)$text !== '' ? (string)$text : $fallback, '', ContextualFeedbackSeverity::ERROR)
        );
    }
}
