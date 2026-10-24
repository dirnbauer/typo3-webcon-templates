<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Wizard and CType select group for the 18 shared template archetypes
// (ContentBlocks/ContentElements/*, group: webcon_templates). Placed first so
// template sites, which hide everything but their own archetypes and a few core
// types, open the wizard on their own sections. Each theme set renames the
// group in the template's own words (mod.wizards.newContentElement.wizardItems).
ExtensionManagementUtility::addTcaSelectItemGroup(
    'tt_content',
    'CType',
    'webcon_templates',
    'LLL:EXT:webcon_templates/Resources/Private/Language/labels.xlf:contentElementGroup.webcon_templates',
    'before:default',
);
