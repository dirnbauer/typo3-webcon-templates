<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Format;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The plain-text counterpart of tpl:format.accent and tpl:format.lines: drops
 * the `*` accent markers and turns `|` line markers into spaces, for places that
 * cannot hold markup (title and alt attributes, aria-label, meta tags, a
 * visually hidden h1 beside a decorative split wordmark).
 *
 * ```html
 *   <h1 class="sr-only">{data.header -> tpl:format.plain()}</h1>   "Mara|Quell" → Mara Quell
 *   <f:image image="{file}" alt="{data.header -> tpl:format.plain()}"/>
 * ```
 *
 * The output is ordinary text and escaped by Fluid like any other variable.
 */
final class PlainViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'string', 'Text with accent and line markers', false, null);
    }

    public function getContentArgumentName(): string
    {
        return 'value';
    }

    public function render(): string
    {
        $text = (string)$this->renderChildren();
        $text = preg_replace('/(?<!\\\\)\*(?=[^\s*])(.+?)(?<=[^\s\\\\])\*/su', '$1', $text) ?? $text;
        $text = preg_replace('/\s*(?<!\\\\)\|\s*/u', ' ', $text) ?? $text;
        return str_replace(['\\*', '\\|'], ['*', '|'], $text);
    }
}
