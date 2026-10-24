<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Format;

/**
 * Renders the accent markers editors type into plain headline fields:
 * `*word*` becomes `<em class="accent">word</em>`, after the text is escaped.
 *
 * ```html
 *   {data.header -> tpl:format.accent()}
 *   {data.header -> tpl:format.accent(tag: 'span', class: 'odera-hero__accent')}
 *   {data.header -> tpl:format.accent() -> tpl:format.lines()}
 *   <tpl:format.accent value="{item.title}" class=""/>
 * ```
 *
 * "Smiles, planned *by hand*" → `Smiles, planned <em class="accent">by hand</em>`.
 * A marker pair may hold several words but no line marker of its own; it must
 * start and end next to a non-space character, so "5 * 3" stays as typed.
 * Write `\*` for a literal asterisk. For attributes and other plain-text
 * contexts use tpl:format.plain, which drops the markers instead.
 */
final class AccentViewHelper extends AbstractMarkerViewHelper
{
    private const PATTERN = '/(?<!\\\\)\*(?=[^\s*])(.+?)(?<=[^\s\\\\])\*/su';

    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'mixed', 'Text with *accent* markers; a plain string is escaped first', false, null);
        $this->registerArgument('tag', 'string', 'Element rendered around each accent: em, i, strong, b, mark, span, small or u', false, 'em');
        $this->registerArgument('class', 'string', 'Class attribute of the accent element; empty for none', false, 'accent');
    }

    protected function transform(string $escapedText): string
    {
        [$open, $close] = $this->wrapperTags((string)$this->arguments['tag'], (string)$this->arguments['class']);
        $result = preg_replace_callback(
            self::PATTERN,
            static fn(array $match): string => $open . $match[1] . $close,
            $escapedText
        );
        return str_replace('\\*', '*', $result ?? $escapedText);
    }
}
