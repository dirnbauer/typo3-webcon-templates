<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Importer\Mapping\FieldRule;
use Webconsulting\WebconTemplates\Importer\Text\TextExtractor;

/**
 * Upstream text never turns into editor markers by accident, and RTE links keep
 * only targets the frontend can render safely.
 */
final class TextExtractorTest extends TestCase
{
    private function element(string $html): \Dom\Element
    {
        $document = \Dom\HTMLDocument::createFromString('<!doctype html><html><body><div id="x">' . $html . '</div></body></html>', LIBXML_NOERROR);
        $element = $document->getElementById('x');
        self::assertInstanceOf(\Dom\Element::class, $element);

        return $element;
    }

    #[Test]
    public function literalStarsAndBarsAreEscapedInTheirMode(): void
    {
        $extractor = new TextExtractor();
        self::assertSame(
            'From $95\\* a *visit*|Mon \\| Fri',
            $extractor->extract($this->element('<span>From $95* a <em>visit</em></span><span>Mon | Fri</span>'), new FieldRule(name: 'header', select: ':scope', accent: true, lines: true))
        );
        self::assertSame(
            'From $95\\* | 4 *weeks*',
            $extractor->extract($this->element('From $95* | 4 <em>weeks</em>'), new FieldRule(name: 'title', select: ':scope', accent: true)),
            'Accent mode escapes stars only; a bar is a line marker only in lines mode.'
        );
        self::assertSame(
            'Price* | from',
            $extractor->extract($this->element('Price* | from'), new FieldRule(name: 'lead', select: ':scope')),
            'Plain fields are rendered without markers and stay as they are.'
        );
    }

    #[Test]
    public function richTextKeepsSafeLinkTargetsOnly(): void
    {
        $extractor = new TextExtractor();
        $html = $extractor->extract($this->element(
            '<p><a href="https://example.com/a">web</a> <a href="mailto:a@example.com">mail</a> <a href="tel:+15550100">call</a> '
            . '<a href="{{page:book}}#faq">book</a> <a href="#top">top</a> <a href="../credits/">credits</a> <a href="page.html?x=1">page</a> '
            . '<a href="javascript:alert(1)">bad</a> <a href=" JaVaScRiPt:alert(1)">bad2</a> <a href="data:text/html,x">bad3</a> <a>none</a></p>'
        ), new FieldRule(name: 'bodytext', select: ':scope', html: true));
        foreach (['https://example.com/a', 'mailto:a@example.com', 'tel:+15550100', '{{page:book}}#faq', '#top', '../credits/', 'page.html?x=1'] as $href) {
            self::assertStringContainsString('href="' . $href . '"', $html);
        }
        self::assertStringNotContainsStringIgnoringCase('javascript', $html);
        self::assertStringNotContainsString('data:', $html);
        self::assertStringContainsString(' bad bad2 bad3 none</p>', $html, 'Unsafe or missing targets keep their words.');
    }
}
