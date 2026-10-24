<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\JsonSchemaValidator;

final class JsonSchemaValidatorTest extends TestCase
{
    private const string SITES = __DIR__ . '/../../../Resources/Private/Data/Sites/';

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        $schema = json_decode((string)file_get_contents(self::SITES . '_schema.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    /**
     * @return list<string>
     */
    private static function validate(string $json): array
    {
        return (new JsonSchemaValidator())->validate(json_decode($json, false, 512, JSON_THROW_ON_ERROR), self::schema());
    }

    #[Test]
    public function theSchemaItselfIsValidJson(): void
    {
        self::assertSame('object', self::schema()['type']);
    }

    #[Test]
    public function everyShippedSiteDefinitionIsValid(): void
    {
        $files = glob(self::SITES . '*.json') ?: [];
        $definitions = array_filter($files, static fn (string $file): bool => basename($file) !== '_schema.json');
        self::assertNotEmpty($definitions);
        foreach ($definitions as $file) {
            self::assertSame([], self::validate((string)file_get_contents($file)), basename($file));
        }
    }

    #[Test]
    public function theContractExampleIsValid(): void
    {
        $json = <<<'JSON'
        {
          "slug": "odera", "theme": "Odera", "set": "webconsulting/webcon-templates-odera",
          "rootUid": 7000, "locale": "en-US", "websiteTitle": "Odera",
          "pages": [
            { "key": "home", "title": "Odera", "slug": "/", "backendLayout": "WebconOderaHome",
              "backendLayoutNextLevel": "WebconOderaPage", "navTitle": "", "navHide": false,
              "description": "…", "subtitle": "", "abstract": "", "author": "", "media": [],
              "content": [
                { "key": "hero", "ctype": "webcon_templates_hero", "colPos": 0, "layout": 10,
                  "frame_class": "default", "header_layout": 1,
                  "fields": { "header": "Smiles, planned *by hand*", "eyebrow": "…",
                              "cta_label": "Book a visit", "cta_link": "{{page:book}}" },
                  "files": { "image": [ { "src": "EXT:webcon_templates/Resources/Private/Fixtures/Odera/odera-hero-ab12cd34.webp",
                                          "alt": "…", "title": "", "description": "" } ] },
                  "collections": { "webcon_items": [
                      { "fields": { "title": "…" }, "files": {}, "collections": { "facts": [ { "fields": { "label": "Visits", "value": "2" } } ] } } ] } }
              ],
              "children": [ { "key": "book", "title": "Book", "slug": "/book" } ] },
            { "key": "404", "uid": 7001, "title": "Page not found", "slug": "/404", "navHide": true, "content": [] }
          ]
        }
        JSON;
        self::assertSame([], self::validate($json));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDocuments(): iterable
    {
        $valid = '"slug": "odera", "theme": "Odera", "rootUid": 7000';
        yield 'missing pages' => ['{' . $valid . '}', 'missing required property "pages"'];
        yield 'unknown top-level property' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "slug": "/"}], "colour": "red"}', 'unknown property "colour"'];
        yield 'rootUid as string' => ['{"slug": "odera", "theme": "Odera", "rootUid": "7000", "pages": [{"key": "home", "title": "H"}]}', '/rootUid: expected integer'];
        yield 'bad slug' => ['{"slug": "Odera!", "theme": "Odera", "rootUid": 7000, "pages": [{"key": "home", "title": "H"}]}', '/slug: "Odera!" does not match'];
        yield 'empty pages' => ['{' . $valid . ', "pages": []}', 'at least 1 items'];
        yield 'page without title' => ['{' . $valid . ', "pages": [{"key": "home"}]}', '/pages/0: missing required property "title"'];
        yield 'typo in a content entry' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "content": [{"key": "a", "ctpye": "text"}]}]}', '/pages/0/content/0: unknown property "ctpye"'];
        yield 'object as field value' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "fields": {"title2": {"x": 1}}}]}', '/pages/0/fields/title2: expected string or integer or number or boolean, got object'];
        yield 'file outside an extension' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "media": [{"src": "/etc/passwd"}]}]}', '/pages/0/media/0/src'];
        yield 'collections as list' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "content": [{"key": "a", "collections": []}]}]}', '/pages/0/content/0/collections: expected object, got array'];
        yield 'bad field name' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "fields": {"1abc": "x"}}]}', 'property name /pages/0/fields/1abc'];
        yield 'nested child page error' => ['{' . $valid . ', "pages": [{"key": "home", "title": "H", "children": [{"key": "Bad Key", "title": "x"}]}]}', '/pages/0/children/0/key'];
    }

    #[Test]
    #[DataProvider('invalidDocuments')]
    public function invalidDocumentsAreReportedWithTheirPosition(string $json, string $expected): void
    {
        $errors = self::validate($json);
        self::assertNotSame([], $errors);
        self::assertStringContainsString($expected, implode("\n", $errors));
    }

    #[Test]
    public function emptyObjectAndEmptyArrayStayDistinct(): void
    {
        $schema = ['type' => 'object', 'properties' => ['files' => ['type' => 'object'], 'media' => ['type' => 'array']]];
        $validator = new JsonSchemaValidator();
        self::assertSame([], $validator->validate(json_decode('{"files": {}, "media": []}', false), $schema));
        self::assertCount(2, $validator->validate(json_decode('{"files": [], "media": {}}', false), $schema));
    }

    #[Test]
    public function unsupportedKeywordsAreNotSilentlyIgnored(): void
    {
        $this->expectException(SeedingException::class);
        (new JsonSchemaValidator())->validate(json_decode('{"a": 1}', false), ['type' => 'object', 'oneOf' => [['type' => 'object']]]);
    }

    #[Test]
    public function enumConstAndBoundsAreChecked(): void
    {
        $validator = new JsonSchemaValidator();
        $schema = ['type' => 'object', 'properties' => [
            'tone' => ['enum' => ['default', 'tone-muted']],
            'v' => ['const' => 1],
            'n' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10],
            'list' => ['type' => 'array', 'maxItems' => 1, 'items' => ['type' => 'string', 'minLength' => 2]],
        ]];
        self::assertSame([], $validator->validate(json_decode('{"tone": "default", "v": 1, "n": 10, "list": ["ab"]}', false), $schema));
        self::assertCount(5, $validator->validate(json_decode('{"tone": "loud", "v": 2, "n": 11, "list": ["a", "bb"]}', false), $schema));
    }
}
