<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Dom;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * querySelector helpers for Dom\HTMLDocument (PHP 8.4+, lexbor).
 *
 * lexbor rejects `:scope`, which mapping selectors need for "direct children of
 * this section" (`:scope > h2`). The scope element gets a temporary marker
 * attribute and `:scope` becomes an attribute selector.
 */
final class Query
{
    private const string MARKER = 'data-webcon-import-scope';

    /**
     * @return list<\Dom\Element>
     */
    public static function all(\Dom\Element|\Dom\Document $root, string $selector): array
    {
        $selector = trim($selector);
        if ($selector === ':scope') {
            return $root instanceof \Dom\Element ? [$root] : [];
        }
        $marked = false;
        if (str_contains($selector, ':scope')) {
            if (!$root instanceof \Dom\Element) {
                throw new ImporterException(sprintf('Selector "%s": :scope needs an element context.', $selector), 1792100501);
            }
            $root->setAttribute(self::MARKER, '');
            $marked = true;
            $selector = str_replace(':scope', '[' . self::MARKER . ']', $selector);
        }
        try {
            $list = $root->querySelectorAll($selector);
        } catch (\DOMException $exception) {
            throw new ImporterException(sprintf('Invalid selector "%s": %s', $selector, $exception->getMessage()), 1792100502, $exception);
        } finally {
            if ($marked && $root instanceof \Dom\Element) {
                $root->removeAttribute(self::MARKER);
            }
        }
        $out = [];
        foreach ($list as $node) {
            if ($node instanceof \Dom\Element) {
                $out[] = $node;
            }
        }

        return $out;
    }

    public static function one(\Dom\Element|\Dom\Document $root, string $selector): ?\Dom\Element
    {
        return self::all($root, $selector)[0] ?? null;
    }

    /** Replaces an element by its children. */
    public static function unwrap(\Dom\Element $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }
        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $element->remove();
    }

    /** Lower-case element name for HTML, the adjusted name for SVG/MathML. */
    public static function name(\Dom\Element $element): string
    {
        return $element->namespaceURI === 'http://www.w3.org/1999/xhtml' || $element->namespaceURI === null
            ? strtolower($element->localName)
            : $element->localName;
    }
}
