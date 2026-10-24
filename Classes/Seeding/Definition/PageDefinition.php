<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * A page of a site definition: its own columns (`values`, already mapped from
 * the JSON names, e.g. backendLayout → backend_layout = pagets__…), its files,
 * the records on it and its subpages, all in fixture order.
 */
final readonly class PageDefinition
{
    /**
     * @param ?int $uid a fixed uid (the root or one of the site's reserved uids), null for auto-increment
     * @param array<string, string|int|float|bool> $values
     * @param array<string, list<FileDefinition>> $files
     * @param list<RecordDefinition> $records
     * @param list<PageDefinition> $children
     */
    public function __construct(
        public string $key,
        public ?int $uid,
        public array $values,
        public array $files = [],
        public array $records = [],
        public array $children = [],
    ) {}
}
