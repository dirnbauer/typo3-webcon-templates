<?php

declare(strict_types=1);

/*
 * Global Fluid prefix "tpl" (TYPO3 14.1+ file-based registration; the old
 * $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces'] array is
 * deprecated, #108524). Templates, partials, layouts and Content Blocks use
 * {data.header -> tpl:format.accent()} without an xmlns declaration.
 */
return [
    'tpl' => ['Webconsulting\\WebconTemplates\\ViewHelpers'],
];
