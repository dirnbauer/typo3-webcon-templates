<?php

declare(strict_types=1);

/**
 * Apply the additive schema changes of webcon_templates (copied from
 * packages/astryx_typo3/Build/Scripts/apply-schema.php, scoped to this
 * extension).
 *
 * Why this exists rather than `extension:setup`
 * ---------------------------------------------
 * tt_content in this installation carries ~940 columns (Desiderio, Astryx,
 * Innesto, every plugin). InnoDB checks at ALTER time whether a row could
 * exceed half a page (8126 bytes), counting every variable-length column's
 * worst case. The table is far past that line, so MariaDB in strict mode
 * refuses to add ANY column, even an INT; `extension:setup` reports success
 * and silently applies nothing.
 *
 * With ROW_FORMAT=DYNAMIC (which this table uses) the check is conservative:
 * long columns overflow off-page at runtime, so real rows fit. Turning
 * innodb_strict_mode off for this session downgrades the check to a warning.
 * A record that filled hundreds of long text columns at once could still fail
 * to write ("Row size too large"); one content element only fills the few
 * fields its own type shows. The collection spike (contract §5) wrote a fully
 * populated hero row, with nested items, facts and file references, to prove it.
 *
 * Only additive statements ("create_table", "add") are applied, and by
 * default only those for this extension: the tables webcon_templates_* and
 * the tt_content columns webcon_items / webcon_facts. --all applies every
 * additive statement of the installation (what astryx's script does).
 *
 *   ddev exec php packages/webcon_templates/Build/Scripts/apply-schema.php           # dry run
 *   ddev exec php packages/webcon_templates/Build/Scripts/apply-schema.php --apply
 */

use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Schema\SchemaMigrator;
use TYPO3\CMS\Core\Database\Schema\SqlReader;
use TYPO3\CMS\Core\Utility\GeneralUtility;

// Works both in a standalone extension checkout and inside a Composer project.
$directory = __DIR__;
do {
    $autoload = $directory . '/vendor/autoload.php';
    $parent = dirname($directory);
    if (is_file($autoload)) {
        break;
    }
    $directory = $parent;
} while ($directory !== dirname($directory));

if (!is_file($autoload)) {
    throw new \RuntimeException('Composer autoload.php was not found. Run composer install first.');
}
$classLoader = require $autoload;
SystemEnvironmentBuilder::run(0, SystemEnvironmentBuilder::REQUESTTYPE_CLI);
$container = Bootstrap::init($classLoader);

/** Additive only: never "change", which would rewrite existing columns. */
const SAFE_GROUPS = ['create_table', 'add'];
/** Statements of this extension: its own tables and its two tt_content pointers. */
const OWN_PATTERN = '/`?webcon_templates_[a-z_]+`?|`?webcon_(items|facts)`?/';

$arguments = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$apply = in_array('--apply', $arguments, true);
$all = in_array('--all', $arguments, true);

$sqlReader = $container->get(SqlReader::class);
$statements = $sqlReader->getCreateTableStatementArray($sqlReader->getTablesDefinitionString());
$migrator = $container->get(SchemaMigrator::class);

$selected = [];
$counts = [];
foreach ($migrator->getUpdateSuggestions($statements) as $groups) {
    foreach ($groups as $type => $sqlList) {
        $counts[$type] = ($counts[$type] ?? 0) + count($sqlList);
        if (!in_array($type, SAFE_GROUPS, true)) {
            continue;
        }
        foreach ($sqlList as $hash => $sql) {
            if (!$all && preg_match(OWN_PATTERN, (string)$sql) !== 1) {
                continue;
            }
            $selected[$hash] = $sql;
        }
    }
}

echo 'pending in the installation by type: ', json_encode($counts), "\n";
echo ($all ? 'additive statements (all): ' : 'additive statements (webcon_templates): '), count($selected), "\n";

if ($selected === []) {
    echo "Schema is up to date.\n";
    exit(0);
}

if (!$apply) {
    foreach ($selected as $sql) {
        echo '  ', substr((string)$sql, 0, 160), "\n";
    }
    echo "\nRun with --apply to execute.\n";
    exit(0);
}

$connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tt_content');
$strict = $connection->executeQuery('SELECT @@innodb_strict_mode')->fetchOne();
$connection->executeStatement('SET SESSION innodb_strict_mode = OFF');

try {
    $result = $migrator->migrate($statements, $selected);
} finally {
    $connection->executeStatement('SET SESSION innodb_strict_mode = ' . ((int)$strict === 1 ? 'ON' : 'OFF'));
}

$failed = array_filter($result);
foreach (array_slice($failed, 0, 3) as $error) {
    echo 'FAILED: ', substr((string)$error, 0, 180), "\n";
}
printf("applied %d statement(s), %d failed\n", count($selected) - count($failed), count($failed));
exit($failed === [] ? 0 : 1);
