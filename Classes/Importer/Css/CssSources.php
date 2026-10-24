<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Css;

use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\ImporterException;
use Webconsulting\WebconTemplates\Importer\Mapping\Mapping;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;

/**
 * The upstream stylesheets of a template, in cascade order: every <style>
 * and local <link rel=stylesheet> of the mapping's css routes (read from the
 * pristine snapshot pages, so the css filter does not depend on other
 * filters), deduplicated by content; plus `css.fontFaces` files whose
 * @font-face rules replace the stripped remote font links.
 */
final class CssSources
{
    /**
     * @return list<array{origin: string, css: string, label: string}>
     */
    public static function stylesheets(Snapshot $snapshot, Mapping $mapping): array
    {
        $out = [];
        $seen = [];
        foreach ($mapping->css['routes'] as $route) {
            $document = $snapshot->document($route);
            foreach (Query::all($document, 'style, link[rel~="stylesheet"]') as $element) {
                if (Query::name($element) === 'style') {
                    if ($element->closest('svg') !== null) {
                        continue;
                    }
                    $css = (string)$element->textContent;
                    $origin = $route;
                    $label = '<style> on ' . $route;
                } else {
                    $href = (string)$element->getAttribute('href');
                    $path = $snapshot->resolve($href, $route);
                    if ($path === null) {
                        // Remote (Google Fonts …): replaced by css.fontFaces.
                        continue;
                    }
                    $css = $snapshot->read($path);
                    $origin = $path;
                    $label = $path;
                }
                $hash = hash('sha256', $css);
                if (trim($css) === '' || isset($seen[$hash])) {
                    continue;
                }
                $seen[$hash] = true;
                $out[] = ['origin' => $origin, 'css' => $css, 'label' => $label];
            }
        }

        return $out;
    }

    /**
     * @return list<array{origin: string, css: string}>
     */
    public static function fontFaces(Snapshot $snapshot, Mapping $mapping): array
    {
        $out = [];
        foreach ($mapping->css['fontFaces'] as $path) {
            if (!$snapshot->has($path)) {
                throw new ImporterException(sprintf('mapping css.fontFaces: %s is not in the snapshot.', $path), 1792101201);
            }
            foreach (CssTools::fontFaces($snapshot->read($path)) as $rule) {
                $out[] = ['origin' => $path, 'css' => $rule];
            }
        }

        return $out;
    }
}
