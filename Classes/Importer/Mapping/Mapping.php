<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Build/Templates/<slug>/mapping.yaml, validated. The only human-authored
 * input of the import besides assets.yaml (schema: Documentation/Developer/Importer.md).
 */
final readonly class Mapping
{
    /**
     * @param array<string, SectionRule> $sections
     * @param list<PageRule> $pages
     * @param array<string, LabelRule> $labels
     * @param list<string> $stripDrop
     * @param list<string> $stripUnwrap
     * @param array<string, string> $scopeNames astro cid hash → component name
     * @param array<string, string> $linkAnchors `#book` → `{{page:book}}`
     * @param array<string, string> $linkRoutes upstream route → placeholder (beyond page routes)
     * @param array{curlyQuotes: bool, replace: list<array{from: string, to: string}>, regex: list<array{pattern: string, to: string}>, deny: list<string>} $text
     * @param array{header: ?string, footer: ?string, menu: ?string} $layout
     * @param array{mode: string, routes: list<string>, fontFaces: list<string>, replace: list<array{from: string, to: string}>, tailwindEntry: ?string, dropLayers: list<string>} $css
     * @param list<ContentRef> $library the element library's demo records (site JSON `library`, Architecture.md section 7)
     */
    public function __construct(
        public string $template,
        public string $route,
        public int $rootUid,
        public string $locale,
        public string $websiteTitle,
        public string $set,
        public array $sections,
        public array $pages,
        public array $labels,
        public array $stripDrop,
        public array $stripUnwrap,
        public array $scopeNames,
        public array $linkAnchors,
        public array $linkRoutes,
        public array $text,
        public array $layout,
        public array $css,
        public array $library = [],
    ) {}

    public function section(string $key): SectionRule
    {
        return $this->sections[$key] ?? throw new ImporterException(sprintf('mapping.yaml: unknown section "%s".', $key), 1792100301);
    }

    /**
     * Upstream route → page key, from every page with a `route`.
     *
     * @return array<string, string>
     */
    public function routePages(): array
    {
        $map = [];
        $walk = static function (array $pages) use (&$walk, &$map): void {
            /** @var list<PageRule> $pages */
            foreach ($pages as $page) {
                if ($page->route !== null && !isset($map[$page->route])) {
                    $map[$page->route] = $page->key;
                }
                $walk($page->children);
            }
        };
        $walk($this->pages);

        return $map;
    }

    /**
     * Every page in tree order.
     *
     * @return list<PageRule>
     */
    public function allPages(): array
    {
        $out = [];
        $walk = static function (array $pages) use (&$walk, &$out): void {
            /** @var list<PageRule> $pages */
            foreach ($pages as $page) {
                $out[] = $page;
                $walk($page->children);
            }
        };
        $walk($this->pages);

        return $out;
    }
}
