<?php

declare(strict_types=1);

/*
 * One stored form submission of a template site (Architecture.md §3, forms
 * storage decision). Written only by the StoreSubmission finisher
 * (Classes/Form/Finisher/StoreSubmissionFinisher.php) into the template's
 * "Form data" sysfolder (7920-7929); hard-deleted by the "Delete old form
 * submissions" scheduler task / `webcon-templates:forms:cleanup` after the
 * retention period.
 *
 * Read-only in the List module: every column is readOnly, the new-record
 * wizard denies the table (Configuration/page.tsconfig). Editors may still
 * delete a record (an erasure request); the cleanup then purges it for good.
 * No workspace versioning (a visitor's submission is never a draft), no
 * language, no relations (so nothing ends up in sys_refindex). The public
 * snapshot never contains the table (Build/Scripts/lib/public-snapshot.sh in
 * the lab, SNAPSHOT_SENSITIVE_PATTERN).
 */
$label = 'LLL:EXT:webcon_templates/Resources/Private/Language/forms.xlf:';

return [
    'ctrl' => [
        'title' => $label . 'submission',
        'label' => 'form_label',
        'label_alt' => 'name,email',
        'label_alt_force' => true,
        'crdate' => 'crdate',
        'tstamp' => 'tstamp',
        'delete' => 'deleted',
        'default_sortby' => 'crdate DESC',
        'versioningWS' => false,
        'hideAtCopy' => true,
        'typeicon_classes' => [
            'default' => 'content-form',
        ],
    ],
    'columns' => [
        'crdate' => [
            'label' => $label . 'submission.crdate',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
            ],
        ],
        'form_identifier' => [
            'label' => $label . 'submission.form_identifier',
            'config' => [
                'type' => 'input',
                'size' => 30,
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'form_label' => [
            'label' => $label . 'submission.form_label',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'site_identifier' => [
            'label' => $label . 'submission.site_identifier',
            'config' => [
                'type' => 'input',
                'size' => 30,
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'page_uid' => [
            'label' => $label . 'submission.page_uid',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'default' => 0,
                'readOnly' => true,
            ],
        ],
        'name' => [
            'label' => $label . 'submission.name',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'email' => [
            'label' => $label . 'submission.email',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 255,
                'readOnly' => true,
            ],
        ],
        'submitted_values' => [
            'label' => $label . 'submission.submitted_values',
            'description' => $label . 'submission.submitted_values.description',
            'config' => [
                'type' => 'json',
                'readOnly' => true,
            ],
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;core.form.tabs:general,
                    form_label, form_identifier, crdate,
                    --palette--;;sender,
                    --palette--;;origin,
                --div--;' . $label . 'submission.tabs.values,
                    submitted_values,
            ',
        ],
    ],
    'palettes' => [
        'sender' => [
            'showitem' => 'name, email',
        ],
        'origin' => [
            'showitem' => 'site_identifier, page_uid',
        ],
    ],
];
