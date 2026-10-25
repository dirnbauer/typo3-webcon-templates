<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Definition\SeedNode;
use Webconsulting\WebconTemplates\Seeding\SiteDefinitionFactory;
use Webconsulting\WebconTemplates\Seeding\SiteFlattener;

final class SiteFlattenerTest extends TestCase
{
    /**
     * @return array<string, SeedNode>
     */
    private static function nodes(): array
    {
        $site = (new SiteDefinitionFactory())->create([
            'slug' => 'odera',
            'theme' => 'Odera',
            'rootUid' => 7000,
            'pages' => [
                [
                    'key' => 'home',
                    'title' => 'Odera',
                    'slug' => '/',
                    'content' => [
                        ['key' => 'hero', 'ctype' => 'webcon_templates_hero', 'collections' => ['webcon_items' => [
                            ['key' => 'a', 'fields' => ['title' => 'A'], 'collections' => ['facts' => [['fields' => ['label' => 'x']], ['fields' => ['label' => 'y']]]]],
                            ['fields' => ['title' => 'B']],
                        ]]],
                        ['key' => 'cat', 'table' => 'sys_category', 'fields' => ['title' => 'News']],
                        ['key' => 'intro', 'ctype' => 'text'],
                    ],
                    'children' => [
                        ['key' => 'about', 'title' => 'About', 'children' => [['key' => 'team', 'title' => 'Team']]],
                        ['key' => 'book', 'title' => 'Book'],
                    ],
                ],
            ],
        ], 'test.json');
        $tables = ['tt_content.webcon_items' => 'webcon_templates_item', 'webcon_templates_item.facts' => 'webcon_templates_fact'];
        $nodes = (new SiteFlattener())->flatten($site, static fn (string $table, string $field): string => $tables[$table . '.' . $field] ?? '');
        $byKey = [];
        foreach ($nodes as $node) {
            $byKey[$node->key] = $node;
        }

        return $byKey;
    }

    #[Test]
    public function pagesComeFirstInTreeOrderThenRecordsDepthFirst(): void
    {
        self::assertSame([
            'page:home', 'page:about', 'page:team', 'page:book', 'page:404', 'page:data', 'page:element-library', 'page:form-data',
            'rec:home/hero',
            'rec:home/hero/webcon_items/a',
            'rec:home/hero/webcon_items/a/facts/0',
            'rec:home/hero/webcon_items/a/facts/1',
            'rec:home/hero/webcon_items/1',
            'rec:home/cat',
            'rec:home/intro',
        ], array_keys(self::nodes()));
    }

    #[Test]
    public function pagesKnowParentAndPreviousSibling(): void
    {
        $nodes = self::nodes();
        self::assertNull($nodes['page:home']->parentKey);
        self::assertSame(7000, $nodes['page:home']->fixedUid);
        self::assertSame('page:home', $nodes['page:about']->parentKey);
        self::assertNull($nodes['page:about']->previousKey);
        self::assertSame('page:about', $nodes['page:book']->previousKey);
        self::assertSame('page:about', $nodes['page:team']->parentKey);
        self::assertSame('page:book', $nodes['page:404']->previousKey);
        self::assertSame(7001, $nodes['page:404']->fixedUid);
        self::assertSame('page:home|page:about', $nodes['page:book']->placement());
    }

    #[Test]
    public function recordsAreChainedPerTable(): void
    {
        $nodes = self::nodes();
        self::assertSame(SeedNode::RECORD, $nodes['rec:home/intro']->kind);
        self::assertSame('page:home', $nodes['rec:home/intro']->parentKey);
        // The sys_category entry between them does not break the tt_content chain.
        self::assertSame('rec:home/hero', $nodes['rec:home/intro']->previousKey);
        self::assertNull($nodes['rec:home/cat']->previousKey);
        self::assertSame('sys_category', $nodes['rec:home/cat']->table);
    }

    #[Test]
    public function collectionChildrenGetTheirTableFromTheParentField(): void
    {
        $nodes = self::nodes();
        $item = $nodes['rec:home/hero/webcon_items/a'];
        self::assertSame(SeedNode::CHILD, $item->kind);
        self::assertSame('webcon_templates_item', $item->table);
        self::assertSame('rec:home/hero', $item->parentKey);
        self::assertSame('webcon_items', $item->parentField);
        self::assertSame('page:home', $item->pageKey);
        self::assertSame('', $item->placement());
        self::assertSame('webcon_templates_fact', $nodes['rec:home/hero/webcon_items/a/facts/1']->table);
        self::assertSame(
            ['webcon_items' => ['rec:home/hero/webcon_items/a', 'rec:home/hero/webcon_items/1']],
            $nodes['rec:home/hero']->collections
        );
        self::assertSame(
            ['facts' => ['rec:home/hero/webcon_items/a/facts/0', 'rec:home/hero/webcon_items/a/facts/1']],
            $item->collections
        );
    }
}
