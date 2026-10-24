<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\ViewHelpers\Format;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3Fluid\Fluid\Core\Parser\UnsafeHTML;
use TYPO3Fluid\Fluid\Core\Parser\UnsafeHTMLString;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\Exception as ViewHelperException;
use Webconsulting\WebconTemplates\ViewHelpers\Format\AccentViewHelper;
use Webconsulting\WebconTemplates\ViewHelpers\Format\LinesViewHelper;
use Webconsulting\WebconTemplates\ViewHelpers\Format\PlainViewHelper;

final class MarkerViewHelpersTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accentCases(): iterable
    {
        yield 'single word' => ['Natural teeth, *by* hand', 'Natural teeth, <em class="accent">by</em> hand'];
        yield 'several words' => ['Smiles, planned *by hand*', 'Smiles, planned <em class="accent">by hand</em>'];
        yield 'several accents' => ['A journal of *writing*, *design* and the *slow web*', 'A journal of <em class="accent">writing</em>, <em class="accent">design</em> and the <em class="accent">slow web</em>'];
        yield 'escaped before replacing' => ['<b>Tom</b> & *Jerry*', '&lt;b&gt;Tom&lt;/b&gt; &amp; <em class="accent">Jerry</em>'];
        yield 'markup inside a marker is escaped' => ['*<script>x</script>*', '<em class="accent">&lt;script&gt;x&lt;/script&gt;</em>'];
        yield 'quotes are escaped' => ['Say "*hi*"', 'Say &quot;<em class="accent">hi</em>&quot;'];
        yield 'arithmetic stays as typed' => ['5 * 3 * 2', '5 * 3 * 2'];
        yield 'unpaired marker stays' => ['A *lonely star', 'A *lonely star'];
        yield 'escaped asterisk is literal' => ['Footnote\\* and *real*', 'Footnote* and <em class="accent">real</em>'];
        yield 'double asterisks are not an accent' => ['**', '**'];
        yield 'umlauts' => ['Grüße *für Sie*', 'Grüße <em class="accent">für Sie</em>'];
        yield 'empty' => ['', ''];
    }

    #[Test]
    #[DataProvider('accentCases')]
    public function accentEscapesThenReplacesMarkers(string $input, string $expected): void
    {
        self::assertSame($expected, $this->render(new AccentViewHelper(), $input, ['tag' => 'em', 'class' => 'accent']));
    }

    #[Test]
    public function accentUsesTagAndClassArguments(): void
    {
        self::assertSame(
            'by <span class="odera-accent">hand</span>',
            $this->render(new AccentViewHelper(), 'by *hand*', ['tag' => 'span', 'class' => 'odera-accent'])
        );
        self::assertSame('by <em>hand</em>', $this->render(new AccentViewHelper(), 'by *hand*', ['tag' => 'em', 'class' => '']));
    }

    #[Test]
    public function accentRejectsTagsOutsideTheAllowList(): void
    {
        $this->expectException(ViewHelperException::class);
        $this->expectExceptionCode(1761300002);
        $this->render(new AccentViewHelper(), 'by *hand*', ['tag' => 'script', 'class' => 'accent']);
    }

    #[Test]
    public function accentEscapesTheClassAttribute(): void
    {
        self::assertSame(
            '<em class="a&quot; onclick=&quot;x">b</em>',
            $this->render(new AccentViewHelper(), '*b*', ['tag' => 'em', 'class' => 'a" onclick="x'])
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function linesCases(): iterable
    {
        yield 'three lines' => ['We cook|with the dark|and a little fire.', 'We cook<br>with the dark<br>and a little fire.'];
        yield 'spaces around markers are dropped' => ['Mara | Quell', 'Mara<br>Quell'];
        yield 'escaped before splitting' => ['A & B|<i>C</i>', 'A &amp; B<br>&lt;i&gt;C&lt;/i&gt;'];
        yield 'escaped bar is literal' => ['Either\\|or', 'Either|or'];
        yield 'no marker' => ['One line', 'One line'];
    }

    #[Test]
    #[DataProvider('linesCases')]
    public function linesEscapesThenBreaksLines(string $input, string $expected): void
    {
        self::assertSame($expected, $this->render(new LinesViewHelper(), $input, ['wrap' => '', 'class' => 'line']));
    }

    #[Test]
    public function linesCanWrapEveryLine(): void
    {
        self::assertSame(
            '<span class="quell-hero__line">Mara</span> <span class="quell-hero__line">Quell</span>',
            $this->render(new LinesViewHelper(), 'Mara|Quell', ['wrap' => 'span', 'class' => 'quell-hero__line'])
        );
    }

    #[Test]
    public function wrappedLinesAreJoinedWithASpaceAndCanNestAndCycleClasses(): void
    {
        self::assertSame(
            '<span class="ln"><span>Five things</span></span> <span class="ln"><span>we do</span></span>',
            $this->render(new LinesViewHelper(), 'Five things|we do', ['wrap' => 'span', 'class' => 'ln', 'inner' => 'span', 'classes' => ''])
        );
        self::assertSame(
            '<span class="c">One</span> <span class="l">at a</span> <span class="r">time</span> <span class="c">as it takes</span>',
            $this->render(new LinesViewHelper(), 'One|at a|time|as it takes', ['wrap' => 'span', 'class' => 'line', 'inner' => '', 'classes' => 'c, l,r'])
        );
        self::assertSame(
            '<span>Book</span> <span>a | visit</span>',
            $this->render(new LinesViewHelper(), 'Book|a \\| visit', ['wrap' => 'span', 'class' => '', 'inner' => '', 'classes' => ''])
        );
    }

    #[Test]
    public function linesRejectAnInnerTagOutsideTheAllowList(): void
    {
        $this->expectException(ViewHelperException::class);
        $this->expectExceptionCode(1761300002);
        $this->render(new LinesViewHelper(), 'a|b', ['wrap' => 'span', 'class' => '', 'inner' => 'div', 'classes' => '']);
    }

    #[Test]
    public function accentThenLinesChainsWithoutDoubleEscaping(): void
    {
        $accented = $this->renderRaw(new AccentViewHelper(), 'We cook|*with the dark*|& a little fire.', ['tag' => 'em', 'class' => 'accent']);
        self::assertInstanceOf(UnsafeHTML::class, $accented);
        self::assertSame(
            'We cook<br><em class="accent">with the dark</em><br>&amp; a little fire.',
            (string)$this->renderRaw(new LinesViewHelper(), $accented, ['wrap' => '', 'class' => 'line'])
        );
    }

    #[Test]
    public function linesThenAccentOnlyTouchesTextBetweenTags(): void
    {
        $lines = $this->renderRaw(new LinesViewHelper(), 'Mara|*Quell* & co', ['wrap' => 'span', 'class' => 'line']);
        self::assertSame(
            '<span class="line">Mara</span> <span class="line"><em class="accent">Quell</em> &amp; co</span>',
            (string)$this->renderRaw(new AccentViewHelper(), $lines, ['tag' => 'em', 'class' => 'accent'])
        );
    }

    #[Test]
    public function unsafeHtmlInputIsNotEscapedAgain(): void
    {
        self::assertSame(
            '<strong>x</strong> <em class="accent">y</em>',
            $this->render(new AccentViewHelper(), new UnsafeHTMLString('<strong>x</strong> *y*'), ['tag' => 'em', 'class' => 'accent'])
        );
    }

    #[Test]
    public function nullRendersEmpty(): void
    {
        self::assertSame('', $this->render(new AccentViewHelper(), null, ['tag' => 'em', 'class' => 'accent']));
        self::assertSame('', $this->render(new LinesViewHelper(), null, ['wrap' => '', 'class' => 'line']));
    }

    #[Test]
    public function nonStringInputThrows(): void
    {
        $this->expectException(ViewHelperException::class);
        $this->expectExceptionCode(1761300001);
        $this->render(new AccentViewHelper(), ['array'], ['tag' => 'em', 'class' => 'accent']);
    }

    #[Test]
    public function formatViewHelpersEscapeThemselvesAndPassUnsafeHtmlOn(): void
    {
        foreach ([new AccentViewHelper(), new LinesViewHelper()] as $viewHelper) {
            self::assertFalse($viewHelper->isChildrenEscapingEnabled());
            self::assertFalse($viewHelper->isOutputEscapingEnabled());
        }
        self::assertTrue((new PlainViewHelper())->isOutputEscapingEnabled());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function plainCases(): iterable
    {
        yield 'accent and lines' => ['We cook|*with the dark*|and a little fire.', 'We cook with the dark and a little fire.'];
        yield 'wordmark' => ['Mara|Quell', 'Mara Quell'];
        yield 'escapes stay literal' => ['5\\* rated \\| top', '5* rated | top'];
        yield 'arithmetic stays' => ['5 * 3', '5 * 3'];
        yield 'markup is left to Fluid escaping' => ['<b>*x*</b>', '<b>x</b>'];
    }

    #[Test]
    #[DataProvider('plainCases')]
    public function plainDropsMarkers(string $input, string $expected): void
    {
        self::assertSame($expected, $this->render(new PlainViewHelper(), $input, []));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function render(AbstractViewHelper $viewHelper, mixed $value, array $arguments): string
    {
        return (string)$this->renderRaw($viewHelper, $value, $arguments);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function renderRaw(AbstractViewHelper $viewHelper, mixed $value, array $arguments): mixed
    {
        $viewHelper->setArguments($arguments);
        $viewHelper->setRenderChildrenClosure(static fn(): mixed => $value);
        return $viewHelper->render();
    }
}
