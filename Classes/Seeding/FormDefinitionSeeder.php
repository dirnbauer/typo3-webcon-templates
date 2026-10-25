<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Form\Mvc\Persistence\Exception\PersistenceManagerException;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManagerInterface;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedOptions;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Run\SeedReport;

/**
 * Seeds a template's form definitions as form_definition records (TYPO3 14.2
 * database storage) into its "Form data" folder (7920-7929), from the
 * versioned YAML in Resources/Private/Forms/<Theme>/<name>.form.yaml
 * (Architecture.md §3, owner decision: database storage, as TYPO3 14.2
 * recommends; YAML stays the seed source).
 *
 * Writes go through core's form persistence (FormPersistenceManager →
 * DatabaseStorageAdapter → FormDefinitionRepository → DataHandler with core's
 * one-time persistence grant): core refuses any other DataHandler write to
 * form_definition. Core always creates at the root level; a DataHandler
 * "move" command (not guarded) then puts the record into the folder, which
 * Configuration/TCA/Overrides/form_definition.php allows.
 *
 * Identity map: sys_registry `webcon_templates.seed.forms` / <slug>, per
 * definition name: uid, the fixture hash (the YAML, the folder) and the
 * record hash, read back after writing: pid, label, identifier and the
 * decoded configuration JSON in canonical form (object member order does not
 * count, list order does, option order too: core stores options with an
 * explicit order list). A record whose hash changed since the last run was
 * saved by someone in the Forms module: skipped and reported, unless --force.
 * A record someone deleted is re-created only with --force. Content elements
 * point at a definition with `{{form:<name>}}` (the bare uid, the persistence
 * identifier format of DatabaseStorageAdapter).
 */
final class FormDefinitionSeeder
{
    public const string REGISTRY_NAMESPACE = 'webcon_templates.seed.forms';
    public const string FINISHER = 'StoreSubmission';

    private const string TABLE = 'form_definition';
    private const string FORMS_DIRECTORY = 'Resources/Private/Forms/';
    private const string SUFFIX = '.form.yaml';
    private const int VERSION = 1;

    public function __construct(
        private readonly FormPersistenceManagerInterface $persistenceManager,
        private readonly ConnectionPool $connectionPool,
        private readonly Registry $registry,
        private readonly DataHandlerExecutor $executor,
    ) {}

    /**
     * The definition files of a template: name (file name without
     * ".form.yaml") => absolute path, sorted by name.
     *
     * @return array<string, string>
     */
    public function files(string $slug): array
    {
        $theme = ReservedBlocks::BLOCKS[$slug][0] ?? null;
        if ($theme === null) {
            return [];
        }
        $files = [];
        foreach (glob(ExtensionManagementUtility::extPath('webcon_templates') . self::FORMS_DIRECTORY . $theme . '/*' . self::SUFFIX) ?: [] as $file) {
            $files[basename($file, self::SUFFIX)] = $file;
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * Parsed and checked definitions; throws with every problem at once.
     *
     * @return array<string, array<string, mixed>>
     */
    public function definitions(string $slug): array
    {
        $folder = ReservedBlocks::formDataUid($slug);
        $definitions = [];
        $errors = [];
        foreach ($this->files($slug) as $name => $file) {
            try {
                $definition = Yaml::parseFile($file);
            } catch (ParseException $exception) {
                $errors[] = sprintf('%s: %s', basename($file), $exception->getMessage());
                continue;
            }
            if (!is_array($definition)) {
                $errors[] = sprintf('%s: not a form definition', basename($file));
                continue;
            }
            $definition = array_filter($definition, is_string(...), ARRAY_FILTER_USE_KEY);
            foreach (self::problems($definition, (int)$folder) as $problem) {
                $errors[] = sprintf('%s: %s', basename($file), $problem);
            }
            $definitions[$name] = $definition;
        }
        if ($errors !== []) {
            throw new SeedingException('Invalid form definitions: ' . implode('; ', $errors), 1792100401);
        }

        return $definitions;
    }

    /**
     * What a definition needs to be seeded: an identifier, type Form, and a
     * StoreSubmission finisher whose storagePid is the template's folder.
     *
     * @param array<string, mixed> $definition
     * @return list<string>
     */
    public static function problems(array $definition, int $folder): array
    {
        $problems = [];
        $identifier = $definition['identifier'] ?? null;
        if (!is_string($identifier) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $identifier) !== 1) {
            $problems[] = 'identifier must be a letter followed by letters, digits, "-" or "_"';
        }
        if (($definition['type'] ?? null) !== 'Form') {
            $problems[] = 'type must be Form';
        }
        if (!is_string($definition['label'] ?? null) || $definition['label'] === '') {
            $problems[] = 'label is missing';
        }
        $storagePids = [];
        foreach (is_array($definition['finishers'] ?? null) ? $definition['finishers'] : [] as $finisher) {
            if (is_array($finisher) && ($finisher['identifier'] ?? null) === self::FINISHER) {
                $storagePids[] = $finisher['options']['storagePid'] ?? null;
            }
        }
        if ($storagePids !== [$folder]) {
            $problems[] = sprintf('needs exactly one %s finisher with storagePid: %d (the template\'s Form data folder)', self::FINISHER, $folder);
        }

        return $problems;
    }

    /**
     * Creates, updates or leaves alone the template's form_definition records.
     *
     * @return array<string, int> name => uid of every live record (for {{form:<name>}})
     */
    public function seed(string $slug, SeedOptions $options, SeedReport $report): array
    {
        $folder = ReservedBlocks::formDataUid($slug);
        if ($folder === null) {
            return [];
        }
        if ((int)($GLOBALS['TCA'][self::TABLE]['ctrl']['rootLevel'] ?? 1) === 1) {
            // Fail before writing: core would create the record and refuse to move it into the folder.
            throw new SeedingException('form_definition records cannot live in a page (TCA rootLevel 1): the TCA cache predates Configuration/TCA/Overrides/form_definition.php. Run "typo3 cache:flush" and seed again.', 1792100403);
        }
        $definitions = $this->definitions($slug);
        $entries = $this->load($slug);
        $uids = [];

        foreach ($definitions as $name => $definition) {
            $fixtureHash = IdentityHasher::hash(['v' => self::VERSION, 'definition' => $definition, 'folder' => $folder]);
            $entry = $entries[$name] ?? null;
            $row = $entry !== null ? $this->row($entry['u']) : null;
            $key = 'form:' . $name;

            if ($entry === null) {
                $taken = $this->liveUidByIdentifier((string)$definition['identifier']);
                if ($taken !== null && (int)($this->row($taken)['pid'] ?? 0) !== $folder) {
                    $report->count(SeedReport::SKIPPED, self::TABLE);
                    $report->skip(sprintf('%s: the identifier "%s" belongs to form_definition:%d outside the Form data folder %d; rename one of them', $key, (string)$definition['identifier'], $taken, $folder));
                    continue;
                }
                $uid = $taken === null
                    ? $this->create($key, $definition, $folder, $options, $report)
                    : $this->update($key, $taken, $definition, $folder, $options, $report, SeedReport::ADOPTED);
            } elseif ($row === null || (int)$row['deleted'] === 1) {
                if (!$options->force) {
                    $report->count(SeedReport::SKIPPED, self::TABLE);
                    $report->skip(sprintf('%s: form_definition:%d was deleted in the Forms module (--force re-creates it)', $key, $entry['u']));
                    continue;
                }
                $uid = $this->create($key, $definition, $folder, $options, $report);
            } elseif (self::recordHash($row) !== $entry['r']) {
                if (!$options->force) {
                    $report->count(SeedReport::SKIPPED, self::TABLE);
                    $report->skip(sprintf('%s: form_definition:%d was changed in the Forms module since it was seeded (--force overwrites it)', $key, $entry['u']));
                    $uids[$name] = $entry['u'];
                    continue;
                }
                $uid = $this->update($key, $entry['u'], $definition, $folder, $options, $report);
            } elseif ($entry['f'] === $fixtureHash && (int)$row['pid'] === $folder) {
                $report->count(SeedReport::UNCHANGED, self::TABLE);
                $uids[$name] = $entry['u'];
                continue;
            } else {
                $uid = $this->update($key, $entry['u'], $definition, $folder, $options, $report);
            }

            if ($uid === null) {
                continue;
            }
            $uids[$name] = $uid;
            if (!$options->dryRun) {
                $written = $this->row($uid);
                $entries[$name] = ['u' => $uid, 'f' => $fixtureHash, 'r' => $written === null ? '' : self::recordHash($written)];
                // After every write: an aborted run never creates a definition twice.
                $this->save($slug, $folder, $entries);
            }
        }

        foreach (array_diff_key($entries, $definitions) as $name => $entry) {
            $this->removeEntry($slug, $folder, (string)$name, $entry, $entries, $options, $report);
        }

        return $uids;
    }

    /**
     * --remove: deletes every definition the identity map holds for the site
     * (soft, through core; with --purge for good), except ones an editor
     * changed (unless --force).
     */
    public function remove(string $slug, SeedOptions $options, SeedReport $report): void
    {
        $folder = (int)ReservedBlocks::formDataUid($slug);
        $entries = $this->load($slug);
        foreach ($entries as $name => $entry) {
            $this->removeEntry($slug, $folder, $name, $entry, $entries, $options, $report);
        }
        if (!$options->dryRun && $entries === []) {
            $this->registry->remove(self::REGISTRY_NAMESPACE, $slug);
        }
    }

    /**
     * The hash an editor's save changes: page, label, identifier and the
     * configuration as data (canonical JSON, so MySQL's re-ordering of JSON
     * object members or a different whitespace never counts as a change).
     *
     * @param array<string, mixed> $row
     */
    public static function recordHash(array $row): string
    {
        $configuration = $row['configuration'] ?? '';
        $decoded = is_string($configuration) ? json_decode($configuration, true) : null;

        return IdentityHasher::hash([
            'pid' => is_scalar($row['pid'] ?? null) ? (int)$row['pid'] : 0,
            'label' => is_scalar($row['label'] ?? null) ? (string)$row['label'] : '',
            'identifier' => is_scalar($row['identifier'] ?? null) ? (string)$row['identifier'] : '',
            'configuration' => is_array($decoded) ? $decoded : (is_scalar($configuration) ? (string)$configuration : ''),
        ]);
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function create(string $key, array $definition, int $folder, SeedOptions $options, SeedReport $report): ?int
    {
        $report->log(sprintf('create  form_definition %s (%s) → folder %d', $key, (string)$definition['identifier'], $folder));
        $report->count(SeedReport::CREATED, self::TABLE);
        if ($options->dryRun) {
            return null;
        }
        try {
            $persistenceIdentifier = $this->persistenceManager->getUniquePersistenceIdentifier('database', (string)$definition['identifier'], '0');
            $uid = (int)$this->persistenceManager->save($persistenceIdentifier, $definition, [])->identifier;
        } catch (PersistenceManagerException $exception) {
            $report->error(sprintf('%s: core did not create the definition: %s', $key, $exception->getMessage()));
            return null;
        }
        if ($uid <= 0) {
            $report->error(sprintf('%s: core did not return the uid of the new definition', $key));
            return null;
        }

        if ($this->moveToFolder($key, $uid, $folder, $report)) {
            return $uid;
        }
        // Never leave a half-finished definition at the root level: the next run would find its
        // identifier taken outside the folder.
        try {
            $this->persistenceManager->delete((string)$uid, []);
        } catch (PersistenceManagerException) {
            // purged below either way
        }
        $this->connectionPool->getConnectionForTable(self::TABLE)->delete(self::TABLE, ['uid' => $uid], ['uid' => Connection::PARAM_INT]);

        return null;
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function update(string $key, int $uid, array $definition, int $folder, SeedOptions $options, SeedReport $report, string $action = SeedReport::UPDATED): ?int
    {
        $report->log(sprintf('%-7s form_definition:%d %s', $action === SeedReport::ADOPTED ? 'adopt' : 'update', $uid, $key));
        $report->count($action, self::TABLE);
        if ($options->dryRun) {
            return $uid;
        }
        try {
            $this->persistenceManager->save((string)$uid, $definition, []);
        } catch (PersistenceManagerException $exception) {
            $report->error(sprintf('%s: core did not save form_definition:%d: %s', $key, $uid, $exception->getMessage()));
            return null;
        }

        return $this->moveToFolder($key, $uid, $folder, $report) ? $uid : null;
    }

    private function moveToFolder(string $key, int $uid, int $folder, SeedReport $report): bool
    {
        $row = $this->row($uid);
        if ($row !== null && (int)$row['pid'] === $folder) {
            return true;
        }
        $result = $this->executor->process([], [self::TABLE => [$uid => ['move' => $folder]]]);
        $moved = $this->row($uid);
        if ($result->errors !== [] || $moved === null || (int)$moved['pid'] !== $folder) {
            $report->error(sprintf('%s: form_definition:%d could not be moved into folder %d: %s', $key, $uid, $folder, implode('; ', $result->errors) ?: 'pid unchanged'));
            return false;
        }

        return true;
    }

    /**
     * @param array{u: int, f: string, r: string} $entry
     * @param array<string, array{u: int, f: string, r: string}> $entries
     */
    private function removeEntry(string $slug, int $folder, string $name, array $entry, array &$entries, SeedOptions $options, SeedReport $report): void
    {
        $key = 'form:' . $name;
        $row = $this->row($entry['u']);
        $live = $row !== null && (int)$row['deleted'] === 0;
        if ($live && !$options->force && self::recordHash($row) !== $entry['r']) {
            $report->count(SeedReport::SKIPPED, self::TABLE);
            $report->skip(sprintf('%s: no longer seeded, but form_definition:%d was changed in the Forms module; kept (--force deletes it)', $key, $entry['u']));
            return;
        }
        if ($live) {
            $report->count($options->purge ? SeedReport::PURGED : SeedReport::DELETED, self::TABLE);
            $report->log(sprintf('%-7s form_definition:%d %s', $options->purge ? 'purge' : 'delete', $entry['u'], $key));
        } elseif ($row !== null && $options->purge) {
            $report->count(SeedReport::PURGED, self::TABLE);
        }
        if ($options->dryRun) {
            return;
        }
        if ($live) {
            try {
                $this->persistenceManager->delete((string)$entry['u'], []);
            } catch (PersistenceManagerException $exception) {
                $report->error(sprintf('%s: core did not delete form_definition:%d: %s', $key, $entry['u'], $exception->getMessage()));
                return;
            }
        }
        if ($options->purge) {
            // Core deletes softly; --purge removes the row as well (no relations, no files).
            $this->connectionPool->getConnectionForTable(self::TABLE)->delete(self::TABLE, ['uid' => $entry['u'], 'deleted' => 1], ['uid' => Connection::PARAM_INT, 'deleted' => Connection::PARAM_INT]);
        }
        unset($entries[$name]);
        $this->save($slug, $folder, $entries);
    }

    /**
     * @return array<string, mixed>|null the row, deleted ones included
     */
    private function row(int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('uid', 'pid', 'deleted', 'label', 'identifier', 'configuration')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $row;
    }

    private function liveUidByIdentifier(string $identifier): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $uid = $queryBuilder
            ->select('uid')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq('identifier', $queryBuilder->createNamedParameter($identifier)))
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int)$uid : null;
    }

    /**
     * @return array<string, array{u: int, f: string, r: string}>
     */
    private function load(string $slug): array
    {
        $value = $this->registry->get(self::REGISTRY_NAMESPACE, $slug);
        $entries = [];
        foreach (is_array($value) && is_array($value['forms'] ?? null) ? $value['forms'] : [] as $name => $entry) {
            if (is_array($entry) && is_int($entry['u'] ?? null) && $entry['u'] > 0) {
                $entries[(string)$name] = [
                    'u' => $entry['u'],
                    'f' => is_string($entry['f'] ?? null) ? $entry['f'] : '',
                    'r' => is_string($entry['r'] ?? null) ? $entry['r'] : '',
                ];
            }
        }

        return $entries;
    }

    /**
     * @param array<string, array{u: int, f: string, r: string}> $entries
     */
    private function save(string $slug, int $folder, array $entries): void
    {
        ksort($entries, SORT_STRING);
        $this->registry->set(self::REGISTRY_NAMESPACE, $slug, ['v' => self::VERSION, 'folder' => $folder, 'seededAt' => time(), 'forms' => $entries]);
    }
}
