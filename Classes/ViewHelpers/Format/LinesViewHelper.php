<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Format;

/**
 * Renders the line markers editors type into plain headline fields: every `|`
 * starts a new line, after the text is escaped. Spaces around a marker are
 * dropped.
 *
 * ```html
 *   {data.header -> tpl:format.lines()}                  We cook<br>with the dark<br>and a little fire.
 *   {data.header -> tpl:format.accent() -> tpl:format.lines()}
 *   {data.header -> tpl:format.lines(wrap: 'span', class: 'quell-hero__line')}
 *                                                        <span class="quell-hero__line">Mara</span> <span …>Quell</span>
 *   {data.header -> tpl:format.lines(wrap: 'span', class: 'ln', inner: 'span')}
 *                                                        <span class="ln"><span>Five things</span></span> <span class="ln">…
 *   {data.header -> tpl:format.lines(wrap: 'span', classes: 'c,l,r')}
 *                                                        <span class="c">One</span> <span class="l">…</span> <span class="r">…
 * ```
 *
 * With `wrap`, each line becomes its own element (for split headlines that
 * animate or align per line) and no `<br>` is added; `inner` nests a second,
 * class-less element (lines that rise inside a clipping box), `classes` cycles
 * a comma-separated class list over the lines instead of `class`. Wrapped lines
 * are joined with one space, so the text reads "Five things we do" in the
 * accessible name, reader mode, search snippets and copy/paste (block lines do
 * not show it). Write `\|` for a literal bar. For attributes and other plain-text
 * contexts use tpl:format.plain.
 */
final class LinesViewHelper extends AbstractMarkerViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'mixed', 'Text with | line markers; a plain string is escaped first', false, null);
        $this->registerArgument('wrap', 'string', 'Wrap every line in this element (em, i, strong, b, mark, span, small or u) instead of joining with <br>', false, '');
        $this->registerArgument('class', 'string', 'Class attribute of the wrapping element (only with wrap)', false, 'line');
        $this->registerArgument('inner', 'string', 'Also wrap each line\'s content in this element, without a class (only with wrap)', false, '');
        $this->registerArgument('classes', 'string', 'Comma-separated classes cycled over the lines instead of class (only with wrap)', false, '');
    }

    protected function transform(string $escapedText): string
    {
        $lines = preg_split('/\s*(?<!\\\\)\|\s*/u', $escapedText);
        if ($lines === false) {
            return $escapedText;
        }
        $lines = array_map(static fn(string $line): string => str_replace('\\|', '|', $line), $lines);
        $wrap = (string)$this->arguments['wrap'];
        if ($wrap === '') {
            return implode('<br>', $lines);
        }
        $classes = array_values(array_filter(array_map('trim', explode(',', (string)($this->arguments['classes'] ?? ''))), static fn(string $class): bool => $class !== ''));
        if ($classes === []) {
            $classes = [(string)$this->arguments['class']];
        }
        $inner = (string)($this->arguments['inner'] ?? '');
        [$innerOpen, $innerClose] = $inner === '' ? ['', ''] : $this->wrapperTags($inner, '');
        $out = [];
        foreach ($lines as $index => $line) {
            [$open, $close] = $this->wrapperTags($wrap, $classes[$index % count($classes)]);
            $out[] = $open . $innerOpen . $line . $innerClose . $close;
        }
        return implode(' ', $out);
    }

    /**
     * With `wrap`, a line marker can only split a text node, never markup that
     * spans a tag, so the whole string is split as one unit there.
     */
    protected function transformMarkup(string $html): string
    {
        if ((string)$this->arguments['wrap'] === '') {
            return parent::transformMarkup($html);
        }
        return $this->transform($html);
    }
}
