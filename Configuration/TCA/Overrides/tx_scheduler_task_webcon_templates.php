<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconTemplates\Task\DeleteOldFormSubmissionsTask;

defined('TYPO3') or die();

/*
 * "Delete old form submissions": a native TCA scheduler task type (TYPO3 14,
 * Feature #107526), with its fields as real tx_scheduler_task columns. Only
 * when EXT:scheduler is installed (it is a suggestion, not a dependency).
 * Provisioning: `webcon-templates:forms:schedule-cleanup`.
 */
if (isset($GLOBALS['TCA']['tx_scheduler_task'])) {
    $label = 'LLL:EXT:webcon_templates/Resources/Private/Language/forms.xlf:';

    ExtensionManagementUtility::addTCAcolumns('tx_scheduler_task', [
        DeleteOldFormSubmissionsTask::FIELD_PIDS => [
            'label' => $label . 'task.storagePids',
            'description' => $label . 'task.storagePids.description',
            'config' => [
                'type' => 'input',
                'size' => 50,
                'max' => 1000,
                'eval' => 'trim',
                'required' => true,
                'placeholder' => '7920,7921,7922,7923,7924,7925,7926,7927,7928,7929',
            ],
        ],
        DeleteOldFormSubmissionsTask::FIELD_AMOUNT => [
            'label' => $label . 'task.retentionAmount',
            'config' => [
                'type' => 'number',
                'format' => 'integer',
                'size' => 5,
                'default' => 3,
                'required' => true,
                'range' => [
                    'lower' => 1,
                    'upper' => 3650,
                ],
            ],
        ],
        DeleteOldFormSubmissionsTask::FIELD_UNIT => [
            'label' => $label . 'task.retentionUnit',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $label . 'task.retentionUnit.days', 'value' => 'days'],
                    ['label' => $label . 'task.retentionUnit.weeks', 'value' => 'weeks'],
                    ['label' => $label . 'task.retentionUnit.months', 'value' => 'months'],
                    ['label' => $label . 'task.retentionUnit.years', 'value' => 'years'],
                ],
                'default' => 'months',
                'dbFieldLength' => 10,
            ],
        ],
        DeleteOldFormSubmissionsTask::FIELD_DRY_RUN => [
            'label' => $label . 'task.dryRun',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
    ]);

    $GLOBALS['TCA']['tx_scheduler_task']['palettes']['webconTemplatesRetention'] = [
        'label' => $label . 'task.retention',
        'showitem' => DeleteOldFormSubmissionsTask::FIELD_AMOUNT . ', ' . DeleteOldFormSubmissionsTask::FIELD_UNIT,
    ];

    ExtensionManagementUtility::addRecordType(
        [
            'label' => $label . 'task.title',
            'description' => $label . 'task.description',
            'value' => DeleteOldFormSubmissionsTask::class,
            'icon' => 'mimetypes-x-tx_scheduler_task_group',
            'iconOverlay' => 'content-form',
            'group' => 'webcon_templates',
        ],
        '
            --div--;core.form.tabs:general,
                tasktype,
                task_group,
                description,
                ' . DeleteOldFormSubmissionsTask::FIELD_PIDS . ',
                --palette--;;webconTemplatesRetention,
                ' . DeleteOldFormSubmissionsTask::FIELD_DRY_RUN . ',
            --div--;core.form.tabs:timing,
                --palette--;;execution,
            --div--;core.form.tabs:access,
                disable,
            --div--;core.form.tabs:extended,',
        [],
        '',
        'tx_scheduler_task'
    );
}
