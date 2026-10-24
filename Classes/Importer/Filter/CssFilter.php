<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Css\CssSources;
use Webconsulting\WebconTemplates\Importer\Css\CssTools;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;

/**
 * `css` (contract §6/§9): the upstream CSS, kept verbatim apart from
 * - remote font @imports removed, `css.fontFaces` @font-face rules prepended
 * - url() → the shipped files (../Fonts/…, ../Images/…)
 * - Astro scope selectors → [data-tpl-<component>]
 * - `css.replace` literal edits
 * written to Resources/Private/Themes/<Theme>/Css/upstream.generated.css.
 *
 * plain themes: theme.css = upstream.generated.css + overrides.css, written
 * here and by `npm run build:css -- <slug>` with the same bytes.
 * tailwind themes: the bundle's `@layer utilities` (css.dropLayers) is
 * removed and tailwind.css (`source(none)` + `@source` over the theme's Fluid
 * and site JSON + the upstream @theme/@utility/@custom-variant directives) is
 * written; `npm run build:css -- <slug>` compiles it into theme.css.
 */
final class CssFilter implements TemplateFilter
{
    public function id(): string
    {
        return 'css';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        $theme = $context->template->privateThemeDir() . '/Css/';
        $parts = ['/* ' . $context->generatedBy() . '. Do not edit: hand fixes go to overrides.css. */'];

        $faces = CssSources::fontFaces($context->snapshot, $context->mapping);
        if ($faces !== []) {
            $parts[] = '/* @font-face: self-hosted (' . implode(', ', array_unique(array_map(static fn(array $f): string => $f['origin'], $faces))) . ') */';
            foreach ($faces as $face) {
                $parts[] = $this->transform($face['css'], $face['origin'], $context);
            }
        }
        foreach (CssSources::stylesheets($context->snapshot, $context->mapping) as $sheet) {
            $css = $this->transform($sheet['css'], $sheet['origin'], $context);
            if ($context->mapping->css['mode'] === 'tailwind') {
                $css = CssTools::dropLayers($css, $context->mapping->css['dropLayers']);
            }
            $parts[] = '/* ' . $sheet['label'] . ' */';
            $parts[] = trim($css);
        }
        $generated = implode("\n", $parts) . "\n";
        foreach ($context->mapping->css['replace'] as $rule) {
            if (!str_contains($generated, $rule['from']) && !str_contains($generated, $rule['to'])) {
                $context->report->warn($this->id(), sprintf('css.replace: "%s" not found (stale rule).', mb_strimwidth($rule['from'], 0, 60, '…')));
            }
            $generated = str_replace($rule['from'], $rule['to'], $generated);
        }

        $generatedPath = $theme . 'upstream.generated.css';
        $document->css[$generatedPath] = $generated;
        $context->writer->write($generatedPath, $generated, OutputWriter::DATA, $this->id());

        if ($context->mapping->css['mode'] === 'tailwind') {
            $entry = $this->tailwindEntry($context);
            $document->css[$theme . 'tailwind.css'] = $entry;
            $context->writer->write($theme . 'tailwind.css', $entry, OutputWriter::DATA, $this->id());
            $context->report->note($this->id(), sprintf('tailwind theme: run `npm run build:css -- %s` on the host to compile %s/Css/theme.css.', $context->template->slug, $context->template->publicDir()));
        } else {
            $parts = ['upstream.generated.css' => $generated];
            $others = glob($context->template->path($theme) . '*.css') ?: [];
            sort($others, SORT_STRING);
            foreach ($others as $file) {
                $name = basename($file);
                if (!in_array($name, ['upstream.generated.css', 'tailwind.css', 'overrides.css'], true)) {
                    $parts[$name] = (string)file_get_contents($file);
                }
            }
            $parts['overrides.css'] = $context->writer->planned($theme . 'overrides.css');
            $themeCss = self::concatenate($parts);
            $target = $context->template->publicDir() . '/Css/theme.css';
            $document->css[$target] = $themeCss;
            $action = $context->writer->write($target, $themeCss, OutputWriter::BUILD, $this->id());
            $context->report->note($this->id(), sprintf('%s: %s (%d KB)', $target, $action, intdiv(strlen($themeCss), 1024)));
        }
    }

    /**
     * Same algorithm as Build/Scripts/build-css.mjs: upstream.generated.css,
     * the other *.css of the theme's Css dir by name, overrides.css; every
     * part prefixed with a `/* <name> *\/` line, parts joined by a blank line.
     *
     * @param array<string, ?string> $parts name → css (null/empty parts skipped)
     */
    public static function concatenate(array $parts): string
    {
        $out = [];
        foreach ($parts as $name => $css) {
            if ($css === null || trim($css) === '') {
                continue;
            }
            $out[] = '/* ' . $name . " */\n" . rtrim($css) . "\n";
        }

        return implode("\n", $out);
    }

    private function transform(string $css, string $origin, FilterContext $context): string
    {
        $css = CssTools::stripRemoteImports($css);
        $css = CssTools::rewriteUrls($css, function (string $url) use ($origin, $context): ?string {
            $source = $context->snapshot->resolve($url, $origin);
            if ($source === null) {
                return null;
            }
            $kind = in_array(strtolower(pathinfo($source, PATHINFO_EXTENSION)), ['woff2', 'woff', 'ttf', 'otf'], true) ? 'font' : 'chrome';

            return $context->assets->target($source, $kind)->cssUrl();
        });

        return $context->scope->renameCss($css);
    }

    private function tailwindEntry(FilterContext $context): string
    {
        $entry = $context->mapping->css['tailwindEntry'];
        $directives = [];
        if ($entry !== null) {
            foreach ($this->collectEntry($entry, $context->snapshot, []) as $css) {
                foreach (CssTools::tailwindDirectives($css) as $directive) {
                    $directives[] = $context->scope->renameCss($directive);
                }
            }
        } else {
            $context->report->warn($this->id(), 'css.mode tailwind without css.tailwindEntry: the recompile knows no upstream @theme tokens.');
        }
        $slug = $context->template->slug;
        $lines = [
            '/* ' . $context->generatedBy() . ' (Tailwind entry for npm run build:css -- ' . $slug . '). */',
            '/* Utilities are recompiled from this theme\'s Fluid and site JSON only; the rest of the upstream bundle is in upstream.generated.css. */',
            '@layer theme, base, components, utilities;',
            '@import "tailwindcss/theme.css" layer(theme);',
            '@import "tailwindcss/utilities.css" layer(utilities) source(none);',
            '@source "../**/*.html";',
            '@source "../../../Data/Sites/' . $slug . '.json";',
            '',
            ...$directives,
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * The entry file and its local @imports, depth first.
     *
     * @param list<string> $seen
     * @return list<string>
     */
    private function collectEntry(string $path, Snapshot $snapshot, array $seen): array
    {
        if (in_array($path, $seen, true) || !$snapshot->has($path)) {
            return [];
        }
        $seen[] = $path;
        $css = $snapshot->read($path);
        $out = [];
        foreach (CssTools::localImports($css) as $import) {
            $out = [...$out, ...$this->collectEntry(Snapshot::normalise(dirname($path) . '/' . $import), $snapshot, $seen)];
        }
        $out[] = $css;

        return $out;
    }
}
