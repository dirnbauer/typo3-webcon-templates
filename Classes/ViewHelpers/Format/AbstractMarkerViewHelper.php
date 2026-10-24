<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Format;

use TYPO3Fluid\Fluid\Core\Parser\UnsafeHTML;
use TYPO3Fluid\Fluid\Core\Parser\UnsafeHTMLString;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\Exception as ViewHelperException;

/**
 * Shared base of the tpl:format.* ViewHelpers that turn editor markers in plain
 * text fields into markup.
 *
 * Escaping contract: a plain string is HTML-escaped before any marker is
 * replaced, so editors can never inject markup. An {@see UnsafeHTML} input — the
 * output of another tpl:format.* ViewHelper — is taken as already safe and only
 * its text between tags is processed. That makes the ViewHelpers chain in either
 * order, and the result is returned as UnsafeHTML so it also survives being
 * passed on as a component argument or slot.
 */
abstract class AbstractMarkerViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeChildren = false;

    /**
     * @var bool
     */
    protected $escapeOutput = false;

    /** Elements an editor marker may be rendered as (no attributes besides class). */
    protected const ALLOWED_TAGS = ['em', 'i', 'strong', 'b', 'mark', 'span', 'small', 'u'];

    public function getContentArgumentName(): string
    {
        return 'value';
    }

    public function render(): UnsafeHTML
    {
        $input = $this->renderChildren();
        if ($input === null) {
            return new UnsafeHTMLString('');
        }
        if ($input instanceof UnsafeHTML) {
            return new UnsafeHTMLString($this->transformMarkup((string)$input));
        }
        if (!is_scalar($input) && !$input instanceof \Stringable) {
            throw new ViewHelperException(
                sprintf('%s expects a string, %s given.', static::class, get_debug_type($input)),
                1761300001
            );
        }
        $escaped = htmlspecialchars((string)$input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return new UnsafeHTMLString($this->transform($escaped));
    }

    /**
     * Replaces the markers in escaped text (no tags inside).
     */
    abstract protected function transform(string $escapedText): string;

    /**
     * Applies {@see transform()} to the text nodes of a markup string only, so
     * tags and attribute values are never touched.
     */
    protected function transformMarkup(string $html): string
    {
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        $result = '';
        foreach ($parts as $index => $part) {
            // Odd indexes are the captured tags.
            $result .= $index % 2 === 1 ? $part : $this->transform($part);
        }
        return $result;
    }

    /**
     * @return array{0: string, 1: string} opening and closing tag
     */
    protected function wrapperTags(string $tag, string $class): array
    {
        $tag = strtolower(trim($tag));
        if (!in_array($tag, static::ALLOWED_TAGS, true)) {
            throw new ViewHelperException(
                sprintf('Tag "%s" is not allowed in %s; use one of %s.', $tag, static::class, implode(', ', static::ALLOWED_TAGS)),
                1761300002
            );
        }
        $class = trim($class);
        $attribute = $class === '' ? '' : ' class="' . htmlspecialchars($class, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        return ['<' . $tag . $attribute . '>', '</' . $tag . '>'];
    }
}
