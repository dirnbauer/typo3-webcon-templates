<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * One entry of a page's `content:` list.
 *
 *   - hero                                   an extracted section, key = section key
 *   - {section: faq, key: faq-visit}         the same section again under another key
 *   - {section: hero, as: {variant: page, fields: {header: 'Treatments'}}}   overrides
 *   - {key: credits, ctype: text, generate: imageCredits, fields: {header: Image credits}}
 *   - {key: note, ctype: text, fields: {bodytext: '<p>…</p>'}}               literal element
 */
final readonly class ContentRef
{
    /**
     * @param array<string, mixed> $overrides literal content-entry keys (ctype, layout, fields, files, collections, flexform, …)
     */
    public function __construct(
        public string $key,
        public ?string $section,
        public ?string $variant,
        public array $overrides,
        public ?string $generate,
    ) {}
}
