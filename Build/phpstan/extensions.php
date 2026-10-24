<?php

declare(strict_types=1);

/*
 * PHPStan extensions for phpstan.neon, taken from whichever vendor/ exists.
 *
 * The package has no phpstan/extension-installer (a Composer plugin), and one
 * configuration must work in two places: a standalone checkout (vendor/ or
 * .Build/vendor/) and the lab, where the package is linked into the lab's
 * vendor/ and has none of its own. A neon `includes:` entry cannot be optional;
 * this file returns the includes that exist.
 */
$vendors = [
    dirname(__DIR__, 2) . '/vendor',
    dirname(__DIR__, 2) . '/.Build/vendor',
    dirname(__DIR__, 4) . '/vendor',
];
$extensions = [
    'saschaegerer/phpstan-typo3/extension.neon',
    'phpstan/phpstan-phpunit/extension.neon',
    'phpstan/phpstan-phpunit/rules.neon',
];

$includes = [];
foreach ($vendors as $vendor) {
    if (!is_dir($vendor . '/phpstan/phpstan')) {
        continue;
    }
    foreach ($extensions as $extension) {
        if (is_file($vendor . '/' . $extension)) {
            $includes[] = $vendor . '/' . $extension;
        }
    }
    break;
}

return ['includes' => $includes];
