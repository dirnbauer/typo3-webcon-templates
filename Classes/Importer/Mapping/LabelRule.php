<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * A theme chrome string → XLIFF unit `<id>` in Language/Themes/<snake>.xlf
 * (contract §8). Either read from the route document (`select`/`attr`) or a
 * literal ICU MessageFormat `source` such as `© {year} {siteName}`.
 */
final readonly class LabelRule
{
    public function __construct(
        public string $id,
        public ?string $route,
        public ?string $select,
        public ?string $attr,
        public ?string $source,
        public ?string $note,
    ) {}
}
