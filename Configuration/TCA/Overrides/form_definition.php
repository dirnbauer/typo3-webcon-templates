<?php

declare(strict_types=1);

defined('TYPO3') or die();

/*
 * Form definitions in sysfolders (Architecture.md §3, owner decision
 * 2026-10-25: database storage, as TYPO3 14.2 recommends; YAML stays the seed
 * source). Core keeps form_definition records at the root level only
 * (rootLevel 1); a template's definitions live in its "Form data" folder
 * (7920-7929) next to the submissions they store, so each site's Form element
 * offers exactly its own forms (Classes/Form/EventListener/TemplateFormGuard.php)
 * and an editor's page mounts decide which template's forms the Forms module
 * shows (core checks the record's page for non-admins).
 *
 * -1 allows both: the Forms module still creates new definitions at the root
 * level (DatabaseStorageAdapter always writes pid 0); the seeder moves its
 * records into the folder with a DataHandler "move" command, which core's
 * persistence guard does not block (it guards create, update and delete).
 */
if (isset($GLOBALS['TCA']['form_definition'])) {
    $GLOBALS['TCA']['form_definition']['ctrl']['rootLevel'] = -1;
}
