<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Fluid;

use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Filter\Extraction;
use Webconsulting\WebconTemplates\Importer\Mapping\CollectionRule;
use Webconsulting\WebconTemplates\Importer\Mapping\FieldRule;
use Webconsulting\WebconTemplates\Importer\Mapping\FileRule;
use Webconsulting\WebconTemplates\Importer\Mapping\SectionRule;

/**
 * First-draft Fluid for a mapped section (`--write-templates`): the upstream
 * markup verbatim, with the mapped leaves replaced by Fluid ("holes"):
 * - text fields → `{data -> f:render.text(field: 'header')}` (Visual Editor)
 * - RTE fields → `<f:format.html>{data.bodytext}</f:format.html>`
 * - link fields → `{f:uri.typolink(parameter: data.cta_link.url)}` on href
 * - File fields → `<f:for each="{data.image}" as="file"><f:image …/></f:for>`
 * - collections → `<f:for each="{data.webcon_items}" as="item">` around the first item
 * Everything else is static and brace-escaped by FluidSerializer.
 */
final class DraftBuilder
{
    private const array ITEM_VARIABLES = [
        'webcon_items' => 'item',
        'webcon_facts' => 'fact',
        'facts' => 'fact',
        'links' => 'link',
        'features' => 'feature',
    ];

    private const array IMAGE_ATTRIBUTES = ['class', 'loading', 'decoding', 'fetchpriority', 'aria-hidden', 'style'];

    public function section(SectionRule $section, \Dom\Element $root): string
    {
        $clone = $root->cloneNode(true);
        if (!$clone instanceof \Dom\Element) {
            return '';
        }
        $serializer = new FluidSerializer();
        $this->holes($clone, 'data', $section->fields, $section->files, $section->collections, $serializer);
        foreach (Query::all($clone, '[' . Extraction::SOURCE_ATTRIBUTE . ']') as $element) {
            $element->removeAttribute(Extraction::SOURCE_ATTRIBUTE);
        }
        if ($clone->hasAttribute(Extraction::SOURCE_ATTRIBUTE)) {
            $clone->removeAttribute(Extraction::SOURCE_ATTRIBUTE);
        }

        return $serializer->serialize($clone);
    }

    /** Static markup (chrome organisms): brace-escaped, no holes. */
    public function staticMarkup(\Dom\Element $root): string
    {
        $clone = $root->cloneNode(true);
        if (!$clone instanceof \Dom\Element) {
            return '';
        }
        foreach (Query::all($clone, '[' . Extraction::SOURCE_ATTRIBUTE . ']') as $element) {
            $element->removeAttribute(Extraction::SOURCE_ATTRIBUTE);
        }

        return (new FluidSerializer())->serialize($clone);
    }

    /**
     * @param list<FieldRule> $fields
     * @param list<FileRule> $files
     * @param list<CollectionRule> $collections
     */
    private function holes(\Dom\Element $scope, string $variable, array $fields, array $files, array $collections, FluidSerializer $serializer): void
    {
        // Attribute holes first: a link and its label often share one <a>.
        usort($fields, static fn(FieldRule $a, FieldRule $b): int => ($a->attr === null ? 1 : 0) <=> ($b->attr === null ? 1 : 0));
        foreach ($fields as $rule) {
            if ($rule->select === null) {
                continue;
            }
            $matches = Query::all($scope, $rule->select);
            if ($matches === []) {
                continue;
            }
            $target = array_shift($matches);
            if ($rule->all) {
                foreach ($matches as $extra) {
                    $extra->remove();
                }
            }
            $expression = $variable . '.' . $rule->name;
            if ($rule->attr !== null) {
                $value = $rule->isLink() ? '{f:uri.typolink(parameter: ' . $expression . '.url)}' : '{' . $expression . '}';
                $target->setAttribute($rule->attr, $serializer->hole($value));
                continue;
            }
            if ($rule->isLink()) {
                $target->setAttribute('href', $serializer->hole('{f:uri.typolink(parameter: ' . $expression . '.url)}'));
                continue;
            }
            $fluid = $rule->html
                ? '<f:format.html>{' . $expression . '}</f:format.html>'
                : '{' . $variable . ' -> f:render.text(field: \'' . $rule->name . '\')}';
            $this->fillText($target, $serializer->hole($fluid));
        }

        foreach ($files as $rule) {
            $elements = Extraction::fileElements($scope, $rule);
            if ($elements === []) {
                continue;
            }
            $first = array_shift($elements);
            foreach ($elements as $extra) {
                $extra->remove();
            }
            $image = Extraction::imageOf($first);
            if ($image === null) {
                continue;
            }
            $element = $image['element'];
            $collection = $variable . '.' . $rule->name;
            if (Query::name($element) === 'img') {
                $attributes = '';
                foreach (self::IMAGE_ATTRIBUTES as $name) {
                    if ($element->hasAttribute($name)) {
                        $attributes .= ' ' . $name . '="' . FluidSerializer::escapeAttribute((string)$element->getAttribute($name)) . '"';
                    }
                }
                $tag = '<f:for each="{' . $collection . '}" as="file"' . ($rule->all ? '' : ' iteration="fileIterator"') . '>'
                    . ($rule->all ? '' : '<f:if condition="{fileIterator.isFirst}">')
                    . '<f:image image="{file}" alt="{file.alternative}"' . $attributes . ' />'
                    . ($rule->all ? '' : '</f:if>')
                    . '</f:for>';
                $element->replaceWith($element->ownerDocument?->createTextNode($serializer->hole($tag)) ?? '');
            } elseif ($element->hasAttribute('style')) {
                $style = (string)preg_replace('/url\([^)]*\)/', 'url(' . $serializer->hole('{f:uri.image(image: ' . $collection . '.0)}') . ')', (string)$element->getAttribute('style'));
                $element->setAttribute('style', $style);
            }
        }

        foreach ($collections as $rule) {
            $items = Extraction::collectionElements($scope, $rule);
            if ($items === []) {
                continue;
            }
            $units = array_map(fn(\Dom\Element $item): \Dom\Element => $this->repeatUnit($item, $scope), $items);
            $first = array_shift($items);
            $firstUnit = array_shift($units);
            foreach ($units as $extra) {
                $this->removeWithSpace($extra);
            }
            $as = self::ITEM_VARIABLES[$rule->name] ?? 'item';
            if ($as === $variable) {
                $as .= 'Child';
            }
            $this->holes($first, $as, $rule->fields, $rule->files, $rule->collections, $serializer);
            $document = $first->ownerDocument;
            if ($document === null) {
                continue;
            }
            $firstUnit->before($document->createTextNode($serializer->hole('<f:for each="{' . $variable . '.' . $rule->name . '}" as="' . $as . '" iteration="' . $as . 'Iterator">')));
            $firstUnit->after($document->createTextNode($serializer->hole('</f:for>')));
        }
    }

    /**
     * Puts a text hole where the text is: into the single element child that
     * carries it (`<em class="ln"><span>Porcelain</span></em>` keeps its span),
     * next to decorative children (an <a> keeps its arrow <svg>), or instead of
     * all children when the text is spread over several elements.
     */
    private function fillText(\Dom\Element $element, string $hole): void
    {
        $target = $element;
        while (true) {
            $elements = [];
            $text = false;
            foreach ($target->childNodes as $child) {
                if ($child instanceof \Dom\Element) {
                    $elements[] = $child;
                } elseif ($child instanceof \Dom\Text && trim($child->data) !== '') {
                    $text = true;
                }
            }
            if (!$text && count($elements) === 1 && !$this->decorative($elements[0])) {
                $target = $elements[0];
                continue;
            }
            break;
        }
        $decorative = [];
        $other = false;
        foreach ($target->childNodes as $child) {
            if ($child instanceof \Dom\Element) {
                $this->decorative($child) ? $decorative[] = $child : $other = true;
            }
        }
        if ($other || $decorative === []) {
            $target->replaceChildren($hole);

            return;
        }
        // Text plus decorative icons: replace only the text, keep the icons in place.
        $placed = false;
        foreach (iterator_to_array($target->childNodes) as $child) {
            if ($child instanceof \Dom\Text && trim($child->data) !== '') {
                if ($placed) {
                    $child->remove();
                    continue;
                }
                $child->data = $hole;
                $placed = true;
            }
        }
        if (!$placed) {
            $target->prepend($hole);
        }
    }

    private function decorative(\Dom\Element $element): bool
    {
        $name = Query::name($element);

        return $name === 'svg' || $name === 'img' || $element->getAttribute('aria-hidden') === 'true' && trim((string)$element->textContent) === '';
    }

    /**
     * The element that repeats per item: the item itself, or its wrapper when
     * the wrapper holds nothing else and repeats as a sibling (`<li><a>…</a></li>`).
     */
    private function repeatUnit(\Dom\Element $item, \Dom\Element $scope): \Dom\Element
    {
        $unit = $item;
        while (($parent = $unit->parentElement) !== null && $parent !== $scope && $parent->childElementCount === 1) {
            $siblingSameTag = false;
            foreach ([$parent->previousElementSibling, $parent->nextElementSibling] as $sibling) {
                if ($sibling !== null && Query::name($sibling) === Query::name($parent)) {
                    $siblingSameTag = true;
                }
            }
            if (!$siblingSameTag) {
                break;
            }
            $unit = $parent;
        }

        return $unit;
    }

    private function removeWithSpace(\Dom\Element $element): void
    {
        $previous = $element->previousSibling;
        if ($previous instanceof \Dom\Text && trim($previous->data) === '') {
            $previous->remove();
        }
        $element->remove();
    }
}
