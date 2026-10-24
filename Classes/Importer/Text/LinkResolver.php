<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Text;

use Webconsulting\WebconTemplates\Importer\Mapping\Mapping;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;

/**
 * Upstream hrefs → seeder link values (contract §6 `links`):
 * - routes of mapped pages → `{{page:<key>}}` (+ `#fragment`)
 * - `#anchor` → `links.anchors` entry, else kept
 * - mailto:/tel:/external URLs kept
 * Idempotent: placeholders, EXT: paths and t3:// links pass through.
 */
final class LinkResolver
{
    /** @var array<string, string> */
    private readonly array $routePages;

    /** @var list<string> */
    private array $unresolved = [];

    public function __construct(
        private readonly Mapping $mapping,
        private readonly Snapshot $snapshot,
    ) {
        $this->routePages = $mapping->routePages();
    }

    public function resolve(string $href, string $fromRoute): string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '{{') || str_starts_with($href, 't3://') || str_starts_with($href, 'EXT:')) {
            return $href;
        }
        if (preg_match('/^(mailto|tel|sms):/i', $href) === 1) {
            return $href;
        }
        if (str_starts_with($href, '#')) {
            return $this->mapping->linkAnchors[$href] ?? $href;
        }
        if (!$this->snapshot->isOwnUrl($href)) {
            return $href;
        }
        $fragment = '';
        if (($pos = strpos($href, '#')) !== false) {
            $fragment = substr($href, $pos);
            $href = substr($href, 0, $pos);
        }
        $path = $this->snapshot->toSitePath($href, $fromRoute);
        if ($path === null) {
            return $href . $fragment;
        }
        foreach ([$path, rtrim($path, '/') . '/', rtrim($path, '/') ?: '/'] as $candidate) {
            if (isset($this->mapping->linkRoutes[$candidate])) {
                return $this->mapping->linkRoutes[$candidate] . $fragment;
            }
            if (isset($this->routePages[$candidate])) {
                return '{{page:' . $this->routePages[$candidate] . '}}' . $fragment;
            }
        }
        if ($path === $fromRoute && $fragment !== '') {
            return $this->mapping->linkAnchors[$fragment] ?? $fragment;
        }
        $this->unresolved[] = $path;

        return $href . $fragment;
    }

    /**
     * @return list<string> upstream routes that no page claims (for the report)
     */
    public function unresolved(): array
    {
        return array_values(array_unique($this->unresolved));
    }
}
