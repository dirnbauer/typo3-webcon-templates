<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Join Desiderio's element library catalog (the Visual Editor "+" panel), when Desiderio is
// installed: the panel then lists the 18 archetypes with their library_short.xlf blurbs and
// library_keywords.xlf chips, and each template site shows the demo records of its own
// "Element library" folder (elementLibrary.* in the theme set, Architecture.md section 7).
// Without Desiderio nothing reads these keys, and nothing else depends on them.
if (ExtensionManagementUtility::isLoaded('desiderio')) {
    $hosts = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['desiderio']['libraryHostExtensions'] ?? [];
    $hosts = is_array($hosts) ? $hosts : [];
    $hosts[] = 'webcon_templates';
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['desiderio']['libraryHostExtensions'] = array_values(array_unique($hosts));

    // The child tables of the archetypes' collections (webcon_templates_item / _fact), so a
    // Desiderio seeder that ever fills these elements resolves their fields. extPath(), not
    // __DIR__: TYPO3 concatenates every ext_localconf.php into one cached file.
    $paths = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['desiderio']['recordTypePaths'] ?? [];
    $paths = is_array($paths) ? $paths : [];
    $paths[] = ExtensionManagementUtility::extPath('webcon_templates') . 'ContentBlocks/RecordTypes';
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['desiderio']['recordTypePaths'] = array_values(array_unique($paths));
}

// Stored form submissions (Classes/Form): the StoreSubmission finisher and the retention cleanup log
// what they did (uids, folders, counts; never field values) at info level, which core's default
// file writer (warning and up) would drop. var/log/typo3_webcon_templates_forms_<hash>.log.
$GLOBALS['TYPO3_CONF_VARS']['LOG']['Webconsulting']['WebconTemplates']['Form']['writerConfiguration'][\Psr\Log\LogLevel::INFO][\TYPO3\CMS\Core\Log\Writer\FileWriter::class] ??= ['logFileInfix' => 'webcon_templates_forms'];
