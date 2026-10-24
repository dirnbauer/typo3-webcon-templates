<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer;

use Webconsulting\WebconTemplates\Importer\Asset\AssetManifest;
use Webconsulting\WebconTemplates\Importer\Asset\AssetProposer;
use Webconsulting\WebconTemplates\Importer\Css\ScopeMap;
use Webconsulting\WebconTemplates\Importer\Filter\AssetsFilter;
use Webconsulting\WebconTemplates\Importer\Filter\CssFilter;
use Webconsulting\WebconTemplates\Importer\Filter\FilterContext;
use Webconsulting\WebconTemplates\Importer\Filter\FluidFilter;
use Webconsulting\WebconTemplates\Importer\Filter\ImportDocument;
use Webconsulting\WebconTemplates\Importer\Filter\LabelsFilter;
use Webconsulting\WebconTemplates\Importer\Filter\LinksFilter;
use Webconsulting\WebconTemplates\Importer\Filter\ScopeFilter;
use Webconsulting\WebconTemplates\Importer\Filter\StripFilter;
use Webconsulting\WebconTemplates\Importer\Filter\TemplateFilter;
use Webconsulting\WebconTemplates\Importer\Filter\TextFilter;
use Webconsulting\WebconTemplates\Importer\Mapping\MappingLoader;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;
use Webconsulting\WebconTemplates\Importer\Template\ArchetypeCatalog;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;
use Webconsulting\WebconTemplates\Importer\Template\TemplateDefinition;

/**
 * The mini importer of contract §6, step 2: frozen snapshot + mapping.yaml +
 * assets.yaml → filter chain → extension files. All-or-nothing: any error
 * blocks every write; --dry-run never writes.
 *
 * Plain PHP (no TYPO3 bootstrap needed) so tests and a standalone runner can
 * use it; ImportCommand is the TYPO3 CLI front.
 */
final class ImportRunner
{
    public function __construct(private readonly string $extensionRoot) {}

    /**
     * @return array<string, TemplateFilter>
     */
    public static function filters(): array
    {
        $filters = [new StripFilter(), new ScopeFilter(), new AssetsFilter(), new LinksFilter(), new TextFilter(), new LabelsFilter(), new CssFilter(), new FluidFilter()];
        $out = [];
        foreach ($filters as $filter) {
            $out[$filter->id()] = $filter;
        }

        return $out;
    }

    public function run(ImportOptions $options): ImportReport
    {
        $report = new ImportReport();
        $template = TemplateDefinition::load($this->extensionRoot, $options->slug);
        $snapshot = new Snapshot($template);
        $manifest = AssetManifest::load($template->templateDir() . '/assets.yaml');
        if ($options->proposeAssets && !is_file($template->templateDir() . '/mapping.yaml')) {
            // The licence review usually comes first: propose rows without a mapping.
            return $this->proposeOnly($template, $snapshot, $manifest, $report);
        }
        $mapping = (new MappingLoader())->load($template->templateDir() . '/mapping.yaml', $template->slug);
        if (!$manifest->exists()) {
            $report->warn('assets', 'assets.yaml not found: every shipped file will fail the licence gate (try --propose-assets).');
        }
        $archetypes = ArchetypeCatalog::load($this->extensionRoot . '/Build/Data/archetypes.json');
        if ($archetypes->isEmpty()) {
            $report->warn('text', 'Build/Data/archetypes.json not found: variants are not resolved to layout ints.');
        }

        $pristine = [];
        foreach (array_keys($snapshot->routes()) as $route) {
            $pristine[] = $snapshot->document($route);
        }
        $scope = ScopeMap::build($pristine, $mapping->scopeNames);
        unset($pristine);

        $writer = new OutputWriter($this->extensionRoot, $template->templateDir() . '/import.lock.json', $options->force);
        $context = new FilterContext($template, $snapshot, $mapping, $manifest, $archetypes, $scope, $writer, $report, $options);
        $document = ImportDocument::fromSnapshot($snapshot);

        foreach (self::filters() as $id => $filter) {
            if (!$options->runs($id)) {
                continue;
            }
            try {
                $filter->apply($document, $context);
            } catch (ImporterException $exception) {
                $report->error($id, $exception->getMessage());
            }
        }

        if ($options->proposeAssets) {
            $this->writeProposal($template, $snapshot, $manifest, $report);
        }

        foreach ($writer->plan() as $path => $entry) {
            if (in_array($entry['action'], ['skip-edited', 'skip-unknown'], true)) {
                $report->warn($entry['filter'], sprintf('%s was %s since the last import; not overwritten (use --force).', $path, $entry['action'] === 'skip-edited' ? 'edited' : 'written by someone else'));
            }
        }

        $written = 0;
        if (!$options->dryRun && !$report->hasErrors()) {
            $written = $writer->commit();
        }
        $report->setPlan($writer->plan(), $written);

        return $report;
    }

    private function proposeOnly(TemplateDefinition $template, Snapshot $snapshot, AssetManifest $manifest, ImportReport $report): ImportReport
    {
        $this->writeProposal($template, $snapshot, $manifest, $report);
        $report->note('assets', 'No mapping.yaml yet: only the asset proposal was written.');

        return $report;
    }

    /**
     * assets.proposed.yaml is a review aid (git-ignored), not an output: it is
     * written even in a dry run and never enters import.lock.json.
     */
    private function writeProposal(TemplateDefinition $template, Snapshot $snapshot, AssetManifest $manifest, ImportReport $report): void
    {
        $file = $template->templateDir() . '/assets.proposed.yaml';
        file_put_contents($file, (new AssetProposer())->propose($template, $snapshot, $manifest));
        $report->note('assets', sprintf('Proposed rows for unlisted snapshot assets: %s (review, then move rows to assets.yaml).', substr($file, strlen($this->extensionRoot) + 1)));
    }
}
