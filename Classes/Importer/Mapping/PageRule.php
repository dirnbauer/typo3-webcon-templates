<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * A page of the seeded site (contract §7 `pages[]`). `route` ties it to an
 * upstream route so links to that route become `{{page:<key>}}`.
 */
final readonly class PageRule
{
    /**
     * @param array<string, string|int|bool> $properties literal page properties (title, slug, uid, backendLayout, navHide, …)
     * @param array<string, FieldRule> $extracted page properties read from the route document (description, subtitle, …)
     * @param list<ContentRef> $content
     * @param list<PageRule> $children
     * @param array<string, string|int> $fields literal page columns (e.g. `link` of a doktype 3 menu entry)
     * @param list<FileRule> $files page file fields (e.g. `media`, an article's cover) read from the page's route
     * @param array<string, list<array<string, string>>> $literalFiles page file fields given as fixture paths
     *        ({src: 'EXT:…/Fixtures/…', alt, title, description}), e.g. a generated cover shipped as a derived asset
     */
    public function __construct(
        public string $key,
        public ?string $route,
        public array $properties,
        public array $extracted,
        public array $content,
        public array $children,
        public array $fields = [],
        public array $files = [],
        public array $literalFiles = [],
    ) {}
}
