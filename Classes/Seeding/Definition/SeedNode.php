<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * One record of a site definition, flattened: a page, a record on a page or a
 * collection child. `key` is the stable identity used by the identity map:
 *
 *   page:<pageKey>
 *   rec:<pageKey>/<recordKey>
 *   <parent identity>/<collection field>/<child key or position>
 */
final readonly class SeedNode
{
    public const string PAGE = 'page';
    public const string RECORD = 'record';
    public const string CHILD = 'child';

    /**
     * @param self::PAGE|self::RECORD|self::CHILD $kind
     * @param array<string, string|int|float|bool> $values columns the seeder owns (placeholders unresolved)
     * @param array<string, list<FileDefinition>> $files
     * @param array<string, array<string, string|int|float|bool>>|null $flexform
     * @param ?string $parentKey page: parent page (null for the root); record: its page; child: its parent record
     * @param ?string $parentField child: the parent's collection field
     * @param ?string $previousKey page/record: the previous sibling (same parent, same table), null when first
     * @param ?int $fixedUid the root or a reserved uid
     * @param array<string, list<string>> $collections collection field => child identity keys, in order
     * @param string $pageKey identity key of the page the record lives on (the page itself for pages)
     */
    public function __construct(
        public string $key,
        public string $kind,
        public string $table,
        public array $values,
        public array $files,
        public ?array $flexform,
        public ?string $parentKey,
        public ?string $parentField,
        public ?string $previousKey,
        public ?int $fixedUid,
        public array $collections,
        public string $pageKey,
    ) {}

    /**
     * Where the record sits: parent and previous sibling. A change moves it.
     * Children are placed by their parent's collection list instead.
     */
    public function placement(): string
    {
        if ($this->kind === self::CHILD) {
            return '';
        }

        return ($this->parentKey ?? '') . '|' . ($this->previousKey ?? '');
    }

    public function isPage(): bool
    {
        return $this->kind === self::PAGE;
    }
}
