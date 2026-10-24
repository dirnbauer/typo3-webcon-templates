<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Asset\AssetTarget;
use Webconsulting\WebconTemplates\Importer\Css\CssSources;
use Webconsulting\WebconTemplates\Importer\Css\CssTools;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Mapping\CollectionRule;
use Webconsulting\WebconTemplates\Importer\Mapping\FileRule;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;

/**
 * `assets` (contract §6): enforces assets.yaml for every file the site ships
 * and writes it —
 * - images of File rules → WebP fixtures in Resources/Private/Fixtures/<Theme>/
 * - url() targets of the theme CSS (fonts, backgrounds) and images inside the
 *   layout chrome → Resources/Public/Themes/<Theme>/{Fonts,Images}/
 * - assets.yaml rows of kind `licence` (OFL texts) → …/Fonts/
 * and rewrites the image references in the documents to EXT: paths (the
 * snapshot path stays in data-webcon-source). Section images no File rule
 * claims are reported, not shipped.
 */
final class AssetsFilter implements TemplateFilter
{
    /** @var array<string, AssetTarget> source → target, for this run */
    private array $targets = [];

    public function id(): string
    {
        return 'assets';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        $this->targets = [];
        $this->sections($document, $context);
        $this->pages($document, $context);
        $this->chrome($document, $context);
        $this->stylesheets($context);
        foreach ($context->manifest->all() as $record) {
            if ($record->kind === 'licence' && $record->ships()) {
                $this->ship($record->source, 'licence', $context, 'assets.yaml licence text');
            }
            // Derived files (Snapshot::absolute) have no element to claim them: every shipping
            // row ships, and the mapping references the fixture by its path (literal files).
            if (str_starts_with($record->source, 'derived/') && $record->kind !== 'licence' && $record->ships()) {
                $this->ship($record->source, $record->kind === 'content' ? 'content' : 'chrome', $context, 'assets.yaml derived file');
            }
        }
        $context->report->count($this->id(), 'files shipped', count($this->targets));
        $context->report->note($this->id(), sprintf('image engine: %s', $context->converter->engine()));
    }

    private function sections(ImportDocument $document, FilterContext $context): void
    {
        foreach (Extraction::usedSections($context) as $section) {
            $root = Extraction::sectionRoot($document, $section);
            if ($root === null) {
                continue;
            }
            $claimed = [];
            foreach ($section->files as $rule) {
                $this->files($root, $rule, $section->route, $context, 'section ' . $section->key, $claimed);
            }
            foreach ($section->collections as $collection) {
                $this->collection($root, $collection, $section->route, $context, 'section ' . $section->key, $claimed);
            }
            foreach (Extraction::allImages($root) as $image) {
                if (!in_array($image['element'], $claimed, true) && !str_starts_with($image['url'], 'EXT:')) {
                    $source = Extraction::sourceOf($image, $context->snapshot, $section->route);
                    if ($source !== null) {
                        $context->report->warn($this->id(), sprintf('section %s: image %s is not claimed by a File rule (map it under files:, or drop it).', $section->key, $source));
                    }
                }
            }
        }
    }

    /**
     * Page file fields (`files:` on a page, e.g. an article's `media` cover), read from the
     * page's own route.
     */
    private function pages(ImportDocument $document, FilterContext $context): void
    {
        foreach ($context->mapping->allPages() as $page) {
            $route = $page->route ?? $context->mapping->route;
            if ($page->files === [] || !$context->snapshot->hasRoute($route)) {
                continue;
            }
            $root = $document->document($route)->documentElement;
            if ($root === null) {
                continue;
            }
            $claimed = [];
            foreach ($page->files as $rule) {
                $this->files($root, $rule, $route, $context, 'page ' . $page->key, $claimed);
            }
        }
    }

    /**
     * @param list<\Dom\Element> $claimed
     */
    private function collection(\Dom\Element $scope, CollectionRule $rule, string $route, FilterContext $context, string $where, array &$claimed): void
    {
        foreach (Extraction::collectionElements($scope, $rule) as $item) {
            foreach ($rule->files as $file) {
                $this->files($item, $file, $route, $context, $where . ' ' . $rule->name, $claimed);
            }
            foreach ($rule->collections as $child) {
                $this->collection($item, $child, $route, $context, $where . ' ' . $rule->name, $claimed);
            }
        }
    }

    /**
     * @param list<\Dom\Element> $claimed
     */
    private function files(\Dom\Element $scope, FileRule $rule, string $route, FilterContext $context, string $where, array &$claimed): void
    {
        foreach (Extraction::fileElements($scope, $rule) as $element) {
            $image = Extraction::imageOf($element);
            if ($image === null) {
                $context->report->error($this->id(), sprintf('%s file %s: "%s" has no image.', $where, $rule->name, $rule->select));
                continue;
            }
            $claimed[] = $image['element'];
            foreach (Query::all($element, 'img') as $nested) {
                $claimed[] = $nested;
            }
            $source = Extraction::sourceOf($image, $context->snapshot, $route);
            if ($source === null) {
                $context->report->error($this->id(), sprintf('%s file %s: %s is not in the snapshot.', $where, $rule->name, $image['url']));
                continue;
            }
            $target = $this->ship($source, 'content', $context, $where);
            if ($target !== null) {
                $this->rewrite($image['element'], $source, $target);
            }
        }
    }

    private function chrome(ImportDocument $document, FilterContext $context): void
    {
        foreach (['header', 'menu', 'footer'] as $part) {
            $selector = $context->mapping->layout[$part];
            if ($selector === null) {
                continue;
            }
            $root = Query::one($document->document($context->mapping->route), $selector);
            if ($root === null) {
                continue;
            }
            foreach (Extraction::allImages($root) as $image) {
                $source = Extraction::sourceOf($image, $context->snapshot, $context->mapping->route);
                if ($source === null) {
                    continue;
                }
                $target = $this->ship($source, 'chrome', $context, 'layout ' . $part);
                if ($target !== null) {
                    $this->rewrite($image['element'], $source, $target);
                }
            }
        }
    }

    private function stylesheets(FilterContext $context): void
    {
        $sheets = [];
        foreach (CssSources::stylesheets($context->snapshot, $context->mapping) as $sheet) {
            $sheets[] = ['origin' => $sheet['origin'], 'css' => $sheet['css']];
        }
        foreach ([...$sheets, ...CssSources::fontFaces($context->snapshot, $context->mapping)] as $sheet) {
            foreach (CssTools::urls($sheet['css']) as $url) {
                $source = $context->snapshot->resolve($url, $sheet['origin']);
                if ($source === null) {
                    if ($context->snapshot->isOwnUrl($url)) {
                        $context->report->warn($this->id(), sprintf('CSS %s: url(%s) is not in the snapshot.', $sheet['origin'], $url));
                    }
                    continue;
                }
                $kind = in_array(strtolower(pathinfo($source, PATHINFO_EXTENSION)), ['woff2', 'woff', 'ttf', 'otf'], true) ? 'font' : 'chrome';
                $this->ship($source, $kind, $context, 'CSS ' . $sheet['origin']);
            }
        }
    }

    /**
     * Licence gate + write for one source. Returns null when the gate failed.
     */
    private function ship(string $source, string $usage, FilterContext $context, string $where): ?AssetTarget
    {
        $key = $source . '|' . $usage;
        if (isset($this->targets[$key])) {
            return $this->targets[$key];
        }
        $info = $context->snapshot->info($source);
        $sha = $info['sha256'] ?? (string)hash_file('sha256', $context->snapshot->absolute($source));
        $problems = $context->manifest->check($source, $sha, $context->template->templateDir());
        if ($problems !== []) {
            foreach ($problems as $problem) {
                $context->report->error($this->id(), $where . ': ' . $problem);
            }

            return null;
        }
        $target = $context->assets->target($source, $usage);
        $this->targets[$key] = $target;
        if ($target->convert && ($existing = $context->writer->planned($target->target)) !== null) {
            // Content-addressed name: same name, same source bytes — no re-encode.
            $context->writer->write($target->target, $existing, OutputWriter::DATA, $this->id());

            return $target;
        }
        if ($context->options->dryRun && $target->convert) {
            $context->writer->pending($target->target, (int)filesize($target->sourceFile), $this->id());
            $context->report->count($this->id(), 'images to convert');

            return $target;
        }
        if ($target->convert) {
            $converted = $context->converter->toWebp($target->sourceFile);
            $context->writer->write($target->target, $converted['bytes'], OutputWriter::DATA, $this->id());
            $context->report->count($this->id(), $converted['reencoded'] ? 'images re-encoded' : 'images kept byte-identical');

            return $target;
        }
        $context->writer->write($target->target, (string)file_get_contents($target->sourceFile), OutputWriter::DATA, $this->id());

        return $target;
    }

    private function rewrite(\Dom\Element $element, string $source, AssetTarget $target): void
    {
        $name = Query::name($element);
        $element->setAttribute(Extraction::SOURCE_ATTRIBUTE, $source);
        if ($name === 'img' || $name === 'source') {
            $element->setAttribute('src', $target->extPath());
            $element->removeAttribute('srcset');
            $element->removeAttribute('sizes');
            $picture = $element->parentElement;
            if ($name === 'img' && $picture !== null && Query::name($picture) === 'picture') {
                foreach (Query::all($picture, 'source') as $alternative) {
                    $alternative->remove();
                }
            }
        } elseif ($name === 'image') {
            $element->setAttribute('href', $target->extPath());
        } elseif ($element->hasAttribute('style')) {
            $element->setAttribute('style', CssTools::rewriteUrls((string)$element->getAttribute('style'), static fn(string $url): string => $target->extPath()));
        }
    }
}
