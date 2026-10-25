<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Run;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconTemplates\Seeding\DatabaseRecordState;
use Webconsulting\WebconTemplates\Seeding\DataHandlerExecutor;
use Webconsulting\WebconTemplates\Seeding\Definition\FileDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\IdentityEntry;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedNode;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedOptions;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Exception\ValidationException;
use Webconsulting\WebconTemplates\Seeding\FalImporter;
use Webconsulting\WebconTemplates\Seeding\FormDefinitionSeeder;
use Webconsulting\WebconTemplates\Seeding\IdentityHasher;
use Webconsulting\WebconTemplates\Seeding\IdentityMapStore;
use Webconsulting\WebconTemplates\Seeding\PlaceholderResolver;
use Webconsulting\WebconTemplates\Seeding\ReservationService;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;
use Webconsulting\WebconTemplates\Seeding\SiteFlattener;

/**
 * One seed (or remove) run of one site. Everything goes through DataHandler
 * in the live workspace, in three passes:
 *
 *  1. pages: create (NEW ids, reserved uids via suggestedInsertUids), adopt
 *     placeholders, update; then the template's form definitions
 *     (form_definition records in its Form data folder, FormDefinitionSeeder);
 *  2. records and collection children: create/update, then each parent's
 *     collection list (fixture children in order, editor-added children kept);
 *  3. values whose link placeholder pointed at a record created in pass 1/2,
 *     moves, file references (new sys_file_reference rows with uid_foreign,
 *     tablenames and fieldname set), and deletes of removed keys.
 *
 * Per record the identity map decides: unchanged fixture → nothing; changed
 * fixture and untouched record → update; record differs from what the seeder
 * wrote last (an editor changed it) → skip and report, unless --force.
 */
final class SeedRun
{
    private const string CREATE = 'create';
    private const string ADOPT = 'adopt';
    private const string RESTORE = 'restore';
    private const string UPDATE = 'update';
    private const string CHECK = 'check';
    private const string UNCHANGED = 'unchanged';
    private const string SKIP = 'skip';

    private const string REMOVE_DELETE = 'delete';
    private const string REMOVE_RESET = 'reset';
    private const string REMOVE_KEEP = 'keep';
    private const string REMOVE_COVERED = 'covered';
    private const string REMOVE_GONE = 'gone';

    /** @var array<string, IdentityEntry> */
    private array $entries = [];

    /** @var array<string, SeedNode> */
    private array $nodes = [];

    /** @var array<string, array{action: string, uid: ?int, reason: string}> */
    private array $decisions = [];

    /** @var array<string, string> identity key => final action */
    private array $actions = [];

    /** @var array<string, int> identity key => uid */
    private array $uids = [];

    /** @var array<string, string> identity key => NEW placeholder of the pass that creates it */
    private array $newIds = [];

    /** @var array<string, string> the NEW placeholders of the pass being planned */
    private array $pending = [];

    /** @var array<string, array<string, string>> identity key => column => raw value, written in pass 3 */
    private array $deferred = [];

    /** @var array<string, true> identity keys whose flexform is written in pass 3 */
    private array $deferredFlexforms = [];

    /** @var array<string, true> */
    private array $moves = [];

    /** @var array<string, string> "<table>:<uid>" => identity key, for every entry */
    private array $owners = [];

    /** @var array<string, true> entries whose uid a renamed key took over */
    private array $transferred = [];

    /** @var array<string, IdentityEntry> entries whose key now names a record of another table */
    private array $replaced = [];

    /** @var array<string, string> identity key => removal decision */
    private array $removals = [];

    /** @var array<string, IdentityEntry> entries the site definition no longer has */
    private array $removedEntries = [];

    /** @var array<string, int> */
    private array $siteRoots = [];

    /** @var list<string> */
    private array $tcaErrors = [];

    /** @var array<int, true> page uids whose cache is flushed at the end */
    private array $pageUids = [];

    /** @var array<string, int> form definition name => form_definition uid ({{form:<name>}}) */
    private array $formUids = [];

    private ?int $lastRootLevelPage = null;
    private bool $lastRootLevelPageResolved = false;

    public function __construct(
        private readonly string $slug,
        private readonly int $rootUid,
        private readonly ?SiteDefinition $site,
        private readonly SeedOptions $options,
        private readonly SeedReport $report,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
        private readonly IdentityMapStore $store,
        private readonly DatabaseRecordState $state,
        private readonly FalImporter $fal,
        private readonly DataHandlerExecutor $executor,
        private readonly SiteFlattener $flattener,
        private readonly SiteFinder $siteFinder,
        private readonly ReferenceIndex $referenceIndex,
        private readonly CacheManager $cacheManager,
        private readonly ReservationService $reservation,
        private readonly ?FormDefinitionSeeder $forms = null,
    ) {}

    public function execute(): void
    {
        $this->entries = $this->store->load($this->slug);
        foreach ($this->entries as $key => $entry) {
            $this->owners[$entry->table . ':' . $entry->uid] = $key;
            if ($entry->table === 'pages') {
                $this->pageUids[$entry->uid] = true;
            }
        }
        if ($this->site !== null && !$this->options->remove) {
            $nodes = $this->flattener->flatten($this->site, $this->childTable(...));
            $this->validate($nodes);
            foreach ($nodes as $node) {
                $this->nodes[$node->key] = $node;
            }
        }

        // Decide every node before anything is written, so the edit check sees
        // the records as the editors left them and every existing uid is known
        // to the link placeholders, whatever the order.
        foreach ($this->nodes as $key => $node) {
            $decision = $this->decide($node);
            $this->decisions[$key] = $decision;
            if ($decision['uid'] !== null && in_array($decision['action'], [self::CHECK, self::UPDATE, self::ADOPT, self::RESTORE, self::SKIP], true)) {
                $this->uids[$key] = $decision['uid'];
            }
        }

        $this->pagePass();
        $this->formPass();
        $this->recordPass();
        $this->finalPass();
        $this->finish();
    }

    // ---------------------------------------------------------------------
    // Validation against TCA
    // ---------------------------------------------------------------------

    /**
     * @param list<SeedNode> $nodes
     */
    private function validate(array $nodes): void
    {
        $errors = $this->tcaErrors;
        $sites = [];
        foreach ($nodes as $node) {
            if ($node->table === '' || !$this->tcaSchemaFactory->has($node->table)) {
                $errors[] = sprintf('%s: unknown table "%s"', $node->key, $node->table);
                continue;
            }
            $schema = $this->tcaSchemaFactory->get($node->table);
            foreach (array_keys($node->values) as $column) {
                if (!$schema->hasField($column)) {
                    $errors[] = sprintf('%s: %s has no column "%s"', $node->key, $node->table, $column);
                } elseif ($schema->getField($column)->isType(TableColumnType::FILE, TableColumnType::INLINE)) {
                    $errors[] = sprintf('%s: %s.%s is a file/collection field; use files/collections', $node->key, $node->table, $column);
                }
            }
            foreach (array_keys($node->files) as $field) {
                if (!$schema->hasField($field) || !$schema->getField($field)->isType(TableColumnType::FILE)) {
                    $errors[] = sprintf('%s: %s.%s is not a file field', $node->key, $node->table, $field);
                }
            }
            if ($node->table === 'tt_content') {
                $cType = $node->values['CType'] ?? '';
                if (!is_string($cType) || $cType === '' || !$schema->hasSubSchema($cType)) {
                    $errors[] = sprintf('%s: CType "%s" is not registered', $node->key, is_scalar($cType) ? (string)$cType : '');
                }
            }
            if ($node->flexform !== null && (!$schema->hasField('pi_flexform') || !$schema->getField('pi_flexform')->isType(TableColumnType::FLEX))) {
                $errors[] = sprintf('%s: %s has no pi_flexform field', $node->key, $node->table);
            }
            foreach (PlaceholderResolver::referencesIn([$node->values, $node->flexform ?? [], array_map(static fn (array $list): array => array_map(static fn (FileDefinition $file): string => $file->link ?? '', $list), $node->files)]) as $reference) {
                if ($reference['type'] === PlaceholderResolver::SITE) {
                    $sites[$reference['target']] = $node->key;
                }
                if ($reference['type'] === PlaceholderResolver::FORM && $this->forms !== null && !isset($this->forms->files($this->slug)[$reference['target']])) {
                    $errors[] = sprintf('%s: {{form:%s}} names no Resources/Private/Forms definition of this template', $node->key, $reference['target']);
                }
            }
        }
        foreach ($sites as $identifier => $key) {
            try {
                $this->siteRoots[$identifier] = $this->siteFinder->getSiteByIdentifier($identifier)->getRootPageId();
            } catch (SiteNotFoundException) {
                $errors[] = sprintf('%s: {{site:%s}} names no site', $key, $identifier);
            }
        }
        if ($errors !== []) {
            throw new ValidationException($this->site !== null ? $this->site->source : $this->slug, array_values(array_unique($errors)));
        }
    }

    /**
     * The child table of a collection field, from its TCA (foreign_table).
     */
    private function childTable(string $table, string $field): string
    {
        if (!$this->tcaSchemaFactory->has($table)) {
            return '';
        }
        $schema = $this->tcaSchemaFactory->get($table);
        if (!$schema->hasField($field) || !$schema->getField($field)->isType(TableColumnType::INLINE)) {
            $this->tcaErrors[] = sprintf('%s.%s is not a collection (inline) field', $table, $field);
            return '';
        }
        $foreignTable = $schema->getField($field)->getConfiguration()['foreign_table'] ?? '';
        if (!is_string($foreignTable) || $foreignTable === '') {
            $this->tcaErrors[] = sprintf('%s.%s has no foreign_table', $table, $field);
            return '';
        }

        return $foreignTable;
    }

    // ---------------------------------------------------------------------
    // Decisions
    // ---------------------------------------------------------------------

    /**
     * @return array{action: string, uid: ?int, reason: string}
     */
    private function decide(SeedNode $node): array
    {
        $entry = $this->entries[$node->key] ?? null;
        if ($entry !== null && $entry->table !== $node->table) {
            // The key now names a record of another table: the old record goes, a new one comes.
            $this->replaced[$node->key] = $entry;
            $entry = null;
        }
        if ($entry !== null) {
            $row = $this->state->row($entry->table, $entry->uid);
            if (!$this->state->isLive($entry->table, $row)) {
                if (!$this->options->force) {
                    return $this->decision(self::SKIP, null, sprintf('%s:%d was deleted by someone else (--force re-creates it)', $entry->table, $entry->uid));
                }
                if ($this->state->isDeleted($entry->table, $row)) {
                    return $this->decision(self::RESTORE, $entry->uid);
                }
                $fixed = $node->fixedUid ?? ($entry->table === 'pages' && $this->reservation->isReserved($entry->uid) ? $entry->uid : null);

                return $this->decision(self::CREATE, $fixed);
            }
            if (!$entry->isComplete()) {
                // Created by a run that did not finish: complete it.
                return $this->decision(self::UPDATE, $entry->uid);
            }
            if ($this->state->fingerprint($entry->table, $entry->uid, $entry->columns, $entry->fileColumns) !== $entry->recordHash) {
                return $this->options->force
                    ? $this->decision(self::UPDATE, $entry->uid)
                    : $this->decision(self::SKIP, $entry->uid, sprintf('%s:%d was changed by an editor since it was seeded (--force overwrites it)', $entry->table, $entry->uid));
            }

            return $this->decision(self::CHECK, $entry->uid);
        }

        if ($node->fixedUid === null) {
            return $this->decision(self::CREATE, null);
        }
        $uid = $node->fixedUid;
        $row = $this->state->row('pages', $uid);
        $owner = $this->owners['pages:' . $uid] ?? null;
        if ($owner !== null) {
            // A renamed key: the page stays, the new key takes it over.
            $this->transferred[$owner] = true;
            if ($this->state->isLive('pages', $row)) {
                return $this->decision(self::ADOPT, $uid);
            }

            return $this->decision($this->state->isDeleted('pages', $row) ? self::RESTORE : self::CREATE, $uid);
        }
        if ($row === null) {
            return $this->decision(self::CREATE, $uid);
        }
        if ($this->reservation->isReserved($uid)) {
            if ($this->options->scratch) {
                throw new SeedingException(sprintf('pages:%d is a reserved uid (Architecture.md section 2); give the scratch site a free rootUid.', $uid), 1792000701);
            }

            return $this->decision($this->state->isDeleted('pages', $row) ? self::RESTORE : self::ADOPT, $uid);
        }

        throw new SeedingException(sprintf('pages:%d exists but belongs neither to the reservation nor to the identity map of "%s".', $uid, $this->slug), 1792000702);
    }

    /**
     * @return array{action: string, uid: ?int, reason: string}
     */
    private function decision(string $action, ?int $uid, string $reason = ''): array
    {
        return ['action' => $action, 'uid' => $uid, 'reason' => $reason];
    }

    // ---------------------------------------------------------------------
    // Pass 1 and 2
    // ---------------------------------------------------------------------

    private function pagePass(): void
    {
        $dataMap = [];
        $restoreMap = [];
        $suggested = [];
        foreach ($this->nodes as $node) {
            if ($node->isPage()) {
                $this->plan($node, $dataMap, $restoreMap, $suggested);
            }
        }
        $this->runPass('pages', $dataMap, $restoreMap, $suggested);
    }

    /**
     * The template's form definitions, between the pages (their Form data
     * folder exists now) and the records (Form elements resolve
     * {{form:<name>}} to the definitions' uids). --remove deletes them.
     */
    private function formPass(): void
    {
        if ($this->options->scratch || $this->forms === null) {
            return;
        }
        // Until this site's Form elements point at database records ({{form:<name>}}), its
        // definitions stay the registered YAML files: seeding records then would only list every
        // form twice in the Forms module.
        if (!$this->options->remove && !$this->usesFormRecords()) {
            return;
        }
        try {
            if ($this->options->remove) {
                $this->forms->remove($this->slug, $this->options, $this->report);
            } elseif ($this->site !== null) {
                $this->formUids = $this->forms->seed($this->slug, $this->options, $this->report);
            }
        } catch (SeedingException $exception) {
            $this->report->error('form pass: ' . $exception->getMessage());
            throw $exception;
        }
        if ($this->report->hasErrors()) {
            throw new SeedingException('The form pass reported errors; nothing else was written in this pass.', 1792100402);
        }
    }

    private function usesFormRecords(): bool
    {
        foreach ($this->nodes as $node) {
            foreach (PlaceholderResolver::referencesIn($node->flexform ?? []) as $reference) {
                if ($reference['type'] === PlaceholderResolver::FORM) {
                    return true;
                }
            }
        }

        return false;
    }

    private function recordPass(): void
    {
        $dataMap = [];
        $restoreMap = [];
        $suggested = [];
        foreach ($this->nodes as $node) {
            if (!$node->isPage()) {
                $this->plan($node, $dataMap, $restoreMap, $suggested);
            }
        }
        // Removal decisions need the parents' actions and must be known before
        // the collection lists are built (a kept child stays in its list).
        $this->decideRemovals();
        $this->planCollectionLists($dataMap);
        $this->runPass('records', $dataMap, $restoreMap, $suggested);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, array<int, array<string, mixed>>> $restoreMap
     * @param list<string> $suggested
     */
    private function plan(SeedNode $node, array &$dataMap, array &$restoreMap, array &$suggested): void
    {
        $decision = $this->decisions[$node->key];
        $action = $decision['action'];
        $uid = $decision['uid'];

        if ($action === self::SKIP) {
            $this->skip($node, $decision['reason']);
            return;
        }
        if ($node->kind === SeedNode::CHILD && $node->parentKey !== null && ($this->actions[$node->parentKey] ?? '') === self::SKIP && $action === self::CREATE) {
            $this->skip($node, 'its parent was skipped, so it cannot join the parent\'s collection');
            return;
        }

        if ($action === self::CREATE) {
            $pid = $this->creationPid($node);
            if ($pid === null) {
                $this->skip($node, 'the record it belongs to is missing');
                return;
            }
            [$values, $deferred] = $this->resolveValues($node);
            $row = $values + ['pid' => $pid];
            $flexform = $this->flexformValue($node);
            if ($flexform !== null) {
                $row['pi_flexform'] = $flexform;
            }
            if ($uid !== null) {
                $row['uid'] = $uid;
                $suggested[] = $node->table . ':' . $uid;
            }
            $newId = self::newId($this->slug . '|' . $node->key);
            $dataMap[$node->table][$newId] = $row;
            $this->newIds[$node->key] = $newId;
            $this->pending[$node->key] = $newId;
            $this->deferred[$node->key] = $deferred;
            $this->actions[$node->key] = self::CREATE;
            $this->report->log(sprintf('create  %s %s%s', $node->table, $node->key, $uid !== null ? ' (uid ' . $uid . ')' : ''));
            return;
        }

        if ($uid === null) {
            $this->skip($node, 'no uid');
            return;
        }
        $entry = $this->entries[$node->key] ?? null;
        if ($action === self::CHECK) {
            if ($entry !== null && $this->fixtureHash($node) === $entry->fixtureHash) {
                $this->actions[$node->key] = self::UNCHANGED;
                $this->report->count(SeedReport::UNCHANGED, $node->table);
                return;
            }
            $action = self::UPDATE;
        }
        if ($action === self::RESTORE) {
            $restoreMap[$node->table][$uid]['undelete'] = 1;
        }

        [$values, $deferred] = $this->resolveValues($node);
        $current = $this->state->row($node->table, $uid) ?? [];
        $changes = [];
        foreach ($values as $column => $value) {
            if ($action === self::RESTORE || self::normalise($current[$column] ?? null) !== self::normalise($value)) {
                $changes[$column] = $value;
            }
        }
        // A column the previous run seeded and the site definition no longer sets goes back to its
        // TCA default: the fixture is the truth (a band's photo label dropped from the JSON must
        // not stay on the page). Columns editors set themselves were never seeded and stay.
        foreach (array_diff($entry->columns ?? [], $this->columns($node), ['pid']) as $column) {
            $reset = $this->defaultValue($node->table, $column);
            if (self::normalise($current[$column] ?? null) !== self::normalise($reset)) {
                $changes[$column] = $reset;
            }
        }
        if ($node->flexform !== null && !isset($this->deferredFlexforms[$node->key]) && $this->flexformDiffers($node, $current)) {
            $flexform = $this->flexformValue($node);
            if ($flexform !== null) {
                $changes['pi_flexform'] = $flexform;
            }
        }
        if ($changes !== []) {
            $dataMap[$node->table][$uid] = ($dataMap[$node->table][$uid] ?? []) + $changes;
        }
        $this->deferred[$node->key] = $deferred;
        if ($node->kind !== SeedNode::CHILD && $node->parentKey !== null && ($entry === null || $entry->placement !== $node->placement())) {
            $this->moves[$node->key] = true;
        }
        $this->actions[$node->key] = $action;
        $this->report->log(sprintf('%-7s %s:%d %s%s', $action, $node->table, $uid, $node->key, $changes === [] ? '' : ' (' . implode(', ', array_keys($changes)) . ')'));
    }

    private function skip(SeedNode $node, string $reason): void
    {
        $this->actions[$node->key] = self::SKIP;
        $this->report->count(SeedReport::SKIPPED, $node->table);
        $this->report->skip(sprintf('%s: %s', $node->key, $reason));
    }

    /**
     * Where a new record goes: right after its nearest previous sibling that
     * exists (and still sits where it should), else first in its parent.
     */
    private function creationPid(SeedNode $node): int|string|null
    {
        if ($node->kind === SeedNode::CHILD) {
            $parent = $node->parentKey !== null ? $this->idOf($node->parentKey) : null;

            return $parent === null ? null : $this->idOf($node->pageKey);
        }
        if ($node->parentKey === null) {
            // A site root: append it to the end of the page tree.
            $last = $this->lastRootLevelPage();

            return $last === null ? 0 : '-' . $last;
        }
        $parent = $this->idOf($node->parentKey);
        if ($parent === null) {
            return null;
        }
        $previous = $this->previousSiblingId($node, $parent);

        return $previous === null ? $parent : '-' . $previous;
    }

    private function previousSiblingId(SeedNode $node, int|string $parentId): int|string|null
    {
        $key = $node->previousKey;
        while ($key !== null) {
            $id = $this->idOf($key);
            if (is_string($id)) {
                return $id;
            }
            if (is_int($id)) {
                $row = $this->state->row($node->table, $id);
                if ($row !== null && $this->state->isLive($node->table, $row) && is_int($parentId) && (int)$this->scalar($row['pid'] ?? 0) === $parentId) {
                    return $id;
                }
            }
            $key = isset($this->nodes[$key]) ? $this->nodes[$key]->previousKey : null;
        }

        return null;
    }

    private function idOf(string $key): int|string|null
    {
        return $this->uids[$key] ?? $this->newIds[$key] ?? null;
    }

    private function lastRootLevelPage(): ?int
    {
        if (!$this->lastRootLevelPageResolved) {
            $this->lastRootLevelPage = $this->state->lastRootLevelPageUid();
            $this->lastRootLevelPageResolved = true;
        }

        return $this->lastRootLevelPage;
    }

    /**
     * Each parent's collection list: the fixture children in order, then any
     * child an editor added. Written when it differs from what is stored.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     */
    private function planCollectionLists(array &$dataMap): void
    {
        // Fields that only removed children still occupy.
        $removedFields = [];
        foreach ($this->entries as $key => $entry) {
            if (isset($this->nodes[$key]) || $entry->parentKey === null || !isset($this->nodes[$entry->parentKey]) || $this->nodes[$entry->parentKey]->isPage()) {
                continue;
            }
            $field = explode('/', substr($key, strlen($entry->parentKey) + 1), 2)[0];
            $removedFields[$entry->parentKey][$field] = true;
        }

        foreach ($this->nodes as $key => $node) {
            if ($node->isPage()) {
                continue;
            }
            $fields = $node->collections;
            foreach (array_keys($removedFields[$key] ?? []) as $field) {
                $fields[$field] ??= [];
            }
            if ($fields === []) {
                continue;
            }
            $action = $this->actions[$key] ?? self::SKIP;
            $parentId = $this->idOf($key);
            if ($action === self::SKIP || $parentId === null) {
                continue;
            }
            foreach ($fields as $field => $childKeys) {
                $desired = [];
                foreach ($childKeys as $childKey) {
                    $childId = $this->idOf($childKey);
                    if ($childId !== null) {
                        $desired[] = $childId;
                    }
                }
                $current = is_int($parentId) ? $this->state->childUids($node->table, $parentId, $field) : [];
                $childTable = $this->childTable($node->table, $field);
                $editorAdded = array_values(array_filter($current, function (int $uid) use ($childTable): bool {
                    $owner = $this->owners[$childTable . ':' . $uid] ?? null;

                    return $owner === null || ($this->removals[$owner] ?? '') === self::REMOVE_KEEP;
                }));
                $list = array_merge($desired, $editorAdded);
                $same = array_map(strval(...), $list) === array_map(strval(...), $current);
                if ($same || ($list === [] && $current === [])) {
                    continue;
                }
                $dataMap[$node->table][$parentId][$field] = implode(',', array_map(strval(...), $list));
                $this->report->log(sprintf('list    %s %s.%s = %d child(ren)', $node->table, $key, $field, count($list)));
            }
        }
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, array<int, array<string, mixed>>> $restoreMap
     * @param list<string> $suggested
     */
    private function runPass(string $name, array $dataMap, array $restoreMap, array $suggested): void
    {
        $created = $this->pending;
        $this->pending = [];
        if ($this->options->dryRun) {
            foreach (array_keys($created) as $key) {
                // A dry run creates nothing: the NEW id stands in for the uid.
                $this->report->count(SeedReport::CREATED, $this->nodes[$key]->table);
            }
            return;
        }
        $errors = [];
        if ($restoreMap !== []) {
            $errors = $this->executor->process([], $restoreMap)->errors;
        }
        $result = $this->executor->process($dataMap, [], $suggested);
        $errors = array_merge($errors, $result->errors);
        foreach ($created as $key => $newId) {
            $uid = $result->uidOf($newId);
            unset($this->newIds[$key]);
            if ($uid === null) {
                $this->actions[$key] = self::SKIP;
                $errors[] = sprintf('%s was not created', $key);
                continue;
            }
            $this->uids[$key] = $uid;
            $node = $this->nodes[$key];
            if ($node->isPage()) {
                $this->pageUids[$uid] = true;
            }
            // Provisional entry: a run that stops after this pass must not
            // create the record a second time next time.
            $this->entries[$key] = new IdentityEntry($node->table, $uid, '', '', $this->columns($node), array_keys($node->files), $node->placement(), $node->parentKey);
            $this->owners[$node->table . ':' . $uid] = $key;
        }
        if ($created !== []) {
            $this->store->save($this->slug, $this->rootUid, $this->entries);
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->report->error(sprintf('%s pass: %s', $name, $error));
            }
            throw new SeedingException(sprintf('DataHandler reported %d error(s) in the %s pass; created records are in the identity map, a re-run continues.', count($errors), $name), 1792000703);
        }
    }

    // ---------------------------------------------------------------------
    // Pass 3
    // ---------------------------------------------------------------------

    private function finalPass(): void
    {
        $dataMap = [];
        $commandMap = [];

        foreach ($this->deferred as $key => $fields) {
            $uid = $this->uids[$key] ?? null;
            $node = $this->nodes[$key];
            if ($fields === [] && !isset($this->deferredFlexforms[$key])) {
                continue;
            }
            foreach ($fields as $column => $raw) {
                $resolved = PlaceholderResolver::resolve($raw, $this->lookup(...));
                if ($resolved === null || $uid === null) {
                    if (!$this->options->dryRun) {
                        $this->report->warn(sprintf('%s.%s: a link target was not seeded; the value was left out', $key, $column));
                    }
                    continue;
                }
                $dataMap[$node->table][$uid][$column] = $resolved;
            }
            if (isset($this->deferredFlexforms[$key]) && $uid !== null) {
                $flexform = $this->flexformValue($node, true);
                if ($flexform !== null) {
                    $dataMap[$node->table][$uid]['pi_flexform'] = $flexform;
                }
            }
        }

        foreach (array_keys($this->moves) as $key) {
            $node = $this->nodes[$key];
            $uid = $this->uids[$key] ?? null;
            $target = $uid !== null ? $this->moveTarget($node) : null;
            if ($uid === null || $target === null) {
                continue;
            }
            $commandMap[$node->table][$uid]['move'] = $target;
            $this->report->count(SeedReport::MOVED, $node->table);
            $this->report->log(sprintf('move    %s:%d %s → %d', $node->table, $uid, $key, $target));
        }

        foreach ($this->nodes as $key => $node) {
            $action = $this->actions[$key] ?? self::SKIP;
            $seededFiles = $node->files !== [] || ($this->entries[$key]->fileColumns ?? []) !== [];
            if ($seededFiles && in_array($action, [self::CREATE, self::ADOPT, self::RESTORE, self::UPDATE], true)) {
                $this->planFiles($node, $dataMap, $commandMap);
            }
        }

        $hardDeletes = $this->planRemovals($dataMap, $commandMap);

        if ($this->options->dryRun) {
            return;
        }
        $result = $this->executor->process($dataMap, $commandMap);
        $errors = $result->errors;
        foreach ($hardDeletes as [$table, $uid]) {
            $errors = array_merge($errors, $this->executor->hardDelete($table, $uid));
        }
        foreach ($errors as $error) {
            $this->report->error('final pass: ' . $error);
        }
        if ($errors !== []) {
            throw new SeedingException(sprintf('DataHandler reported %d error(s) in the final pass.', count($errors)), 1792000704);
        }
    }

    private function moveTarget(SeedNode $node): ?int
    {
        $parentKey = $node->kind === SeedNode::RECORD ? $node->pageKey : $node->parentKey;
        $parent = $parentKey !== null ? ($this->uids[$parentKey] ?? null) : null;
        if ($parent === null) {
            return null;
        }
        $previous = $this->previousSiblingId($node, $parent);

        return is_int($previous) ? -$previous : $parent;
    }

    /**
     * Replaces the file references of each field whose files or texts differ
     * from the fixture.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, array<int, array<string, mixed>>> $commandMap
     */
    private function planFiles(SeedNode $node, array &$dataMap, array &$commandMap): void
    {
        $uid = $this->uids[$node->key] ?? null;
        $id = $uid ?? ($this->options->dryRun ? ($this->newIds[$node->key] ?? null) : null);
        if ($id === null) {
            return;
        }
        $pid = $node->isPage() ? $uid : (is_int($uid) ? (int)$this->scalar(($this->state->row($node->table, $uid) ?? [])['pid'] ?? 0) : 0);
        // A file field the previous run seeded and the site definition dropped loses its references.
        $fields = $node->files;
        foreach ($this->entries[$node->key]->fileColumns ?? [] as $column) {
            $fields[$column] ??= [];
        }
        foreach ($fields as $field => $files) {
            $wanted = [];
            foreach ($files as $file) {
                $link = $file->link === null ? null : PlaceholderResolver::resolve($file->link, $this->lookup(...));
                $wanted[] = ['file' => $file, 'sha1' => $this->fal->sha1($file->src), 'link' => $link ?? ($file->link === null ? null : '')];
            }
            $existing = is_int($uid) ? $this->state->fileReferences($node->table, $uid, $field) : [];
            if ($this->sameReferences($wanted, $existing)) {
                continue;
            }
            $this->report->log(sprintf('files   %s %s.%s: %d → %d', $node->table, $node->key, $field, count($existing), count($wanted)));
            $this->report->referencesWritten += count($wanted);
            $this->report->referencesDeleted += count($existing);
            if ($this->options->dryRun || !is_int($uid)) {
                continue;
            }
            $references = [];
            foreach ($wanted as $position => $item) {
                $file = $item['file'];
                ['file' => $falFile, 'imported' => $imported] = $this->fal->import($file->src, $this->slug, $file->alternative, $file->title);
                $imported ? $this->report->filesImported++ : $this->report->filesReused++;
                $referenceId = self::newId($this->slug . '|' . $node->key . '|' . $field . '|' . $position);
                // DataHandler does not fill the parent side of a new file
                // reference: uid_foreign, tablenames and fieldname are explicit.
                $reference = [
                    'uid_local' => $falFile->getUid(),
                    'uid_foreign' => $uid,
                    'tablenames' => $node->table,
                    'fieldname' => $field,
                    'pid' => $pid,
                    'sys_language_uid' => 0,
                ];
                foreach (['alternative' => $file->alternative, 'title' => $file->title, 'description' => $file->description, 'link' => $item['link'], 'crop' => $file->crop] as $column => $value) {
                    if ($value !== null) {
                        $reference[$column] = $value;
                    }
                }
                $dataMap['sys_file_reference'][$referenceId] = $reference;
                $references[] = $referenceId;
            }
            $dataMap[$node->table][$uid][$field] = implode(',', $references);
            foreach ($existing as $reference) {
                $commandMap['sys_file_reference'][$reference['uid']]['delete'] = 1;
            }
        }
    }

    /**
     * @param list<array{file: FileDefinition, sha1: string, link: ?string}> $wanted
     * @param list<array{uid: int, uid_local: int, sha1: string, name: string, alternative: ?string, title: ?string, description: ?string, link: string, crop: string, hidden: int}> $existing
     */
    private function sameReferences(array $wanted, array $existing): bool
    {
        if (count($wanted) !== count($existing)) {
            return false;
        }
        foreach ($wanted as $position => $item) {
            $reference = $existing[$position];
            if ($reference['sha1'] !== $item['sha1']
                || $reference['alternative'] !== $item['file']->alternative
                || $reference['title'] !== $item['file']->title
                || $reference['description'] !== $item['file']->description
                || $reference['link'] !== ($item['link'] ?? '')
                || $reference['hidden'] !== 0
                || ($item['file']->crop !== null && !self::sameCrop($reference['crop'], $item['file']->crop))
            ) {
                return false;
            }
        }

        return true;
    }

    /** Crop variants compared as data (the stored JSON may differ in whitespace and number format). */
    private static function sameCrop(string $stored, string $wanted): bool
    {
        try {
            return json_decode($stored, true, 32, JSON_THROW_ON_ERROR) == json_decode($wanted, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
    }

    /**
     * Keys the identity map holds but the site definition no longer has.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, array<int, array<string, mixed>>> $commandMap
     * @return list<array{0: string, 1: int}> hard deletes (purge)
     */
    private function planRemovals(array &$dataMap, array &$commandMap): array
    {
        $hardDeletes = [];
        foreach ($this->removedEntries as $key => $entry) {
            $decision = $this->removals[$key] ?? self::REMOVE_KEEP;
            if ($decision === self::REMOVE_DELETE) {
                // Always through the command map first: DataHandler keeps the
                // reference index right (deleteAction() alone, as a hard delete
                // or in core's cleanup:deletedrecords, leaves sys_refindex rows).
                $commandMap[$entry->table][$entry->uid]['delete'] = 1;
                if ($this->options->purge) {
                    $hardDeletes[] = [$entry->table, $entry->uid];
                    $this->report->count(SeedReport::PURGED, $entry->table);
                } else {
                    $this->report->count(SeedReport::DELETED, $entry->table);
                }
                $this->report->log(sprintf('%-7s %s:%d %s', $this->options->purge ? 'purge' : 'delete', $entry->table, $entry->uid, $key));
            } elseif ($decision === self::REMOVE_RESET) {
                $placeholder = ReservedBlocks::placeholderFor($entry->uid);
                $dataMap['pages'][$entry->uid] = ['hidden' => 1, 'nav_hide' => 1, 'title' => $placeholder['title'] ?? 'Reserved (webcon_templates)'];
                $this->report->count(SeedReport::RESET, 'pages');
                $this->report->log(sprintf('reset   pages:%d %s (back to a hidden placeholder)', $entry->uid, $key));
            } elseif ($decision === self::REMOVE_KEEP) {
                $this->report->count(SeedReport::SKIPPED, $entry->table);
                $this->report->skip(sprintf('%s: no longer in the site definition, but %s:%d was changed by an editor; kept (--force deletes it)', $key, $entry->table, $entry->uid));
            } elseif ($decision === self::REMOVE_GONE && $this->options->purge) {
                // Already soft-deleted: purge it as well.
                $row = $this->state->row($entry->table, $entry->uid);
                if ($row !== null) {
                    $hardDeletes[] = [$entry->table, $entry->uid];
                    $this->report->count(SeedReport::PURGED, $entry->table);
                }
            }
        }

        return $hardDeletes;
    }

    private function decideRemovals(): void
    {
        $this->removedEntries = [];
        foreach ($this->entries as $key => $entry) {
            if (!isset($this->nodes[$key]) && !isset($this->transferred[$key])) {
                $this->removedEntries[$key] = $entry;
            }
        }
        foreach ($this->replaced as $key => $entry) {
            $this->removedEntries['replaced:' . $key] = $entry;
        }
        foreach (array_keys($this->removedEntries) as $key) {
            $this->removal($key, $this->removedEntries);
        }
    }

    /**
     * @param array<string, IdentityEntry> $removed
     */
    private function removal(string $key, array $removed): string
    {
        if (isset($this->removals[$key])) {
            return $this->removals[$key];
        }
        $entry = $removed[$key];
        $decision = self::REMOVE_DELETE;
        $parentKey = $entry->parentKey;
        if ($parentKey !== null && isset($removed[$parentKey])) {
            $parentDecision = $this->removal($parentKey, $removed);
            if ($parentDecision === self::REMOVE_DELETE || $parentDecision === self::REMOVE_COVERED) {
                // DataHandler takes it along with its parent (page tree, records on the page, collection children).
                return $this->removals[$key] = self::REMOVE_COVERED;
            }
            if ($parentDecision === self::REMOVE_KEEP) {
                return $this->removals[$key] = self::REMOVE_KEEP;
            }
        }
        if ($parentKey !== null && isset($this->nodes[$parentKey]) && ($this->actions[$parentKey] ?? '') === self::SKIP && !$this->nodes[$parentKey]->isPage()) {
            // Its parent was left alone because an editor changed it; so is the child.
            return $this->removals[$key] = self::REMOVE_KEEP;
        }

        $row = $this->state->row($entry->table, $entry->uid);
        if (!$this->state->isLive($entry->table, $row)) {
            $decision = self::REMOVE_GONE;
        } elseif ($entry->table === 'pages' && !$this->options->scratch && $this->reservation->isReserved($entry->uid)) {
            $decision = self::REMOVE_RESET;
        } elseif (!$this->options->force && $entry->isComplete()
            && $this->state->fingerprint($entry->table, $entry->uid, $entry->columns, $entry->fileColumns) !== $entry->recordHash) {
            $decision = self::REMOVE_KEEP;
        }

        return $this->removals[$key] = $decision;
    }

    // ---------------------------------------------------------------------
    // Finish
    // ---------------------------------------------------------------------

    private function finish(): void
    {
        if ($this->options->dryRun) {
            foreach ($this->actions as $key => $action) {
                if (in_array($action, [self::ADOPT, self::RESTORE, self::UPDATE], true)) {
                    $this->report->count($this->reportAction($action), $this->nodes[$key]->table);
                }
            }
            return;
        }

        // Entries of removed records go first; a replaced key gets its new entry below.
        foreach ($this->removals as $key => $decision) {
            if ($decision !== self::REMOVE_KEEP) {
                unset($this->entries[str_starts_with($key, 'replaced:') ? substr($key, strlen('replaced:')) : $key]);
            }
        }
        foreach (array_keys($this->transferred) as $key) {
            if (!isset($this->nodes[$key])) {
                unset($this->entries[$key]);
            }
        }

        $touched = [];
        foreach ($this->nodes as $key => $node) {
            $action = $this->actions[$key] ?? self::SKIP;
            $uid = $this->uids[$key] ?? null;
            if ($uid === null || !in_array($action, [self::CREATE, self::ADOPT, self::RESTORE, self::UPDATE], true)) {
                continue;
            }
            $columns = $this->columns($node);
            $fileColumns = array_keys($node->files);
            sort($fileColumns);
            $this->entries[$key] = new IdentityEntry(
                $node->table,
                $uid,
                $this->fixtureHash($node),
                $this->state->fingerprint($node->table, $uid, $columns, $fileColumns),
                $columns,
                $fileColumns,
                $node->placement(),
                $node->parentKey,
            );
            $touched[] = [$node->table, $uid];
            $this->report->count($this->reportAction($action), $node->table);
            $pageUid = $node->isPage() ? $uid : (int)$this->scalar(($this->state->row($node->table, $uid) ?? [])['pid'] ?? 0);
            if ($pageUid > 0) {
                $this->pageUids[$pageUid] = true;
            }
        }

        if ($this->options->remove && $this->entries === []) {
            $this->store->remove($this->slug);
        } else {
            $this->store->save($this->slug, $this->rootUid, $this->entries);
        }

        foreach ($touched as [$table, $uid]) {
            $this->referenceIndex->updateRefIndexTable($table, $uid);
        }
        foreach ($this->removedEntries as $key => $entry) {
            // Removed records (and the ones DataHandler took along) leave no index rows behind.
            if (($this->removals[$key] ?? self::REMOVE_KEEP) !== self::REMOVE_KEEP) {
                $this->referenceIndex->updateRefIndexTable($entry->table, $entry->uid);
            }
        }
        if ($this->pageUids !== []) {
            $this->cacheManager->flushCachesInGroupByTags('pages', array_map(static fn (int $uid): string => 'pageId_' . $uid, array_keys($this->pageUids)));
        }
        if ($this->options->purge) {
            $this->report->filesPurged = $this->fal->purgeUnreferenced($this->slug);
        }
    }

    private function reportAction(string $action): string
    {
        return match ($action) {
            self::CREATE => SeedReport::CREATED,
            self::ADOPT => SeedReport::ADOPTED,
            self::RESTORE => SeedReport::RESTORED,
            default => SeedReport::UPDATED,
        };
    }

    // ---------------------------------------------------------------------
    // Values, hashes, placeholders
    // ---------------------------------------------------------------------

    /**
     * @return array{0: array<string, string|int|float|bool>, 1: array<string, string>} resolved values, values for pass 3
     */
    private function resolveValues(SeedNode $node): array
    {
        $values = [];
        $deferred = [];
        foreach ($node->values as $column => $value) {
            if (!is_string($value)) {
                $values[$column] = $value;
                continue;
            }
            $resolved = PlaceholderResolver::resolve($value, $this->lookup(...));
            if ($resolved === null) {
                $deferred[$column] = $value;
            } else {
                $values[$column] = $resolved;
            }
        }

        return [$values, $deferred];
    }

    /**
     * The flexform as DataHandler takes it; null (and written in pass 3) when
     * a placeholder in it cannot be resolved yet.
     *
     * @return array{data: array<string, array{lDEF: array<string, array{vDEF: string|int|float|bool}>}>}|null
     */
    private function flexformValue(SeedNode $node, bool $final = false): ?array
    {
        if ($node->flexform === null) {
            return null;
        }
        $data = [];
        foreach ($node->flexform as $sheet => $fields) {
            foreach ($fields as $field => $value) {
                if (is_string($value)) {
                    $resolved = PlaceholderResolver::resolve($value, $this->lookup(...));
                    if ($resolved === null) {
                        if (!$final) {
                            $this->deferredFlexforms[$node->key] = true;
                        }
                        return null;
                    }
                    $value = $resolved;
                }
                $data[$sheet]['lDEF'][$field]['vDEF'] = $value;
            }
        }

        return ['data' => $data];
    }

    /**
     * @param array<string, mixed> $current
     */
    private function flexformDiffers(SeedNode $node, array $current): bool
    {
        $xml = $current['pi_flexform'] ?? '';
        $stored = is_string($xml) && $xml !== '' ? GeneralUtility::xml2array($xml) : [];
        $stored = is_array($stored) ? $stored : [];
        $wanted = $this->flexformValue($node);
        if ($wanted === null) {
            return false;
        }
        foreach ($wanted['data'] as $sheet => $sheetData) {
            foreach ($sheetData['lDEF'] as $field => $value) {
                $storedValue = $stored['data'][$sheet]['lDEF'][$field]['vDEF'] ?? null;
                if (self::normalise($storedValue) !== self::normalise($value['vDEF'])) {
                    return true;
                }
            }
        }

        return false;
    }

    private function lookup(string $type, string $target): ?int
    {
        return match ($type) {
            PlaceholderResolver::PAGE, PlaceholderResolver::PAGEUID => $this->uids[SiteFlattener::pageKey($target)] ?? null,
            PlaceholderResolver::RECORD => $this->uids['rec:' . $target] ?? null,
            PlaceholderResolver::SITE => $this->siteRoots[$target] ?? null,
            PlaceholderResolver::FORM => $this->formUids[$target] ?? null,
            default => null,
        };
    }

    private function fixtureHash(SeedNode $node): string
    {
        $links = array_map(static fn (array $list): array => array_map(static fn (FileDefinition $file): string => $file->link ?? '', $list), $node->files);
        $references = [];
        foreach (PlaceholderResolver::referencesIn([$node->values, $node->flexform ?? [], $links]) as $reference) {
            $references[$reference['type'] . ':' . $reference['target']] = $reference['type'] === PlaceholderResolver::UID
                ? (int)$reference['target']
                : $this->lookup($reference['type'], $reference['target']);
        }
        $files = [];
        foreach ($node->files as $field => $list) {
            $files[$field] = array_map(fn (FileDefinition $file): array => [
                $this->fal->sha1($file->src),
                basename($file->src),
                $file->alternative,
                $file->title,
                $file->description,
                $file->link,
                // Only a set crop takes part, so records without one keep their hash.
                ...($file->crop !== null ? [$file->crop] : []),
            ], $list);
        }

        return IdentityHasher::hash([
            'table' => $node->table,
            'values' => $node->values,
            'flexform' => $node->flexform,
            'files' => $files,
            'placement' => $node->placement(),
            'collections' => $node->collections,
            'references' => $references,
        ]);
    }

    /** The value a column falls back to when the site definition stops setting it. */
    private function defaultValue(string $table, string $column): int|float|string
    {
        $schema = $this->tcaSchemaFactory->get($table);
        if (!$schema->hasField($column)) {
            return '';
        }
        $field = $schema->getField($column);
        $default = $field->getDefaultValue();
        if (is_int($default) || is_float($default) || is_string($default)) {
            return $default;
        }

        return $field->isType(TableColumnType::NUMBER, TableColumnType::CHECK, TableColumnType::RADIO, TableColumnType::DATETIME) ? 0 : '';
    }

    /**
     * The columns the record hash covers: the seeded values, the parent page
     * (a moved record counts as changed) and the flexform.
     *
     * @return list<string>
     */
    private function columns(SeedNode $node): array
    {
        $columns = array_keys($node->values);
        $columns[] = 'pid';
        if ($node->flexform !== null) {
            $columns[] = 'pi_flexform';
        }
        $columns = array_values(array_unique($columns));
        sort($columns);

        return $columns;
    }

    /**
     * A NEW placeholder id. No underscore: DataHandler's remap stack reads
     * "<table>_<id>" out of a NEW id that contains one (explode('_') in
     * processRemapStack()), so "NEW_x" children of inline and file fields
     * would never be attached to their parent.
     */
    public static function newId(string $seed): string
    {
        return 'NEW' . substr(sha1($seed), 0, 24);
    }

    /**
     * Compares stored and wanted values the way an editor would: the RTE
     * transformation may change whitespace between tags and lines only.
     */
    public static function normalise(mixed $value): string
    {
        $text = is_scalar($value) ? (string)$value : '';

        return trim((string)preg_replace(['/>\s+</u', '/\s+/u'], ['><', ' '], $text));
    }

    private function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
