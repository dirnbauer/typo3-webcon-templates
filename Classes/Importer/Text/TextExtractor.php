<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Text;

use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Mapping\FieldRule;

/**
 * DOM → field strings, with the accent conventions of contract §4:
 * `<em>word</em>` → `*word*`, block children → `|` separated lines,
 * `<br>` → newline (multiline fields). RTE fields get sanitised inline HTML.
 *
 * A literal `*` (accent mode) or `|` (lines mode) in upstream text is written
 * as `\*` / `\|`, which tpl:format.accent / tpl:format.lines print as the
 * plain character, so a footnote star or a pipe in a price list never turns
 * into an accent or a line break. RTE links keep only safe targets: http(s),
 * mailto:, tel:, relative paths, fragments and {{…}} placeholders; any other
 * scheme (javascript:, data: …) unwraps the link to its text.
 */
final class TextExtractor
{
    private const array SKIP = ['script', 'style', 'template', 'svg', 'noscript', 'button', 'select', 'textarea'];
    private const array ACCENT = ['em', 'i'];
    private const array RTE_KEEP = ['p', 'br', 'em', 'strong', 'b', 'i', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'sup', 'sub', 'small'];
    private const array VOID = ['br'];
    /** http(s), mailto, tel, {{placeholder}}, #fragment, /path, ./ ../ and scheme-less relative hrefs. */
    private const string SAFE_HREF = '~^(?:https?:|mailto:|tel:|\{\{|#|/|\.\.?/|[^:/?#]*(?:[/?#]|$))~i';

    public function extract(\Dom\Element $element, FieldRule $rule): string
    {
        if ($rule->attr !== null) {
            return trim((string)$element->getAttribute($rule->attr));
        }
        if ($rule->html) {
            return $this->html($element);
        }

        return $this->text($element, $rule->accent, $rule->lines, $rule->multiline);
    }

    public function text(\Dom\Element $element, bool $accent = false, bool $lines = false, bool $multiline = false): string
    {
        if ($lines) {
            $parts = [];
            foreach ($element->childNodes as $child) {
                if ($child instanceof \Dom\Element) {
                    if (in_array(Query::name($child), self::SKIP, true)) {
                        continue;
                    }
                    $line = $this->clean($this->walk($child, $accent, $multiline, true), $multiline);
                } elseif ($child instanceof \Dom\Text) {
                    $line = $this->clean($this->literal($child->data, $accent, true), $multiline);
                } else {
                    continue;
                }
                if ($line !== '') {
                    $parts[] = $line;
                }
            }

            return implode('|', $parts);
        }

        return $this->clean($this->walk($element, $accent, $multiline), $multiline);
    }

    /** Sanitised inner HTML for RTE fields: allow-listed tags, only href kept. */
    public function html(\Dom\Element $element): string
    {
        $out = '';
        foreach ($element->childNodes as $child) {
            $out .= $this->htmlNode($child);
        }
        $out = trim((string)preg_replace('/[ \t\r\n\f]+/', ' ', $out));
        // A bare text run gets a paragraph so the RTE sees block content.
        if ($out !== '' && preg_match('/^<(p|ul|ol|h[2-4]|blockquote)\b/', $out) !== 1) {
            $out = '<p>' . $out . '</p>';
        }

        return $out;
    }

    private function walk(\Dom\Node $node, bool $accent, bool $multiline, bool $lines = false): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \Dom\Text) {
                $out .= $this->literal($child->data, $accent, $lines);
                continue;
            }
            if (!$child instanceof \Dom\Element) {
                continue;
            }
            $name = Query::name($child);
            if (in_array($name, self::SKIP, true)) {
                continue;
            }
            if ($name === 'br') {
                $out .= $multiline ? "\n" : ' ';
                continue;
            }
            $inner = $this->walk($child, $accent, $multiline, $lines);
            if (trim($inner) === '' && $child->firstElementChild === null) {
                // An empty element between words is a visual separator (<b></b>, <i></i>).
                $out .= ' ';
                continue;
            }
            if ($accent && in_array($name, self::ACCENT, true) && trim($inner) !== '') {
                // Keep surrounding spaces outside the markers: "planned *by hand*".
                preg_match('/^(\s*)(.*?)(\s*)$/su', $inner, $m);
                $out .= ($m[1] ?? '') . '*' . ($m[2] ?? $inner) . '*' . ($m[3] ?? '');
                continue;
            }
            $out .= $inner;
        }

        return $out;
    }

    private function htmlNode(\Dom\Node $node): string
    {
        if ($node instanceof \Dom\Text) {
            return htmlspecialchars($node->data, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
        }
        if (!$node instanceof \Dom\Element) {
            return '';
        }
        $name = Query::name($node);
        if (in_array($name, self::SKIP, true)) {
            return '';
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $this->htmlNode($child);
        }
        if (!in_array($name, self::RTE_KEEP, true)) {
            return $inner;
        }
        if (in_array($name, self::VOID, true)) {
            return '<' . $name . '>';
        }
        $attributes = '';
        if ($name === 'a') {
            $href = trim((string)$node->getAttribute('href'));
            if ($href === '' || preg_match(self::SAFE_HREF, $href) !== 1) {
                // No target, or one the frontend would have to neutralise: keep the words only.
                return $inner;
            }
            $attributes = ' href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        }

        return '<' . $name . $attributes . '>' . $inner . '</' . $name . '>';
    }

    /** Escapes the marker characters a text node would otherwise turn into markup. */
    private function literal(string $text, bool $accent, bool $lines): string
    {
        if ($accent) {
            $text = str_replace('*', '\\*', $text);
        }
        if ($lines) {
            $text = str_replace('|', '\\|', $text);
        }

        return $text;
    }

    private function clean(string $text, bool $multiline): string
    {
        if ($multiline) {
            $lines = array_map(static fn(string $line): string => trim((string)preg_replace('/[ \t\r\f]+/', ' ', $line)), explode("\n", $text));

            return trim(implode("\n", $lines));
        }

        return trim((string)preg_replace('/[ \t\r\n\f]+/', ' ', $text));
    }
}
