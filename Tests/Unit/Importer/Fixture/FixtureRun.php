<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture;

use Symfony\Component\Yaml\Yaml;
use Webconsulting\WebconTemplates\Importer\Filter\FilterContext;
use Webconsulting\WebconTemplates\Importer\ImportOptions;
use Webconsulting\WebconTemplates\Importer\ImportReport;

/**
 * One fixture extension root plus a way to build fresh contexts on it.
 */
final readonly class FixtureRun
{
    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $assetsYaml
     */
    public function __construct(
        public string $root,
        public array $mapping,
        public array $assetsYaml,
        public bool $writeTemplates,
        public bool $dryRun,
    ) {
        TemplateFixture::put($root . '/Build/Templates/demo/mapping.yaml', Yaml::dump($mapping, 8, 2));
        TemplateFixture::put($root . '/Build/Templates/demo/assets.yaml', Yaml::dump($assetsYaml, 8, 2));
    }

    public function context(?ImportReport $report = null, bool $force = false): FilterContext
    {
        return TemplateFixture::context(
            $this->root,
            $this->mapping,
            $this->assetsYaml,
            new ImportOptions('demo', ImportOptions::FILTERS, $this->dryRun, $this->writeTemplates, $force),
            $report,
        );
    }

    public function cleanUp(): void
    {
        TemplateFixture::remove($this->root);
    }
}
