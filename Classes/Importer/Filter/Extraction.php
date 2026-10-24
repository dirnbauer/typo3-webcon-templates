<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Css\CssTools;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Mapping\CollectionRule;
use Webconsulting\WebconTemplates\Importer\Mapping\FileRule;
use Webconsulting\WebconTemplates\Importer\Mapping\SectionRule;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;

/**
 * Shared lookups of the assets, text and fluid filters: section roots,
 * collection elements and the image behind a File rule.
 */
final class Extraction
{
    /** Set by the assets filter on rewritten images: the snapshot path they came from. */
    public const string SOURCE_ATTRIBUTE = 'data-webcon-source';

    /**
     * The section's root element, after its `drop` selectors (idempotent).
     */
    public static function sectionRoot(ImportDocument $document, SectionRule $section): ?\Dom\Element
    {
        $root = Query::one($document->document($section->route), $section->select);
        if ($root === null) {
            return null;
        }
        foreach ($section->drop as $selector) {
            foreach (Query::all($root, $selector) as $element) {
                $element->remove();
            }
        }

        return $root;
    }

    /**
     * @return list<\Dom\Element>
     */
    public static function collectionElements(\Dom\Element $scope, CollectionRule $rule): array
    {
        if ($rule->select === null) {
            return [];
        }
        $elements = Query::all($scope, $rule->select);

        return $rule->limit !== null ? array_slice($elements, 0, $rule->limit) : $elements;
    }

    /**
     * @return list<\Dom\Element> elements matched by a File rule
     */
    public static function fileElements(\Dom\Element $scope, FileRule $rule): array
    {
        $elements = Query::all($scope, $rule->select);
        if (!$rule->all) {
            $elements = array_slice($elements, 0, 1);
        }

        return $rule->limit !== null ? array_slice($elements, 0, $rule->limit) : $elements;
    }

    /**
     * The image URL an element stands for: <img> src (or its pre-rewrite
     * source), the best <source> srcset candidate, a nested <img>, an SVG
     * <image>, or the first url() of a style attribute.
     *
     * @return array{url: string, element: \Dom\Element, source?: string}|null
     */
    public static function imageOf(\Dom\Element $element): ?array
    {
        $name = Query::name($element);
        if ($element->hasAttribute(self::SOURCE_ATTRIBUTE)) {
            return ['url' => (string)$element->getAttribute(self::SOURCE_ATTRIBUTE), 'element' => $element, 'source' => (string)$element->getAttribute(self::SOURCE_ATTRIBUTE)];
        }
        if ($name === 'img') {
            $srcset = (string)$element->getAttribute('srcset');
            $best = $srcset !== '' ? self::bestCandidate($srcset) : null;

            return ['url' => $best ?? (string)$element->getAttribute('src'), 'element' => $element];
        }
        if ($name === 'source') {
            $best = self::bestCandidate((string)$element->getAttribute('srcset'));

            return $best !== null ? ['url' => $best, 'element' => $element] : null;
        }
        if ($name === 'image') {
            $href = $element->getAttribute('href') ?? $element->getAttribute('xlink:href');

            return $href !== null ? ['url' => $href, 'element' => $element] : null;
        }
        $style = (string)$element->getAttribute('style');
        if ($style !== '' && ($urls = CssTools::urls($style)) !== []) {
            return ['url' => $urls[0], 'element' => $element];
        }
        $img = Query::one($element, 'img');

        return $img !== null ? self::imageOf($img) : null;
    }

    /**
     * Every image reference below $scope (img, source, svg image, style url()).
     *
     * @return list<array{url: string, element: \Dom\Element, source?: string}>
     */
    public static function allImages(\Dom\Element $scope): array
    {
        $out = [];
        foreach (Query::all($scope, 'img, image, [style*="url("]') as $element) {
            $image = self::imageOf($element);
            if ($image !== null && $image['url'] !== '' && !str_starts_with($image['url'], 'data:')) {
                $out[] = $image;
            }
        }

        return $out;
    }

    /**
     * Snapshot path of an image found by imageOf(): the recorded source of an
     * already rewritten element, else the URL resolved against the route.
     *
     * @param array{url: string, element: \Dom\Element, source?: string} $image
     */
    public static function sourceOf(array $image, Snapshot $snapshot, string $route): ?string
    {
        return $image['source'] ?? $snapshot->resolve($image['url'], $route);
    }

    /** Largest candidate of a srcset (w descriptors beat x descriptors). */
    public static function bestCandidate(string $srcset): ?string
    {
        $best = null;
        $bestWeight = -1.0;
        foreach (preg_split('/,\s+(?=\S)/', trim($srcset)) ?: [] as $part) {
            $bits = preg_split('/\s+/', trim($part)) ?: [];
            $url = $bits[0] ?? '';
            if ($url === '') {
                continue;
            }
            $descriptor = $bits[1] ?? '1x';
            $value = (float)$descriptor;
            $weight = str_ends_with($descriptor, 'w') ? $value : $value * 10000;
            if ($weight > $bestWeight) {
                $best = $url;
                $bestWeight = $weight;
            }
        }

        return $best;
    }

    /**
     * Sections in page order (each once) — the sections the site actually uses.
     *
     * @return list<SectionRule>
     */
    public static function usedSections(FilterContext $context): array
    {
        $used = [];
        foreach ($context->mapping->allPages() as $page) {
            foreach ($page->content as $ref) {
                if ($ref->section !== null && !isset($used[$ref->section])) {
                    $used[$ref->section] = $context->mapping->section($ref->section);
                }
            }
        }

        return array_values($used);
    }
}
