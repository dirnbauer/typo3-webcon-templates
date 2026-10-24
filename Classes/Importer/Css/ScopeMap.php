<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Css;

use Webconsulting\WebconTemplates\Importer\Dom\Query;

/**
 * Astro scope ids → stable component names (contract §4/§6 `scope`):
 * `data-astro-cid-fzpbxy5g` → `data-tpl-nav-link` in HTML and CSS, so upstream
 * hash churn never shows up as a diff. Names come from mapping `scope.names`,
 * else the first class of the first element carrying the id.
 *
 * Built once from the pristine snapshot documents, then shared by the scope
 * filter (HTML) and the css filter (selectors).
 */
final class ScopeMap
{
    /** JS module hooks of contract §10: a component must not shadow them. */
    private const array RESERVED = ['reveal', 'menu', 'slider', 'tabs', 'filter', 'lightbox', 'theme', 'toggle', 'template', 'fixture'];

    /**
     * @param array<string, string> $names hash → component name
     */
    public function __construct(private readonly array $names) {}

    /**
     * @param iterable<\Dom\HTMLDocument> $documents
     * @param array<string, string> $overrides hash → name from mapping.yaml
     */
    public static function build(iterable $documents, array $overrides = []): self
    {
        $names = [];
        $used = array_flip(array_values($overrides));
        foreach ($documents as $document) {
            foreach (Query::all($document, '*') as $element) {
                foreach ($element->attributes as $attribute) {
                    if (!str_starts_with($attribute->name, 'data-astro-cid-')) {
                        continue;
                    }
                    $hash = substr($attribute->name, strlen('data-astro-cid-'));
                    if (isset($names[$hash])) {
                        continue;
                    }
                    if (isset($overrides[$hash])) {
                        $names[$hash] = $overrides[$hash];
                        continue;
                    }
                    $class = trim(explode(' ', trim((string)$element->getAttribute('class')))[0] ?? '');
                    $candidate = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $class !== '' ? $class : Query::name($element)), '-'));
                    if ($candidate === '' || in_array($candidate, self::RESERVED, true)) {
                        $candidate = ($candidate !== '' ? $candidate : 'c') . '-c';
                    }
                    $name = $candidate;
                    for ($n = 2; isset($used[$name]); $n++) {
                        $name = $candidate . '-' . $n;
                    }
                    $used[$name] = true;
                    $names[$hash] = $name;
                }
            }
        }
        ksort($names);

        return new self($names);
    }

    /**
     * @return array<string, string>
     */
    public function names(): array
    {
        return $this->names;
    }

    /** Renames scope attributes/classes on $root and all descendants. Returns the number of renames. */
    public function renameElements(\Dom\Element|\Dom\Document $root): int
    {
        $count = 0;
        $elements = Query::all($root, '*');
        if ($root instanceof \Dom\Element) {
            array_unshift($elements, $root);
        }
        foreach ($elements as $element) {
            $rename = [];
            foreach ($element->attributes as $attribute) {
                if (str_starts_with($attribute->name, 'data-astro-cid-')) {
                    $rename[] = $attribute->name;
                }
            }
            foreach ($rename as $name) {
                $hash = substr($name, strlen('data-astro-cid-'));
                $element->removeAttribute($name);
                $element->setAttribute('data-tpl-' . ($this->names[$hash] ?? $hash), '');
                $count++;
            }
            $class = (string)$element->getAttribute('class');
            if ($class !== '' && str_contains($class, 'astro-')) {
                $tokens = preg_split('/\s+/', trim($class)) ?: [];
                $kept = [];
                foreach ($tokens as $token) {
                    if (preg_match('/^astro-([a-z0-9]{8})$/', $token, $m) === 1 && isset($this->names[$m[1]])) {
                        $element->setAttribute('data-tpl-' . $this->names[$m[1]], '');
                        $count++;
                        continue;
                    }
                    $kept[] = $token;
                }
                $kept === [] ? $element->removeAttribute('class') : $element->setAttribute('class', implode(' ', $kept));
            }
        }

        return $count;
    }

    /** Renames scope selectors in a stylesheet: `[data-astro-cid-x]` and `.astro-x`. */
    public function renameCss(string $css): string
    {
        $css = (string)preg_replace_callback(
            '/\[data-astro-cid-([a-z0-9]+)\]/i',
            fn(array $m): string => '[data-tpl-' . ($this->names[$m[1]] ?? $m[1]) . ']',
            $css,
        );

        return (string)preg_replace_callback(
            '/\.astro-([a-z0-9]{8})\b/',
            fn(array $m): string => isset($this->names[$m[1]]) ? '[data-tpl-' . $this->names[$m[1]] . ']' : $m[0],
            $css,
        );
    }
}
