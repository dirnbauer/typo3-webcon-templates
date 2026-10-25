<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * What the database holds right now, read without any restriction (deleted,
 * hidden and scheduled rows included) so the seeder sees exactly what an
 * editor may have done to its records.
 */
final class DatabaseRecordState
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * The row with this uid, also when it is deleted or hidden; null when there is none.
     *
     * @return array<string, mixed>|null
     */
    public function row(string $table, int $uid): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $queryBuilder = $this->queryBuilder($table);
        $row = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();

        return is_array($row) ? $row : null;
    }

    /**
     * A live (workspace 0), not deleted row.
     *
     * @param array<string, mixed>|null $row
     */
    public function isLive(string $table, ?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        $schema = $this->tcaSchemaFactory->get($table);
        if ($schema->hasCapability(TcaSchemaCapability::SoftDelete)
            && (int)$this->scalar($row[$schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName()] ?? 0) !== 0) {
            return false;
        }

        return !$schema->isWorkspaceAware() || (int)$this->scalar($row['t3ver_wsid'] ?? 0) === 0;
    }

    /**
     * A soft-deleted live row (an editor deleted it; undelete restores it).
     *
     * @param array<string, mixed>|null $row
     */
    public function isDeleted(string $table, ?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        $schema = $this->tcaSchemaFactory->get($table);

        return $schema->hasCapability(TcaSchemaCapability::SoftDelete)
            && (int)$this->scalar($row[$schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName()] ?? 0) !== 0
            && (!$schema->isWorkspaceAware() || (int)$this->scalar($row['t3ver_wsid'] ?? 0) === 0);
    }

    /**
     * The live children of a collection (inline) field, in their stored order.
     *
     * @return list<int>
     */
    public function childUids(string $parentTable, int $parentUid, string $field): array
    {
        $config = $this->tcaSchemaFactory->get($parentTable)->getField($field)->getConfiguration();
        $childTable = $this->text($config['foreign_table'] ?? '');
        $foreignField = $this->text($config['foreign_field'] ?? '');
        if ($childTable === '' || $foreignField === '' || $parentUid <= 0) {
            return [];
        }
        $childSchema = $this->tcaSchemaFactory->get($childTable);
        $queryBuilder = $this->queryBuilder($childTable);
        $queryBuilder
            ->select('uid')
            ->from($childTable)
            ->where($queryBuilder->expr()->eq($foreignField, $queryBuilder->createNamedParameter($parentUid, Connection::PARAM_INT)));
        $foreignTableField = $this->text($config['foreign_table_field'] ?? '');
        if ($foreignTableField !== '') {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($foreignTableField, $queryBuilder->createNamedParameter($parentTable)));
        }
        $matchFields = is_array($config['foreign_match_fields'] ?? null) ? $config['foreign_match_fields'] : [];
        foreach ($matchFields as $matchField => $matchValue) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq((string)$matchField, $queryBuilder->createNamedParameter($this->text($matchValue))));
        }
        $this->liveOnly($queryBuilder, $childTable);
        $sortBy = $this->text($config['foreign_sortby'] ?? '');
        if ($sortBy === '' && $childSchema->hasCapability(TcaSchemaCapability::SortByField)) {
            $sortBy = $childSchema->getCapability(TcaSchemaCapability::SortByField)->getFieldName();
        }
        if ($sortBy !== '') {
            $queryBuilder->orderBy($sortBy);
        }
        $queryBuilder->addOrderBy('uid');

        return array_map(fn (mixed $uid): int => (int)$this->scalar($uid), $queryBuilder->executeQuery()->fetchFirstColumn());
    }

    /**
     * The live file references of a file field, in their stored order.
     *
     * @return list<array{uid: int, uid_local: int, sha1: string, name: string, alternative: ?string, title: ?string, description: ?string, link: string, crop: string, hidden: int}>
     */
    public function fileReferences(string $table, int $uid, string $field): array
    {
        if ($uid <= 0) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('r.uid', 'r.uid_local', 'r.alternative', 'r.title', 'r.description', 'r.link', 'r.crop', 'r.hidden', 'f.sha1', 'f.name')
            ->from('sys_file_reference', 'r')
            ->leftJoin('r', 'sys_file', 'f', $queryBuilder->expr()->eq('f.uid', $queryBuilder->quoteIdentifier('r.uid_local')))
            ->where(
                $queryBuilder->expr()->eq('r.tablenames', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('r.uid_foreign', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('r.fieldname', $queryBuilder->createNamedParameter($field)),
                $queryBuilder->expr()->eq('r.deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('r.t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('r.sorting_foreign')
            ->addOrderBy('r.uid')
            ->executeQuery()
            ->fetchAllAssociative();

        $nullableText = fn (mixed $value): ?string => $value === null ? null : $this->text($value);

        return array_map(fn (array $row): array => [
            'uid' => (int)$this->scalar($row['uid'] ?? 0),
            'uid_local' => (int)$this->scalar($row['uid_local'] ?? 0),
            'sha1' => $this->text($row['sha1'] ?? ''),
            'name' => $this->text($row['name'] ?? ''),
            'alternative' => $nullableText($row['alternative'] ?? null),
            'title' => $nullableText($row['title'] ?? null),
            'description' => $nullableText($row['description'] ?? null),
            'link' => $this->text($row['link'] ?? ''),
            'crop' => $this->text($row['crop'] ?? ''),
            'hidden' => (int)$this->scalar($row['hidden'] ?? 0),
        ], array_values($rows));
    }

    /**
     * The record hash of the identity map: the seeder's columns plus the file
     * references of its file fields, as stored now.
     *
     * @param list<string> $columns
     * @param list<string> $fileColumns
     */
    public function fingerprint(string $table, int $uid, array $columns, array $fileColumns): string
    {
        $row = $this->row($table, $uid) ?? [];
        $values = [];
        foreach ($columns as $column) {
            $values[$column] = $row[$column] ?? null;
        }
        $files = [];
        foreach ($fileColumns as $field) {
            $files[$field] = array_map(static fn (array $reference): array => [
                $reference['sha1'],
                $reference['alternative'],
                $reference['title'],
                $reference['description'],
                $reference['link'],
                $reference['crop'],
                $reference['hidden'],
            ], $this->fileReferences($table, $uid, $field));
        }

        return IdentityHasher::hash(['values' => $values, 'files' => $files]);
    }

    /**
     * Pages with a uid in the range, whatever their state (deleted, hidden,
     * workspace versions included).
     *
     * @return list<array{uid: int, pid: int, title: string, deleted: int, t3ver_wsid: int}>
     */
    public function pagesInRange(int $from, int $to): array
    {
        $queryBuilder = $this->queryBuilder('pages');
        $rows = $queryBuilder
            ->select('uid', 'pid', 'title', 'deleted', 't3ver_wsid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->gte('uid', $queryBuilder->createNamedParameter($from, Connection::PARAM_INT)),
                $queryBuilder->expr()->lte('uid', $queryBuilder->createNamedParameter($to, Connection::PARAM_INT)),
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(fn (array $row): array => [
            'uid' => (int)$this->scalar($row['uid'] ?? 0),
            'pid' => (int)$this->scalar($row['pid'] ?? 0),
            'title' => $this->text($row['title'] ?? ''),
            'deleted' => (int)$this->scalar($row['deleted'] ?? 0),
            't3ver_wsid' => (int)$this->scalar($row['t3ver_wsid'] ?? 0),
        ], array_values($rows));
    }

    /**
     * The last live page of the root level (pid 0) by sorting, for appending
     * new root pages at the end of the page tree.
     */
    public function lastRootLevelPageUid(): ?int
    {
        $queryBuilder = $this->queryBuilder('pages');
        $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('sorting', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults(1);
        $this->liveOnly($queryBuilder, 'pages');
        $uid = $queryBuilder->executeQuery()->fetchOne();

        return $uid === false ? null : (int)$this->scalar($uid);
    }

    /**
     * The live default-language page sorted last below $pid (null: no child).
     */
    public function lastChildPageUid(int $pid): ?int
    {
        $queryBuilder = $this->queryBuilder('pages');
        $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
            )
            ->orderBy('sorting', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults(1);
        $this->liveOnly($queryBuilder, 'pages');
        $uid = $queryBuilder->executeQuery()->fetchOne();

        return $uid === false ? null : (int)$this->scalar($uid);
    }

    /**
     * The live default-language page sorted directly before page $uid among
     * its siblings (null: $uid is the first one, or does not exist).
     */
    public function pageBefore(int $uid): ?int
    {
        $row = $this->row('pages', $uid);
        if ($row === null) {
            return null;
        }
        $queryBuilder = $this->queryBuilder('pages');
        $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter((int)$this->scalar($row['pid'] ?? 0), Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->lt('sorting', $queryBuilder->createNamedParameter((int)$this->scalar($row['sorting'] ?? 0), Connection::PARAM_INT)),
                $queryBuilder->expr()->neq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
            )
            ->orderBy('sorting', 'DESC')
            ->addOrderBy('uid', 'DESC')
            ->setMaxResults(1);
        $this->liveOnly($queryBuilder, 'pages');
        $before = $queryBuilder->executeQuery()->fetchOne();

        return $before === false ? null : (int)$this->scalar($before);
    }

    public function pagesAutoIncrement(): ?int
    {
        $connection = $this->connectionPool->getConnectionForTable('pages');
        $value = $connection->executeQuery(
            'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['pages']
        )->fetchOne();

        return is_numeric($value) ? (int)$value : null;
    }

    private function queryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }

    private function liveOnly(QueryBuilder $queryBuilder, string $table): void
    {
        $schema = $this->tcaSchemaFactory->get($table);
        if ($schema->hasCapability(TcaSchemaCapability::SoftDelete)) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq(
                $schema->getCapability(TcaSchemaCapability::SoftDelete)->getFieldName(),
                $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)
            ));
        }
        if ($schema->isWorkspaceAware()) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)));
        }
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }

    private function scalar(mixed $value): int|float|string|bool
    {
        return is_scalar($value) ? $value : 0;
    }
}
