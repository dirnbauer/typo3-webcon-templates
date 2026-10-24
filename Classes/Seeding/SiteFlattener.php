<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Definition\PageDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\RecordDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedNode;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;

/**
 * Flattens a site definition into seed nodes with stable identity keys:
 * all pages first (tree order, parents before children), then per page its
 * records, each followed by its collection children (depth first).
 */
final class SiteFlattener
{
    /**
     * @param \Closure(string, string): string $childTable (parent table, collection field) → child table
     * @return list<SeedNode>
     */
    public function flatten(SiteDefinition $site, \Closure $childTable): array
    {
        $pages = [];
        $this->pages($site->root, null, null, $pages);

        $records = [];
        foreach ($this->pageDefinitions($site->root) as $page) {
            $pageKey = self::pageKey($page->key);
            $previousByTable = [];
            foreach ($page->records as $record) {
                $table = $record->table ?? 'tt_content';
                $key = self::recordKey($page->key, $record->key);
                $this->record($record, $table, $key, SeedNode::RECORD, $pageKey, null, $previousByTable[$table] ?? null, $pageKey, $childTable, $records);
                $previousByTable[$table] = $key;
            }
        }

        return array_merge($pages, $records);
    }

    public static function pageKey(string $key): string
    {
        return 'page:' . $key;
    }

    public static function recordKey(string $pageKey, string $recordKey): string
    {
        return 'rec:' . $pageKey . '/' . $recordKey;
    }

    /**
     * @param list<SeedNode> $nodes
     */
    private function pages(PageDefinition $page, ?string $parentKey, ?string $previousKey, array &$nodes): void
    {
        $key = self::pageKey($page->key);
        $nodes[] = new SeedNode(
            $key,
            SeedNode::PAGE,
            'pages',
            $page->values,
            $page->files,
            null,
            $parentKey,
            null,
            $previousKey,
            $page->uid,
            [],
            $key,
        );
        $previous = null;
        foreach ($page->children as $child) {
            $this->pages($child, $key, $previous, $nodes);
            $previous = self::pageKey($child->key);
        }
    }

    /**
     * @return list<PageDefinition>
     */
    private function pageDefinitions(PageDefinition $page): array
    {
        $pages = [$page];
        foreach ($page->children as $child) {
            array_push($pages, ...$this->pageDefinitions($child));
        }

        return $pages;
    }

    /**
     * @param SeedNode::RECORD|SeedNode::CHILD $kind
     * @param \Closure(string, string): string $childTable
     * @param list<SeedNode> $nodes
     */
    private function record(RecordDefinition $record, string $table, string $key, string $kind, string $parentKey, ?string $parentField, ?string $previousKey, string $pageKey, \Closure $childTable, array &$nodes): void
    {
        $collections = [];
        foreach ($record->collections as $field => $children) {
            $collections[$field] = array_map(static fn (RecordDefinition $child): string => $key . '/' . $field . '/' . $child->key, $children);
        }
        $nodes[] = new SeedNode(
            $key,
            $kind,
            $table,
            $record->values,
            $record->files,
            $record->flexform,
            $parentKey,
            $parentField,
            $kind === SeedNode::CHILD ? null : $previousKey,
            null,
            $collections,
            $pageKey,
        );
        foreach ($record->collections as $field => $children) {
            $foreignTable = $childTable($table, $field);
            foreach ($children as $child) {
                $this->record($child, $foreignTable, $key . '/' . $field . '/' . $child->key, SeedNode::CHILD, $key, $field, null, $pageKey, $childTable, $nodes);
            }
        }
    }
}
