<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;
use Webconsulting\WebconTemplates\Seeding\Exception\ValidationException;
use Webconsulting\WebconTemplates\Seeding\SiteDefinitionFactory;

final class SiteDefinitionFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function site(array $overrides = []): array
    {
        return array_replace([
            'slug' => 'odera',
            'theme' => 'Odera',
            'set' => 'webconsulting/webcon-templates-odera',
            'rootUid' => 7000,
            'locale' => 'en-US',
            'websiteTitle' => 'Odera',
            'pages' => [
                [
                    'key' => 'home',
                    'title' => 'Odera',
                    'slug' => '/',
                    'backendLayout' => 'WebconOderaHome',
                    'backendLayoutNextLevel' => 'pagets__WebconOderaPage',
                    'media' => [['src' => 'EXT:webcon_templates/Resources/Private/Fixtures/Odera/odera-hero.webp', 'alt' => 'Hero']],
                    'content' => [
                        [
                            'key' => 'hero',
                            'ctype' => 'webcon_templates_hero',
                            'layout' => 10,
                            'header_layout' => 1,
                            'fields' => ['header' => 'Smiles', 'cta_link' => '{{page:book}}', 'featured' => true],
                            'collections' => ['webcon_items' => [
                                ['fields' => ['title' => 'One'], 'collections' => ['facts' => [['fields' => ['label' => 'Visits']]]]],
                                ['key' => 'two', 'hidden' => true, 'fields' => ['title' => 'Two']],
                            ]],
                        ],
                    ],
                    'children' => [['key' => 'book', 'title' => 'Book', 'slug' => '/book']],
                ],
                ['key' => 'imprint', 'title' => 'Imprint', 'slug' => '/imprint', 'uid' => 7003],
            ],
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function create(array $data, bool $scratch = false, ?\Closure $fileExists = null): SiteDefinition
    {
        return (new SiteDefinitionFactory())->create($data, 'test.json', $scratch, $fileExists);
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private static function errors(array $data, bool $scratch = false, ?\Closure $fileExists = null): array
    {
        try {
            self::create($data, $scratch, $fileExists);
        } catch (ValidationException $exception) {
            return $exception->getErrors();
        }

        return [];
    }

    #[Test]
    public function aFileCropIsKeptAsJsonAndOtherwiseLeftAlone(): void
    {
        $data = self::site();
        $data['pages'][0]['media'][0]['crop'] = ['default' => ['cropArea' => ['x' => 0.12, 'y' => 0, 'width' => 0.88, 'height' => 1]]];
        self::assertSame('{"default":{"cropArea":{"x":0.12,"y":0,"width":0.88,"height":1}}}', self::create($data)->root->files['media'][0]->crop);
        self::assertNull(self::create(self::site())->root->files['media'][0]->crop);
    }

    #[Test]
    public function aValidDefinitionIsMappedToColumns(): void
    {
        $site = self::create(self::site());
        $root = $site->root;
        self::assertSame('home', $root->key);
        self::assertSame(7000, $root->uid);
        self::assertSame('pagets__WebconOderaHome', $root->values['backend_layout']);
        self::assertSame('pagets__WebconOderaPage', $root->values['backend_layout_next_level']);
        self::assertSame(1, $root->values['is_siteroot']);
        self::assertSame(0, $root->values['hidden']);
        self::assertSame(1, $root->values['doktype']);
        self::assertSame('Hero', $root->files['media'][0]->alternative);
        self::assertNull($root->files['media'][0]->title);

        $hero = $root->records[0];
        self::assertSame('tt_content', $hero->table);
        self::assertSame(['CType' => 'webcon_templates_hero', 'layout' => 10, 'header_layout' => 1, 'colPos' => 0, 'hidden' => 0, 'header' => 'Smiles', 'cta_link' => '{{page:book}}', 'featured' => 1], $hero->values);
        self::assertSame(['0', 'two'], array_map(static fn ($child): string => $child->key, $hero->collections['webcon_items']));
        self::assertSame(['hidden' => 1, 'title' => 'Two'], $hero->collections['webcon_items'][1]->values);
        self::assertNull($hero->collections['webcon_items'][0]->table);
        self::assertSame('Visits', $hero->collections['webcon_items'][0]->collections['facts'][0]->values['label']);
    }

    #[Test]
    public function topLevelPagesBecomeRootChildrenAndSystemPagesAreAdded(): void
    {
        $root = self::create(self::site())->root;
        self::assertSame(['book', 'imprint', '404', 'data', 'element-library', 'form-data'], array_map(static fn ($page): string => $page->key, $root->children));
        [, , $notFound, $data, $library, $formData] = $root->children;
        self::assertSame(7900, $library->uid);
        self::assertSame(['title' => 'Element library', 'slug' => '/element-library', 'doktype' => 254, 'hidden' => 0, 'nav_hide' => 1], $library->values);
        self::assertSame([], $library->records, 'without a library list the folder stays empty');
        self::assertSame(7920, $formData->uid);
        self::assertSame(['title' => 'Form data', 'slug' => '/form-data', 'doktype' => 254, 'hidden' => 0, 'nav_hide' => 1], $formData->values);
        self::assertSame(7001, $notFound->uid);
        self::assertSame(1, $notFound->values['nav_hide']);
        self::assertSame(7002, $data->uid);
        self::assertSame(254, $data->values['doktype']);
        self::assertSame(1, $data->values['nav_hide']);
    }

    #[Test]
    public function listedSystemPagesAreNotDuplicated(): void
    {
        $data = self::site();
        $data['pages'][] = ['key' => 'not-found', 'title' => 'Lost?', 'slug' => '/lost', 'uid' => 7001];
        $root = self::create($data)->root;
        self::assertSame(['book', 'imprint', 'not-found', 'data', 'element-library', 'form-data'], array_map(static fn ($page): string => $page->key, $root->children));
        self::assertSame(1, $root->children[2]->values['nav_hide'], 'the 404 page is hidden from menus by default');
    }

    #[Test]
    public function libraryRecordsGoIntoTheLibraryFolderOnePerCType(): void
    {
        $data = self::site();
        $data['library'] = [
            ['ctype' => 'webcon_templates_hero', 'layout' => 14, 'header_layout' => 1, 'fields' => ['header' => 'Gentle whitening', 'cta_link' => '{{page:book}}']],
            ['key' => 'questions', 'ctype' => 'webcon_templates_faq', 'collections' => ['webcon_items' => [['fields' => ['title' => 'How long does it last?']]]]],
        ];
        $root = self::create($data)->root;
        $library = $root->children[4];
        self::assertSame('element-library', $library->key);
        self::assertSame(['hero', 'questions'], array_map(static fn ($record): string => $record->key, $library->records), 'the key defaults to the archetype name');
        self::assertSame(['CType' => 'webcon_templates_hero', 'layout' => 14, 'header_layout' => 1, 'colPos' => 0, 'hidden' => 0, 'header' => 'Gentle whitening', 'cta_link' => '{{page:book}}'], $library->records[0]->values);
        self::assertSame('How long does it last?', $library->records[1]->collections['webcon_items'][0]->values['title']);

        $data['library'][] = ['key' => 'hero-two', 'ctype' => 'webcon_templates_hero'];
        self::assertStringContainsString('one demo record per CType', implode("\n", self::errors($data)));
    }

    #[Test]
    public function aScratchSiteHasNoLibrary(): void
    {
        $data = self::site(['slug' => '_scratch', 'rootUid' => 7100]);
        unset($data['pages'][1]['uid']);
        self::assertSame(['book', 'imprint'], array_map(static fn ($page): string => $page->key, self::create($data, true)->root->children));
        $data['library'] = [['ctype' => 'text']];
        self::assertStringContainsString('no element library', implode("\n", self::errors($data, true)));
    }

    /**
     * @return iterable<string, array{\Closure(array<string, mixed>): array<string, mixed>, string, 2?: bool}>
     */
    public static function invalidDefinitions(): iterable
    {
        yield 'unknown template' => [static fn (array $d): array => ['slug' => 'marby'] + $d, 'is not one of the ten templates'];
        yield 'wrong root uid' => [static fn (array $d): array => ['rootUid' => 7010] + $d, 'the reserved root of "odera" is 7000'];
        yield 'scratch slug without --scratch' => [static fn (array $d): array => ['slug' => '_scratch'] + $d, 'seed it with --scratch'];
        yield 'template slug with --scratch' => [static fn (array $d): array => $d, 'is not a scratch slug', true];
        yield 'two roots' => [static function (array $d): array {
            $d['pages'][] = ['key' => 'other', 'title' => 'Other', 'slug' => '/'];
            return $d;
        }, 'a second page with slug "/"'];
        yield 'duplicate page key' => [static function (array $d): array {
            $d['pages'][] = ['key' => 'book', 'title' => 'Again', 'slug' => '/again'];
            return $d;
        }, 'page "book": duplicate page key'];
        yield 'uid outside the block' => [static function (array $d): array {
            $d['pages'][1]['uid'] = 7012;
            return $d;
        }, 'uid 7012 is not a reserved uid of "odera"'];
        yield 'unknown page placeholder' => [static function (array $d): array {
            $d['pages'][0]['content'][0]['fields']['cta_link'] = '{{page:nowhere}}';
            return $d;
        }, '{{page:nowhere}} points to no page'];
        yield 'unknown record placeholder' => [static function (array $d): array {
            $d['pages'][0]['content'][0]['fields']['records'] = '{{record:home/nothing}}';
            return $d;
        }, '{{record:home/nothing}} points to no content entry'];
        yield 'invalid placeholder' => [static function (array $d): array {
            $d['pages'][0]['description'] = 'see {{uid:abc}}';
            return $d;
        }, 'Invalid placeholder {{uid:abc}}'];
        yield 'missing ctype' => [static function (array $d): array {
            unset($d['pages'][0]['content'][0]['ctype']);
            return $d;
        }, 'ctype is required'];
        yield 'tt_content property on another table' => [static function (array $d): array {
            $d['pages'][0]['content'][] = ['key' => 'cat', 'table' => 'sys_category', 'colPos' => 1, 'fields' => ['title' => 'News']];
            return $d;
        }, '"colPos" only applies to tt_content'];
        yield 'field repeating a property' => [static function (array $d): array {
            $d['pages'][0]['content'][0]['fields']['CType'] = 'text';
            return $d;
        }, 'fields.CType repeats a value'];
        yield 'duplicate content key' => [static function (array $d): array {
            $d['pages'][0]['content'][] = ['key' => 'hero', 'ctype' => 'text'];
            return $d;
        }, 'duplicate content key "hero"'];
        yield 'duplicate collection key' => [static function (array $d): array {
            $d['pages'][0]['content'][0]['collections']['webcon_items'][1]['key'] = '0';
            return $d;
        }, 'duplicate collection key'];
        yield 'media twice' => [static function (array $d): array {
            $d['pages'][0]['files'] = ['media' => []];
            return $d;
        }, 'media is given twice'];
    }

    /**
     * @param \Closure(array<string, mixed>): array<string, mixed> $change
     */
    #[Test]
    #[DataProvider('invalidDefinitions')]
    public function rulesTheSchemaCannotExpressAreEnforced(\Closure $change, string $expected, bool $scratch = false): void
    {
        $errors = self::errors($change(self::site()), $scratch);
        self::assertStringContainsString($expected, implode("\n", $errors));
    }

    #[Test]
    public function missingFixtureFilesAreReported(): void
    {
        $errors = self::errors(self::site(), false, static fn (string $src): bool => false);
        self::assertStringContainsString('fixture file EXT:webcon_templates/Resources/Private/Fixtures/Odera/odera-hero.webp does not exist', implode("\n", $errors));
        self::assertSame([], self::errors(self::site(), false, static fn (string $src): bool => true));
    }

    #[Test]
    public function aRootIsRequired(): void
    {
        $this->expectException(ValidationException::class);
        self::create(['pages' => [['key' => 'a', 'title' => 'A', 'slug' => '/a']]] + self::site());
    }

    #[Test]
    public function scratchSitesGetNoSystemPagesAndNoFixedUids(): void
    {
        $data = self::site(['slug' => '_scratch', 'rootUid' => 7099]);
        unset($data['pages'][1]['uid']);
        $root = self::create($data, true)->root;
        self::assertSame(['book', 'imprint'], array_map(static fn ($page): string => $page->key, $root->children));
        self::assertSame(7099, $root->uid);

        $data['pages'][1]['uid'] = 7100;
        self::assertStringContainsString('gives no page a fixed uid', implode("\n", self::errors($data, true)));
    }
}
