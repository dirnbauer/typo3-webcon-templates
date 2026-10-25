<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Overview;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconTemplates\Seeding\FalImporter;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * Writes the overview page of OverviewDefinition into the live workspace of
 * the Desiderio site, through DataHandler only (FAL's own API adds the files).
 *
 * Idempotent by comparison, not by bookkeeping: the page is found by its slug
 * below the site root, each element by the marker in rowDescription, each
 * collection item by its position. Only values that differ are written, so a
 * second run changes nothing. The definition is the truth: a value edited in
 * the backend is set back, an element or item it no longer lists is deleted
 * (with its translations, which sitepackage:content:translate then makes again).
 *
 * Passes: 1 creates what is missing (without file references and anchors,
 * which need uids), 2 writes the rest, 3 must find nothing left to do. Then the
 * elements are put into the definition's order with move commands, if needed.
 *
 * @phpstan-import-type FileSpec from OverviewDefinition
 */
final class OverviewSeeder
{
    public const string FILE_FOLDER = 'overview';

    private const int MAX_PASSES = 3;

    private OverviewReport $report;
    private bool $dryRun = false;
    private int $pageUid = 0;
    private int $rootUid = 0;

    /** @var array<string, int> element key => tt_content uid */
    private array $elements = [];

    /** @var array<string, int> slug => page uid */
    private array $pagesBySlug = [];

    private int $newCounter = 0;

    private bool $pageChanged = false;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
        private readonly FalImporter $fal,
        private readonly CacheManager $cacheManager,
    ) {
        $this->report = new OverviewReport();
    }

    public function seed(OverviewDefinition $definition, bool $dryRun, ?int $parentUid = null): OverviewReport
    {
        $this->report = new OverviewReport();
        $this->dryRun = $dryRun;
        $this->pageChanged = false;
        $this->rootUid = $this->siteFinder->getSiteByIdentifier($definition->site)->getRootPageId();
        $this->pagesBySlug = [];
        foreach ($definition->notes() as $note) {
            $this->report->note($note);
        }

        $this->pageUid = $this->upsertPage($definition, $parentUid);
        if ($this->pageUid === 0) {
            // Dry run of a first seed: nothing below the page can be compared.
            $this->report->log(sprintf('create  %d element(s) on the new page', count($definition->content)));
            return $this->report;
        }

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            $before = $this->report->changes();
            $this->elements = $this->seededElements();
            $this->reconcile($definition);
            if ($this->dryRun || $this->report->changes() === $before) {
                break;
            }
            if ($pass === self::MAX_PASSES) {
                $this->report->error('The page did not settle after three passes; a value differs on every write.');
            }
        }
        $this->elements = $this->seededElements();
        $this->order($definition);
        $this->deleteObsolete($definition);

        if (!$this->dryRun && $this->pageChanged) {
            // A new page or a changed (nav) title shows up in every page's menu.
            // Content changes need no flush: DataHandler clears the page's own cache.
            $this->cacheManager->flushCachesInGroup('pages');
        }

        return $this->report;
    }

    public function remove(OverviewDefinition $definition, bool $dryRun): OverviewReport
    {
        $this->report = new OverviewReport();
        $this->rootUid = $this->siteFinder->getSiteByIdentifier($definition->site)->getRootPageId();
        $uid = $this->pageBySlug($definition->page['slug']);
        if ($uid === null) {
            $this->report->log('nothing to remove');
            return $this->report;
        }
        $this->report->deleted++;
        $this->report->log(sprintf('delete  page %d %s (with its content and translations)', $uid, $definition->page['slug']));
        if (!$dryRun) {
            $this->process([], ['pages' => [$uid => ['delete' => 1]]]);
            $this->cacheManager->flushCachesInGroup('pages');
        }

        return $this->report;
    }

    // ----------------------------------------------------------------- page

    private function upsertPage(OverviewDefinition $definition, ?int $parentUid): int
    {
        $page = $definition->page;
        $fields = $this->strings($page['fields']);
        $uid = $this->pageBySlug($page['slug']);
        if ($uid !== null) {
            $changed = $this->diff('pages', $uid, $fields);
            if ($changed !== []) {
                $this->report->updated++;
                $this->report->log(sprintf('update  page %d: %s', $uid, implode(', ', array_keys($changed))));
                $this->pageChanged = true;
                if (!$this->dryRun) {
                    $this->process(['pages' => [$uid => $changed]]);
                }
            }
            return $uid;
        }

        $parent = $parentUid ?? $this->pageBySlug($page['parent']);
        if ($parent === null) {
            throw new \RuntimeException(sprintf('The parent page %s does not exist below site root %d. Seed the Desiderio styleguide first, or pass --parent.', $page['parent'], $this->rootUid), 1792100101);
        }
        $after = $page['after'] !== '' ? $this->pageBySlug($page['after']) : null;
        $position = $after !== null && $this->pid('pages', $after) === $parent ? -$after : $parent;
        $this->report->created++;
        $this->report->log(sprintf('create  page %s below %d%s', $page['slug'], $parent, $position < 0 ? ' after ' . -$position : ''));
        if ($this->dryRun) {
            return 0;
        }
        $this->assertNextPageUidIsFree();
        $id = $this->newId();
        $handler = $this->process(['pages' => [$id => ['pid' => $position, 'doktype' => 1, 'hidden' => 0, 'slug' => $page['slug']] + $fields]]);
        $uid = (int)($handler->substNEWwithIDs[$id] ?? 0);
        $slug = $uid > 0 ? $this->field('pages', $uid, 'slug') : '';
        if ($slug !== $page['slug']) {
            throw new \RuntimeException(sprintf('The new page %d got the slug "%s", not "%s": another page of the site holds it.', $uid, $slug, $page['slug']), 1792100102);
        }
        $this->pagesBySlug[$page['slug']] = $uid;
        $this->pageChanged = true;

        return $uid;
    }

    /**
     * The seeder never sets a uid, so the new page takes the next AUTO_INCREMENT
     * value. If that lies in a range the template reservation guards (it also
     * counts deleted rows), creating the page would block the template seeder:
     * refuse instead (2026-10-25: the first overview page took 7901, a library folder).
     */
    private function assertNextPageUidIsFree(): void
    {
        $connection = $this->connectionPool->getConnectionForTable('pages');
        $next = (int)$this->scalar($connection->createQueryBuilder()->selectLiteral('MAX(uid)')->from('pages')->executeQuery()->fetchOne()) + 1;
        try {
            $autoIncrement = $connection->executeQuery(
                'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                ['pages'],
            )->fetchOne();
            $next = max($next, (int)$this->scalar($autoIncrement));
        } catch (\Throwable) {
            // Not MySQL/MariaDB: MAX(uid) + 1 is the best guess.
        }
        foreach (ReservedBlocks::guardedRanges() as [$from, $to]) {
            if ($next >= $from && $next <= $to) {
                throw new \RuntimeException(sprintf('The next page uid would be %d, inside the range %d-%d that webcon-templates:site:seed reserves. Raise the AUTO_INCREMENT of pages above %d first.', $next, $from, $to, $to), 1792100112);
            }
        }
    }

    // -------------------------------------------------------------- content

    private function reconcile(OverviewDefinition $definition): void
    {
        $previous = null;
        foreach ($definition->content as $element) {
            $key = $element['key'];
            $uid = $this->elements[$key] ?? null;
            $fields = ['CType' => $element['ctype'], 'colPos' => '0', 'rowDescription' => $definition->marker($key)] + $this->strings($element['fields']);
            if ($uid !== null && $this->field('tt_content', $uid, 'CType') !== $element['ctype']) {
                // Another element type has other collections: replace the element
                // (DataHandler deletes its items and translations with it).
                $this->report->deleted++;
                $this->report->log(sprintf('replace tt_content %s (%d): %s → %s', $key, $uid, $this->field('tt_content', $uid, 'CType'), $element['ctype']));
                if (!$this->dryRun) {
                    $this->process([], ['tt_content' => [$uid => ['delete' => 1]]]);
                    unset($this->elements[$key]);
                    $uid = null;
                }
            }
            if ($uid === null) {
                $this->create($element, $fields, $previous, $definition->marker($key));
                // In a dry run the element stays missing; later passes do not run.
            } else {
                $this->update('tt_content', $uid, $fields, $element['files'], $element['collections'], $key);
            }
            $previous = $this->elements[$key] ?? $previous;
        }
    }

    /**
     * @param array{key: string, ctype: string, fields: array<string, string|int>, files: array<string, list<FileSpec>>, collections: array<string, list<array<string, mixed>>>} $element
     * @param array<string, string> $fields
     */
    private function create(array $element, array $fields, ?int $after, string $marker): void
    {
        $this->report->created++;
        $this->report->log(sprintf('create  tt_content %s (%s)', $element['key'], $element['ctype']));
        if ($this->dryRun) {
            return;
        }
        $dataMap = [];
        $id = $this->newId();
        $row = $this->resolvedOrDropped($fields);
        $row['pid'] = $after !== null ? -$after : $this->pageUid;
        $row['sys_language_uid'] = 0;
        $this->planChildren('tt_content', $id, $element['collections'], $dataMap, $row);
        $dataMap['tt_content'][$id] = $row;
        $handler = $this->process($dataMap);
        $uid = (int)($handler->substNEWwithIDs[$id] ?? 0);
        if ($uid <= 0 || $this->field('tt_content', $uid, 'rowDescription') !== $marker) {
            throw new \RuntimeException(sprintf('DataHandler did not create the element %s.', $element['key']), 1792100103);
        }
        $this->elements[$element['key']] = $uid;
    }

    /**
     * New children of a new parent, in one data map (DataHandler links them
     * through the parent's inline field). Their files follow in the next pass.
     *
     * @param array<string, list<array<string, mixed>>> $collections
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, mixed> $parentRow
     */
    private function planChildren(string $table, string $parentId, array $collections, array &$dataMap, array &$parentRow): void
    {
        foreach ($collections as $field => $items) {
            $childTable = $this->foreignTable($table, $field);
            $ids = [];
            foreach ($items as $item) {
                $childId = $this->newId();
                $this->report->created++;
                $row = $this->resolvedOrDropped($this->strings($this->itemFields($item))) + ['pid' => $this->pageUid, 'sys_language_uid' => 0];
                $this->planChildren($childTable, $childId, $this->itemCollections($item), $dataMap, $row);
                $dataMap[$childTable][$childId] = $row;
                $ids[] = $childId;
            }
            $parentRow[$field] = implode(',', $ids);
        }
    }

    /**
     * Brings an existing record, its files and its collections to the definition.
     *
     * @param array<string, string> $fields
     * @param array<string, list<FileSpec>> $files
     * @param array<string, list<array<string, mixed>>> $collections
     */
    private function update(string $table, int $uid, array $fields, array $files, array $collections, string $label): void
    {
        $changed = $this->diff($table, $uid, $this->resolvedOrDropped($fields));
        if ($changed !== []) {
            $this->report->updated++;
            $this->report->log(sprintf('update  %s %s (%d): %s', $table, $label, $uid, implode(', ', array_keys($changed))));
            if (!$this->dryRun) {
                $this->process([$table => [$uid => $changed]]);
            }
        }
        foreach ($files as $field => $specs) {
            $this->files($table, $uid, $field, $specs, $label);
        }
        foreach ($collections as $field => $items) {
            $this->collection($table, $uid, $field, $items, $label);
        }
    }

    /**
     * Items by position: existing ones are updated, missing ones created,
     * surplus ones deleted (their translations go with them).
     *
     * @param list<array<string, mixed>> $items
     */
    private function collection(string $table, int $parentUid, string $field, array $items, string $label): void
    {
        $config = $this->columnConfig($table, $field);
        $childTable = $this->foreignTable($table, $field);
        $existing = $this->children($childTable, $parentUid, $table, $field, $config);
        $ids = [];
        $dataMap = [];
        foreach ($items as $position => $item) {
            $childUid = $existing[$position] ?? null;
            if ($childUid !== null) {
                $ids[] = $childUid;
                continue;
            }
            $childId = $this->newId();
            $this->report->created++;
            $this->report->log(sprintf('create  %s %s/%s/%d', $childTable, $label, $field, $position));
            $row = $this->resolvedOrDropped($this->strings($this->itemFields($item))) + ['pid' => $this->pageUid, 'sys_language_uid' => 0];
            $this->planChildren($childTable, $childId, $this->itemCollections($item), $dataMap, $row);
            $dataMap[$childTable][$childId] = $row;
            $ids[] = $childId;
        }
        $surplus = array_slice($existing, count($items));
        $commandMap = [];
        foreach ($surplus as $childUid) {
            $this->report->deleted++;
            $this->report->log(sprintf('delete  %s %d (%s/%s)', $childTable, $childUid, $label, $field));
            $commandMap[$childTable][$childUid]['delete'] = 1;
        }
        if ($dataMap !== [] || $commandMap !== []) {
            $dataMap[$table][$parentUid][$field] = implode(',', $ids);
            if (!$this->dryRun) {
                $this->process($dataMap, $commandMap);
            }
        }
        // Existing items (and those just created, once they have uids).
        $current = $this->dryRun ? $existing : $this->children($childTable, $parentUid, $table, $field, $config);
        foreach ($items as $position => $item) {
            $childUid = $current[$position] ?? null;
            if ($childUid === null) {
                continue;
            }
            $this->update(
                $childTable,
                $childUid,
                $this->strings($this->itemFields($item)),
                $this->itemFiles($item),
                $this->itemCollections($item),
                sprintf('%s/%s/%d', $label, $field, $position),
            );
        }
    }

    /**
     * Replaces a field's file references when files or texts differ.
     *
     * @param list<FileSpec> $specs
     */
    private function files(string $table, int $uid, string $field, array $specs, string $label): void
    {
        $existing = $this->references($table, $uid, $field);
        $wanted = [];
        foreach ($specs as $spec) {
            $wanted[] = ['spec' => $spec, 'sha1' => $this->fal->sha1($spec['src'])];
        }
        if ($this->sameReferences($wanted, $existing)) {
            return;
        }
        $this->report->references += count($wanted);
        $this->report->log(sprintf('files   %s %s.%s: %d → %d', $table, $label, $field, count($existing), count($wanted)));
        if ($this->dryRun) {
            return;
        }
        $pid = $table === 'pages' ? $uid : $this->pid($table, $uid);
        $dataMap = [];
        $commandMap = [];
        $ids = [];
        foreach ($wanted as $item) {
            $spec = $item['spec'];
            ['file' => $file, 'imported' => $imported] = $this->fal->import($spec['src'], self::FILE_FOLDER, $spec['alternative'], $spec['title']);
            if ($imported) {
                $this->report->filesImported++;
            }
            $id = $this->newId();
            // DataHandler does not fill the parent side of a new reference:
            // uid_foreign, tablenames and fieldname are explicit.
            $reference = ['uid_local' => $file->getUid(), 'uid_foreign' => $uid, 'tablenames' => $table, 'fieldname' => $field, 'pid' => $pid, 'sys_language_uid' => 0];
            foreach (['alternative' => $spec['alternative'], 'title' => $spec['title'], 'description' => $spec['description'], 'autoplay' => $spec['autoplay']] as $column => $value) {
                if ($value !== null) {
                    $reference[$column] = $value;
                }
            }
            $dataMap['sys_file_reference'][$id] = $reference;
            $ids[] = $id;
        }
        $dataMap[$table][$uid][$field] = implode(',', $ids);
        foreach ($existing as $reference) {
            $commandMap['sys_file_reference'][$reference['uid']]['delete'] = 1;
        }
        $this->process($dataMap, $commandMap);
    }

    /**
     * @param list<array{spec: FileSpec, sha1: string}> $wanted
     * @param list<array{uid: int, sha1: string, alternative: string, title: string, description: string, autoplay: int}> $existing
     */
    private function sameReferences(array $wanted, array $existing): bool
    {
        if (count($wanted) !== count($existing)) {
            return false;
        }
        foreach ($wanted as $position => $item) {
            $reference = $existing[$position];
            $spec = $item['spec'];
            if ($reference['sha1'] !== $item['sha1']
                || $reference['alternative'] !== (string)$spec['alternative']
                || $reference['title'] !== (string)$spec['title']
                || $reference['description'] !== (string)$spec['description']
                || ($spec['autoplay'] !== null && $reference['autoplay'] !== $spec['autoplay'])
            ) {
                return false;
            }
        }

        return true;
    }

    // --------------------------------------------------------------- order

    /**
     * Puts the seeded elements into the definition's order (moves only when
     * the order differs).
     */
    private function order(OverviewDefinition $definition): void
    {
        $wanted = array_values(array_filter($definition->keys(), fn(string $key): bool => isset($this->elements[$key])));
        $current = array_values(array_filter(array_keys($this->elements), static fn(string $key): bool => in_array($key, $wanted, true)));
        if ($current === $wanted) {
            return;
        }
        $this->report->moved += count($wanted);
        $this->report->log('order   ' . implode(' ', $wanted));
        if ($this->dryRun) {
            return;
        }
        $previous = null;
        foreach ($wanted as $key) {
            $uid = $this->elements[$key];
            $this->process([], ['tt_content' => [$uid => ['move' => $previous === null ? $this->pageUid : -$previous]]]);
            $previous = $uid;
        }
    }

    private function deleteObsolete(OverviewDefinition $definition): void
    {
        $keys = array_flip($definition->keys());
        $commandMap = [];
        foreach ($this->elements as $key => $uid) {
            if (isset($keys[$key])) {
                continue;
            }
            $this->report->deleted++;
            $this->report->log(sprintf('delete  tt_content %s (%d): no longer in the definition', $key, $uid));
            $commandMap['tt_content'][$uid]['delete'] = 1;
        }
        if ($commandMap !== [] && !$this->dryRun) {
            $this->process([], $commandMap);
        }
    }

    // ---------------------------------------------------------- resolution

    /**
     * Resolves the link placeholders; a field whose anchor target does not
     * exist yet is left out (the next pass writes it).
     *
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private function resolvedOrDropped(array $fields): array
    {
        $result = [];
        foreach ($fields as $name => $value) {
            $resolved = OverviewDefinition::resolve($value, $this->target(...));
            if ($resolved !== null) {
                $result[$name] = $resolved;
            }
        }

        return $result;
    }

    private function target(string $kind, string $argument): ?string
    {
        switch ($kind) {
            case 'anchor':
                $uid = $this->elements[$argument] ?? null;
                return $uid === null ? null : sprintf('t3://page?uid=%d#c%d', $this->pageUid, $uid);
            case 'template':
                $root = ReservedBlocks::rootUid($argument);
                return $root === null ? null : 't3://page?uid=' . $root;
            default:
                $uid = $this->pageBySlug($argument);
                if ($uid === null) {
                    throw new \RuntimeException(sprintf('The link target {{page:%s}} does not exist below site root %d.', $argument, $this->rootUid), 1792100104);
                }
                return 't3://page?uid=' . $uid;
        }
    }

    // --------------------------------------------------------------- reads

    /**
     * Seeded elements of the page, by key, in their current order.
     *
     * @return array<string, int>
     */
    private function seededElements(): array
    {
        $queryBuilder = $this->queryBuilder('tt_content');
        $rows = $queryBuilder
            ->select('uid', 'rowDescription')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($this->pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->like('rowDescription', $queryBuilder->createNamedParameter($queryBuilder->escapeLikeWildcards(OverviewDefinition::MARKER_PREFIX) . '%')),
                ...$this->live($queryBuilder, 'tt_content'),
            )
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $elements = [];
        foreach ($rows as $row) {
            $key = OverviewDefinition::keyFromMarker($this->scalar($row['rowDescription'] ?? ''));
            if ($key !== null && !isset($elements[$key])) {
                $elements[$key] = (int)$this->scalar($row['uid'] ?? 0);
            }
        }

        return $elements;
    }

    /**
     * Uids of a record's collection items, in their order.
     *
     * @param array<string, mixed> $config
     * @return list<int>
     */
    private function children(string $childTable, int $parentUid, string $parentTable, string $field, array $config): array
    {
        $foreignField = is_string($config['foreign_field'] ?? null) ? $config['foreign_field'] : '';
        if ($foreignField === '') {
            throw new \RuntimeException(sprintf('%s.%s is not an inline field with foreign_field.', $parentTable, $field), 1792100105);
        }
        $queryBuilder = $this->queryBuilder($childTable);
        $queryBuilder
            ->select('uid')
            ->from($childTable)
            ->where(
                $queryBuilder->expr()->eq($foreignField, $queryBuilder->createNamedParameter($parentUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                ...$this->live($queryBuilder, $childTable),
            );
        $tableField = is_string($config['foreign_table_field'] ?? null) ? $config['foreign_table_field'] : '';
        if ($tableField !== '') {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($tableField, $queryBuilder->createNamedParameter($parentTable)));
        }
        foreach (is_array($config['foreign_match_fields'] ?? null) ? $config['foreign_match_fields'] : [] as $column => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq((string)$column, $queryBuilder->createNamedParameter($this->scalar($value))));
        }
        $sortBy = is_string($config['foreign_sortby'] ?? null) ? $config['foreign_sortby'] : 'sorting';

        return array_map(
            fn(mixed $uid): int => (int)$this->scalar($uid),
            $queryBuilder->orderBy($sortBy)->addOrderBy('uid')->executeQuery()->fetchFirstColumn(),
        );
    }

    /**
     * @return list<array{uid: int, sha1: string, alternative: string, title: string, description: string, autoplay: int}>
     */
    private function references(string $table, int $uid, string $field): array
    {
        $queryBuilder = $this->queryBuilder('sys_file_reference');
        $rows = $queryBuilder
            ->select('r.uid', 'r.alternative', 'r.title', 'r.description', 'r.autoplay', 'f.sha1')
            ->from('sys_file_reference', 'r')
            ->leftJoin('r', 'sys_file', 'f', $queryBuilder->expr()->eq('f.uid', $queryBuilder->quoteIdentifier('r.uid_local')))
            ->where(
                $queryBuilder->expr()->eq('r.uid_foreign', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('r.tablenames', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('r.fieldname', $queryBuilder->createNamedParameter($field)),
                $queryBuilder->expr()->eq('r.sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                ...$this->live($queryBuilder, 'sys_file_reference', 'r'),
            )
            ->orderBy('r.sorting_foreign')
            ->addOrderBy('r.uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(fn(array $row): array => [
            'uid' => (int)$this->scalar($row['uid'] ?? 0),
            'sha1' => $this->scalar($row['sha1'] ?? ''),
            'alternative' => $this->scalar($row['alternative'] ?? ''),
            'title' => $this->scalar($row['title'] ?? ''),
            'description' => $this->scalar($row['description'] ?? ''),
            'autoplay' => (int)$this->scalar($row['autoplay'] ?? 0),
        ], $rows);
    }

    /**
     * Fields whose stored value differs from the wanted one.
     *
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private function diff(string $table, int $uid, array $fields): array
    {
        $queryBuilder = $this->queryBuilder($table);
        $row = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                ...$this->live($queryBuilder, $table),
            )
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            throw new \RuntimeException(sprintf('%s %d vanished during the run.', $table, $uid), 1792100106);
        }
        $changed = [];
        foreach ($fields as $name => $value) {
            if (!array_key_exists($name, $row)) {
                throw new \RuntimeException(sprintf('%s has no column "%s".', $table, $name), 1792100107);
            }
            if (str_replace("\r\n", "\n", $this->scalar($row[$name])) !== str_replace("\r\n", "\n", $value)) {
                $changed[$name] = $value;
            }
        }

        return $changed;
    }

    private function pageBySlug(string $slug): ?int
    {
        if (isset($this->pagesBySlug[$slug])) {
            return $this->pagesBySlug[$slug];
        }
        $queryBuilder = $this->queryBuilder('pages');
        $candidates = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('slug', $queryBuilder->createNamedParameter($slug)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                ...$this->live($queryBuilder, 'pages'),
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $matches = [];
        foreach ($candidates as $candidate) {
            $uid = (int)$this->scalar($candidate);
            if ($this->isBelowRoot($uid)) {
                $matches[] = $uid;
            }
        }
        if (count($matches) > 1) {
            throw new \RuntimeException(sprintf('Pages %s of the site all have the slug %s.', implode(', ', $matches), $slug), 1792100108);
        }
        if ($matches === []) {
            return null;
        }

        return $this->pagesBySlug[$slug] = $matches[0];
    }

    private function isBelowRoot(int $uid): bool
    {
        $seen = [];
        while ($uid > 0 && !isset($seen[$uid])) {
            if ($uid === $this->rootUid) {
                return true;
            }
            $seen[$uid] = true;
            $uid = $this->pid('pages', $uid);
        }

        return false;
    }

    private function pid(string $table, int $uid): int
    {
        return (int)$this->field($table, $uid, 'pid');
    }

    private function field(string $table, int $uid, string $field): string
    {
        $queryBuilder = $this->queryBuilder($table);
        $value = $queryBuilder
            ->select($field)
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                ...$this->live($queryBuilder, $table),
            )
            ->executeQuery()
            ->fetchOne();

        return $value === false ? '' : $this->scalar($value);
    }

    private function queryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }

    /**
     * Live, not deleted rows; hidden ones count (an editor may have hidden one).
     *
     * @return list<string>
     */
    private function live(QueryBuilder $queryBuilder, string $table, string $alias = ''): array
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        $ctrl = $GLOBALS['TCA'][$table]['ctrl'] ?? [];
        $constraints = [];
        $deleteField = is_array($ctrl) && is_string($ctrl['delete'] ?? null) ? $ctrl['delete'] : '';
        if ($deleteField !== '') {
            $constraints[] = (string)$queryBuilder->expr()->eq($prefix . $deleteField, $queryBuilder->createNamedParameter(0, Connection::PARAM_INT));
        }
        if (is_array($ctrl) && ($ctrl['versioningWS'] ?? false)) {
            $constraints[] = (string)$queryBuilder->expr()->eq($prefix . 't3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT));
        }

        return $constraints;
    }

    // ------------------------------------------------------------- helpers

    /**
     * @return array<string, mixed>
     */
    private function columnConfig(string $table, string $field): array
    {
        $tca = $GLOBALS['TCA'] ?? null;
        $config = is_array($tca) && is_array($tca[$table]['columns'][$field]['config'] ?? null) ? $tca[$table]['columns'][$field]['config'] : null;
        if ($config === null) {
            throw new \RuntimeException(sprintf('%s.%s is not in the TCA.', $table, $field), 1792100109);
        }
        $result = [];
        foreach ($config as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }

    private function foreignTable(string $table, string $field): string
    {
        $foreignTable = $this->columnConfig($table, $field)['foreign_table'] ?? null;
        if (!is_string($foreignTable) || $foreignTable === '') {
            throw new \RuntimeException(sprintf('%s.%s has no foreign_table.', $table, $field), 1792100110);
        }

        return $foreignTable;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, string|int>
     */
    private function itemFields(array $item): array
    {
        $fields = [];
        foreach (is_array($item['fields'] ?? null) ? $item['fields'] : [] as $name => $value) {
            if (is_string($value) || is_int($value)) {
                $fields[(string)$name] = $value;
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, list<FileSpec>>
     */
    private function itemFiles(array $item): array
    {
        /** @var array<string, list<FileSpec>> $files */
        $files = is_array($item['files'] ?? null) ? $item['files'] : [];

        return $files;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, list<array<string, mixed>>>
     */
    private function itemCollections(array $item): array
    {
        /** @var array<string, list<array<string, mixed>>> $collections */
        $collections = is_array($item['collections'] ?? null) ? $item['collections'] : [];

        return $collections;
    }

    /**
     * @param array<string, string|int> $fields
     * @return array<string, string>
     */
    private function strings(array $fields): array
    {
        return array_map(static fn(string|int $value): string => (string)$value, $fields);
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }

    private function newId(): string
    {
        // No "_" in NEW ids: DataHandler's remap stack reads <table>_<uid> out of them.
        return 'NEW' . substr(hash('sha256', spl_object_id($this) . '|' . (++$this->newCounter) . '|' . microtime()), 0, 24);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $dataMap
     * @param array<string, array<int|string, array<string, mixed>>> $commandMap
     */
    private function process(array $dataMap, array $commandMap = []): DataHandler
    {
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        // A bulk import: no interactive hooks (autogenerated site configs, sudo mode).
        $handler->isImporting = true;
        // Rich text is stored as the definition writes it, so the next run
        // compares equal (the translator writes its HTML the same way).
        $handler->dontProcessTransformations = true;
        $handler->start($dataMap, $commandMap);
        $handler->process_datamap();
        $handler->process_cmdmap();
        if ($handler->errorLog !== []) {
            foreach ($handler->errorLog as $error) {
                $this->report->error(is_scalar($error) ? (string)$error : 'DataHandler error');
            }
            throw new \RuntimeException('DataHandler refused a write: ' . implode(' | ', array_map(static fn(mixed $error): string => is_scalar($error) ? (string)$error : '?', $handler->errorLog)), 1792100111);
        }

        return $handler;
    }
}
