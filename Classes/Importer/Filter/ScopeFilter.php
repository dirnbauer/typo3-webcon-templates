<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

/**
 * `scope` (contract §4/§6): `data-astro-cid-<hash>` (and `.astro-<hash>`
 * classes) → `data-tpl-<component>` in every route document. The CSS side
 * of the same rename runs in the css filter with the same ScopeMap.
 */
final class ScopeFilter implements TemplateFilter
{
    public function id(): string
    {
        return 'scope';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        foreach ($context->routes() as $route) {
            $renamed = $context->scope->renameElements($document->document($route));
            if ($renamed > 0) {
                $context->report->count($this->id(), 'renamed scope attributes', $renamed);
            }
        }
        if ($context->scope->names() !== []) {
            $context->report->note($this->id(), sprintf('%d Astro scope id(s) → data-tpl-*: %s', count($context->scope->names()), implode(', ', array_map(
                static fn(string $hash, string $name): string => $hash . '→' . $name,
                array_keys($context->scope->names()),
                $context->scope->names(),
            ))));
        }
    }
}
