<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Dom\Query;

/**
 * `links` (contract §6): internal routes → `{{page:<key>}}` placeholders,
 * mapped anchors → their placeholder, mailto:/tel:/external kept. Rewrites
 * hrefs in the route documents (for drafts); link fields of the site data
 * use the same resolver in the text filter.
 */
final class LinksFilter implements TemplateFilter
{
    public function id(): string
    {
        return 'links';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        foreach ($context->routes() as $route) {
            foreach (Query::all($document->document($route), 'a[href]') as $anchor) {
                $href = (string)$anchor->getAttribute('href');
                $resolved = $context->links->resolve($href, $route);
                if ($resolved !== $href) {
                    $anchor->setAttribute('href', $resolved);
                    $context->report->count($this->id(), 'rewritten links');
                }
            }
        }
        foreach ($context->links->unresolved() as $path) {
            $context->report->warn($this->id(), sprintf('No page claims upstream route %s (add `route:` to a page or links.routes).', $path));
        }
    }
}
