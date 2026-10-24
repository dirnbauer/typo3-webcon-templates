<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Dom\Query;

/**
 * `strip` (contract §6): removes the framework runtime and third parties —
 * every <script> (inline JS, module bundles, JSON-LD, analytics), astro
 * islands (unwrapped, SSR children kept), ClientRouter/prefetch/transition
 * attributes, remote font links and preconnects, third-party form endpoints
 * and access keys, inline event handlers — plus mapping `strip.drop`/`unwrap`.
 */
final class StripFilter implements TemplateFilter
{
    private const array DROP = [
        'script',
        'template[data-astro-template]',
        'link[rel~="preconnect"]',
        'link[rel~="dns-prefetch"]',
        'link[rel~="modulepreload"]',
        'link[rel~="prefetch"]',
        'link[href*="fonts.googleapis.com"]',
        'link[href*="fonts.gstatic.com"]',
        'link[href*="fonts.bunny.net"]',
        'meta[name="generator"]',
        'meta[name^="astro-view-transitions"]',
        'input[type="hidden"][name="access_key"]',
        'input[type="hidden"][name="apikey"]',
        'input[type="hidden"][value^="fk_"]',
        'vercel-analytics',
        'vercel-speed-insights',
    ];

    private const array UNWRAP = ['astro-island', 'astro-slot', 'astro-static-slot'];

    private const array DROP_ATTRIBUTES = [
        'data-astro-prefetch', 'data-astro-reload', 'data-astro-history',
        'data-astro-transition-scope', 'data-astro-transition-persist', 'data-astro-transition-persist-props',
    ];

    public function id(): string
    {
        return 'strip';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        foreach ($context->routes() as $route) {
            $dom = $document->document($route);
            foreach ([...self::DROP, ...$context->mapping->stripDrop] as $selector) {
                foreach (Query::all($dom, $selector) as $element) {
                    $element->remove();
                    $context->report->count($this->id(), 'removed elements');
                }
            }
            foreach ([...self::UNWRAP, ...$context->mapping->stripUnwrap] as $selector) {
                foreach (Query::all($dom, $selector) as $element) {
                    Query::unwrap($element);
                    $context->report->count($this->id(), 'unwrapped elements');
                }
            }
            foreach (Query::all($dom, '*') as $element) {
                $remove = [];
                foreach ($element->attributes as $attribute) {
                    $name = $attribute->name;
                    if (in_array($name, self::DROP_ATTRIBUTES, true) || str_starts_with($name, 'on')) {
                        $remove[] = $name;
                    }
                }
                foreach ($remove as $name) {
                    $element->removeAttribute($name);
                    $context->report->count($this->id(), 'removed attributes');
                }
                if (Query::name($element) === 'form' && $element->hasAttribute('action') && !$context->snapshot->isOwnUrl((string)$element->getAttribute('action'))) {
                    $element->removeAttribute('action');
                    $context->report->count($this->id(), 'third-party form endpoints');
                }
            }
        }
    }
}
