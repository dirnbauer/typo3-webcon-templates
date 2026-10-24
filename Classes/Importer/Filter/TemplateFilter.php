<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

/**
 * One step of the import chain (contract §6). Filters mutate the in-memory
 * ImportDocument and queue writes on the context; they never write files
 * themselves. Every filter is idempotent: apply(apply(x)) == apply(x).
 */
interface TemplateFilter
{
    /** strip, scope, assets, links, text, labels, css or fluid */
    public function id(): string;

    public function apply(ImportDocument $document, FilterContext $context): void;
}
