<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Fluid;

use Webconsulting\WebconTemplates\Importer\Dom\Query;

/**
 * DOM → Fluid 5 template source (contract §6 `fluid`, research "F16").
 *
 * Fluid evaluates brace groups in static text, attributes and even HTML
 * comments, so the importer never emits upstream markup through saveHtml():
 * - `{` / `}` in text and attribute values become `&#123;` / `&#125;`
 * - script/style bodies are wrapped in CDATA (`]]>` and `{{{` split)
 * - comments are dropped (TYPO3SEARCH markers kept)
 * - holes: text tokens `\u{E000}n\u{E001}` are replaced by raw Fluid afterwards
 *
 * Emitted Fluid is never re-parsed as HTML (lexbor would lowercase ViewHelper
 * and argument names), so holes are the only way Fluid syntax enters.
 */
final class FluidSerializer
{
    public const string HOLE_OPEN = "\u{E000}";
    public const string HOLE_CLOSE = "\u{E001}";

    private const array VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
    private const array RAW_TEXT = ['script', 'style', 'xmp', 'iframe', 'noembed', 'noframes'];

    /** @var list<string> */
    private array $holes = [];

    /** Registers raw Fluid and returns the token that stands for it in the DOM. */
    public function hole(string $fluid): string
    {
        $this->holes[] = $fluid;

        return self::HOLE_OPEN . (count($this->holes) - 1) . self::HOLE_CLOSE;
    }

    public function serialize(\Dom\Node $node): string
    {
        return $this->fill($this->node($node));
    }

    /**
     * @param iterable<\Dom\Node> $nodes
     */
    public function serializeChildren(iterable $nodes): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $out .= $this->node($node);
        }

        return $this->fill($out);
    }

    /** Brace-safe text (a DOM text value) for Fluid source. */
    public static function escapeText(string $text): string
    {
        return self::braces(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    }

    /** Brace-safe attribute value (a DOM attribute value) for Fluid source. */
    public static function escapeAttribute(string $value): string
    {
        return self::braces(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    }

    /** CDATA body for script/style: Fluid strips the markers and prints the content literally. */
    public static function cdata(string $content): string
    {
        if ($content === '') {
            return '';
        }
        $content = str_replace(']]>', ']]]]><![CDATA[>', $content);
        // Only {{{expr}}} is evaluated inside CDATA: break every triple brace.
        $content = str_replace('{{{', '{{]]><![CDATA[{', $content);

        return '<![CDATA[' . $content . ']]>';
    }

    private static function braces(string $text): string
    {
        return str_replace(['{', '}'], ['&#123;', '&#125;'], $text);
    }

    private function node(\Dom\Node $node): string
    {
        if ($node instanceof \Dom\Text) {
            return str_replace("\u{00A0}", '&nbsp;', self::escapeText($node->data));
        }
        if ($node instanceof \Dom\Comment) {
            $data = trim($node->data);

            return in_array($data, ['TYPO3SEARCH_begin', 'TYPO3SEARCH_end'], true) ? '<!--' . $data . '-->' : '';
        }
        if ($node instanceof \Dom\Element) {
            return $this->element($node);
        }
        if ($node instanceof \Dom\Document || $node instanceof \Dom\DocumentFragment) {
            $out = '';
            foreach ($node->childNodes as $child) {
                $out .= $this->node($child);
            }

            return $out;
        }

        return '';
    }

    private function element(\Dom\Element $element): string
    {
        $name = Query::name($element);
        $html = '<' . $name;
        foreach ($element->attributes as $attribute) {
            $value = $attribute->value;
            $html .= ' ' . $attribute->name . ($value === '' ? '' : '="' . self::escapeAttribute($value) . '"');
        }
        if (in_array($name, self::VOID, true) && $element->namespaceURI === 'http://www.w3.org/1999/xhtml') {
            return $html . '>';
        }
        if ($element->namespaceURI !== 'http://www.w3.org/1999/xhtml' && $element->firstChild === null) {
            return $html . '/>';
        }
        $html .= '>';
        if (in_array($name, self::RAW_TEXT, true)) {
            return $html . self::cdata((string)$element->textContent) . '</' . $name . '>';
        }
        $children = $element->childNodes;
        if ($name === 'template' && $element->firstChild === null && $element->innerHTML !== '') {
            // lexbor keeps <template> contents in a separate fragment.
            $holder = $element->ownerDocument?->createElement('div');
            if ($holder !== null) {
                $holder->innerHTML = $element->innerHTML;
                $children = $holder->childNodes;
            }
        }
        foreach ($children as $child) {
            $html .= $this->node($child);
        }

        return $html . '</' . $name . '>';
    }

    private function fill(string $source): string
    {
        return (string)preg_replace_callback(
            '/' . self::HOLE_OPEN . '(\d+)' . self::HOLE_CLOSE . '/u',
            fn(array $m): string => $this->holes[(int)$m[1]] ?? '',
            $source,
        );
    }
}
