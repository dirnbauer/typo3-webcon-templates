<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * Repeated children → collection records (webcon_items / webcon_facts on
 * tt_content; facts / links / features inside an item).
 *
 *   items:
 *     select: 'article.tx-item'
 *     fields: {title: 'h3 .ln:last-child', accent: 'h3 em', text: '.lead'}
 *     files: {image: '.tx-media img'}
 *     facts: {select: 'dl.spec > div', fields: {label: dt, value: dd}}
 *
 * `values` instead of `select` gives literal records (inline content).
 */
final readonly class CollectionRule
{
    /**
     * @param list<FieldRule> $fields
     * @param list<FileRule> $files
     * @param list<CollectionRule> $collections
     * @param list<array<string, string|int|bool>> $values literal records (fields only)
     */
    public function __construct(
        public string $name,
        public ?string $select,
        public array $fields = [],
        public array $files = [],
        public array $collections = [],
        public bool $optional = false,
        public ?int $limit = null,
        public array $values = [],
        public ?string $tone = null,
    ) {}
}
