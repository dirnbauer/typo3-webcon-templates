<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer;

/**
 * What one `webcon-templates:import` run does.
 */
final readonly class ImportOptions
{
    /**
     * Canonical filter order (contract §6). `labels` is the XLIFF half of the
     * contract's `text` step, split out so `--filter=text,labels` can run either.
     */
    public const array FILTERS = ['strip', 'scope', 'assets', 'links', 'text', 'labels', 'css', 'fluid'];

    /**
     * @param list<string> $filters filter ids in canonical order
     */
    public function __construct(
        public string $slug,
        public array $filters = self::FILTERS,
        public bool $dryRun = false,
        public bool $writeTemplates = false,
        public bool $force = false,
        public bool $proposeAssets = false,
    ) {}

    /**
     * @return list<string> the requested filters in canonical order
     */
    public static function parseFilters(?string $csv): array
    {
        if ($csv === null || trim($csv) === '') {
            return self::FILTERS;
        }
        $requested = array_values(array_filter(array_map(trim(...), explode(',', $csv)), static fn(string $id): bool => $id !== ''));
        $unknown = array_diff($requested, self::FILTERS);
        if ($unknown !== []) {
            throw new ImporterException(sprintf('Unknown filter(s): %s. Available: %s.', implode(', ', $unknown), implode(', ', self::FILTERS)), 1792100001);
        }

        return array_values(array_intersect(self::FILTERS, $requested));
    }

    public function runs(string $filter): bool
    {
        return in_array($filter, $this->filters, true);
    }
}
