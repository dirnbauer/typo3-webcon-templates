<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

use Symfony\Component\Yaml\Yaml;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Filter\Extraction;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;
use Webconsulting\WebconTemplates\Importer\Template\TemplateDefinition;

/**
 * `--propose-assets`: stub rows for every snapshot image, font and font
 * licence text that assets.yaml does not list yet, with sha256, a kind guess,
 * the upstream alt text and the upstream licence as defaults. A starting
 * point for the licence review, never a decision: every row must be checked.
 */
final class AssetProposer
{
    private const string LICENCE_FILE = '/(^|\/)(OFL[^\/]*|LICEN[CS]E[^\/]*)\.(txt|md)$/i';

    public function propose(TemplateDefinition $template, Snapshot $snapshot, AssetManifest $manifest): string
    {
        $alts = $this->alts($snapshot);
        $rows = [];
        foreach ($snapshot->files() as $path => $info) {
            if ($manifest->get($path) !== null) {
                continue;
            }
            $kind = match (true) {
                $info['kind'] === 'font' => 'font',
                $info['kind'] === 'image' => isset($alts[$path]) ? 'content' : 'chrome',
                preg_match(self::LICENCE_FILE, $path) === 1 && str_contains($path, 'font') => 'licence',
                default => null,
            };
            if ($kind === null) {
                continue;
            }
            $row = [
                'source' => $path,
                'sha256' => $info['sha256'],
                'kind' => $kind,
                'role' => AssetManifest::roleFromPath($path),
                'decision' => 'keep',
            ];
            if ($kind === 'font' || $kind === 'licence') {
                $row['licence'] = 'OFL-1.1';
                $row['author'] = 'see the OFL text next to the font';
            }
            if (isset($alts[$path])) {
                $row['alt'] = $alts[$path];
            }
            $row['notes'] = 'PROPOSED: verify origin, author and licence before shipping.';
            $rows[] = $row;
        }
        $document = [
            'defaults' => [
                'author' => preg_replace('/^Copyright \(c\) \d{4}\s*/i', '', $template->copyright),
                'licence' => $template->licence,
                'licenceUrl' => sprintf('%s/blob/%s/LICENSE', $template->repo, $template->commit),
                'origin' => sprintf('%s@%s', preg_replace('#^https://github.com/#', '', $template->repo), $template->shortCommit()),
                'modifications' => 'converted to WebP',
            ],
            'assets' => $rows,
        ];

        return "# Proposed by webcon-templates:import --propose-assets. Review every row, then move it to assets.yaml.\n"
            . Yaml::dump($document, 4, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
    }

    /**
     * Snapshot image path → its upstream alt text (first occurrence).
     *
     * @return array<string, string>
     */
    private function alts(Snapshot $snapshot): array
    {
        $alts = [];
        foreach (array_keys($snapshot->routes()) as $route) {
            $document = $snapshot->document($route);
            foreach (Query::all($document, 'img') as $img) {
                $image = Extraction::imageOf($img);
                if ($image === null) {
                    continue;
                }
                $path = $snapshot->resolve($image['url'], $route);
                if ($path !== null && !isset($alts[$path])) {
                    $alts[$path] = trim((string)$img->getAttribute('alt'));
                }
            }
        }

        return $alts;
    }
}
