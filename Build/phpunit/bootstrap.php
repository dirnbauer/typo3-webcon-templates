<?php

declare(strict_types=1);

/*
 * Unit-test (and PHPStan) bootstrap: a standalone vendor/ or .Build/vendor/,
 * else the lab's vendor/ (packages/webcon_templates is linked into it).
 * Registers the Tests\ namespace, because a linked package's autoload-dev is
 * not part of the root autoloader.
 */
$candidates = [
    // Standalone checkout: the package's own vendor/ (or .Build/vendor/).
    dirname(__DIR__, 2) . '/vendor/autoload.php',
    dirname(__DIR__, 2) . '/.Build/vendor/autoload.php',
    // Lab: packages/webcon_templates is linked into the lab's vendor/.
    dirname(__DIR__, 4) . '/vendor/autoload.php',
];
$loader = null;
foreach ($candidates as $candidate) {
    if (is_file($candidate)) {
        $loader = require $candidate;
        break;
    }
}
if (!$loader instanceof \Composer\Autoload\ClassLoader) {
    fwrite(STDERR, "No vendor/autoload.php found (tried: " . implode(', ', $candidates) . ")\n");
    exit(1);
}
$loader->addPsr4('Webconsulting\\WebconTemplates\\Tests\\', dirname(__DIR__, 2) . '/Tests/');
$loader->addPsr4('Webconsulting\\WebconTemplates\\', dirname(__DIR__, 2) . '/Classes/');
