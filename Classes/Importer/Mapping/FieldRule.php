<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * How one scalar field gets its value: a CSS selector (relative to the section,
 * item or document), an attribute, or a literal `value`.
 *
 *   header: 'h1'                                   shorthand for {select: h1}
 *   header: {select: 'h1', accent: true, lines: true}   <em> → *word*, child blocks → |
 *   address: {select: '.where p', multiline: true}      <br> → newline
 *   bodytext: {select: '.copy', html: true}             sanitised inline HTML (RTE)
 *   cta_link: {select: 'a.cta', attr: href}             link fields get {{page:…}} placeholders
 *   badge_text: {select: '.frame span', all: true, join: ' / '}
 *   note: {value: 'Literal text'}
 *   tone: {select: ':scope', attr: class, map: {solid: accent}}   class token → select value
 *   kicker: {select: '.tx-index button', parallel: true}   (collection items only) the n-th match
 *                                                            in the collection's parent for the n-th item
 */
final readonly class FieldRule
{
    /**
     * @param list<array{from: string, to: string}> $replace literal replacements for this field only
     * @param array<string, string> $map whitespace token of the extracted value → field value (first hit wins)
     */
    public function __construct(
        public string $name,
        public ?string $select = null,
        public ?string $attr = null,
        public ?string $value = null,
        public bool $accent = false,
        public bool $lines = false,
        public bool $multiline = false,
        public bool $html = false,
        public bool $all = false,
        public string $join = ' ',
        public bool $optional = false,
        public ?string $default = null,
        public array $replace = [],
        public bool $link = false,
        public bool $raw = false,
        public array $map = [],
        public bool $parallel = false,
    ) {}

    /** Link fields hold URLs or placeholders: no typography rules, link resolver instead. */
    public function isLink(): bool
    {
        return $this->link || in_array($this->name, ['link', 'cta_link', 'secondary_link'], true) || str_ends_with($this->name, '_link');
    }
}
