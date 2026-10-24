<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * A record on a page (tt_content unless the fixture names another table) or a
 * child record of a collection field. `values` are the columns the seeder
 * owns, with link placeholders still in place.
 */
final readonly class RecordDefinition
{
    /**
     * @param ?string $table null for collection children: their table comes from the parent field's TCA
     * @param array<string, string|int|float|bool> $values
     * @param array<string, list<FileDefinition>> $files
     * @param array<string, list<RecordDefinition>> $collections
     * @param array<string, array<string, string|int|float|bool>>|null $flexform sheet => field => value
     */
    public function __construct(
        public string $key,
        public ?string $table,
        public array $values,
        public array $files = [],
        public array $collections = [],
        public ?array $flexform = null,
    ) {}
}
