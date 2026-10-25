<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3Fluid\Fluid\View\TemplateView;
use Webconsulting\WebconTemplates\Importer\Css\CssTools;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Fluid\FluidSerializer;
use Webconsulting\WebconTemplates\Importer\ImporterException;
use Webconsulting\WebconTemplates\Importer\Mapping\FieldRule;
use Webconsulting\WebconTemplates\Importer\Mapping\MappingLoader;
use Webconsulting\WebconTemplates\Importer\Text\TextExtractor;
use Webconsulting\WebconTemplates\Importer\Text\TextRules;

/**
 * Helpers under the filters: text extraction, text rules, the Fluid
 * serializer (checked against the real Fluid 5 parser), CSS tools, mapping.
 */
final class BuildingBlocksTest extends TestCase
{
    private static function element(string $html, string $selector = 'body > *'): \Dom\Element
    {
        $element = Query::one(\Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR), $selector);
        self::assertNotNull($element);

        return $element;
    }

    #[Test]
    public function extractorWritesAccentsLinesAndBreaks(): void
    {
        $extractor = new TextExtractor();
        $h = self::element('<h2><span class="ln"><span>Five things</span></span> <span class="ln"><span>we do <em>carefully</em></span></span></h2>');
        self::assertSame('Five things|we do *carefully*', $extractor->extract($h, new FieldRule('header', 'h2', lines: true, accent: true)));
        self::assertSame('Five things we do carefully', $extractor->extract($h, new FieldRule('header', 'h2')));
        $p = self::element('<p>27 Calloway Wharf<br>Port Averly</p>');
        self::assertSame("27 Calloway Wharf\nPort Averly", $extractor->extract($p, new FieldRule('address', 'p', multiline: true)));
        $run = self::element('<p>Veneers<b></b><i>Implants</i><b></b>Aligners</p>');
        self::assertSame('Veneers *Implants* Aligners', $extractor->extract($run, new FieldRule('subheader', 'p', accent: true)));
        $rte = self::element('<div class="x">Our work <span class="lead">is</span> <img src="a.png"> to <em>hurry</em>.<script>x()</script></div>');
        self::assertSame('<p>Our work is to <em>hurry</em>.</p>', $extractor->extract($rte, new FieldRule('bodytext', 'div', html: true)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function quotes(): iterable
    {
        yield 'apostrophe' => ["you'll meet", 'you’ll meet'];
        yield 'single pair' => ["say 'a little shorter' before", 'say ‘a little shorter’ before'];
        yield 'double pair' => ['Say "hello" now', 'Say “hello” now'];
        yield 'markup kept' => ['<a href="/x">it\'s</a>', '<a href="/x">it’s</a>'];
        yield 'placeholder kept' => ['{{page:book}}', '{{page:book}}'];
    }

    #[Test]
    #[DataProvider('quotes')]
    public function curlyQuotesAreIdempotent(string $in, string $out): void
    {
        self::assertSame($out, TextRules::curl($in));
        self::assertSame($out, TextRules::curl(TextRules::curl($in)));
    }

    #[Test]
    public function rulesReplaceAndDeny(): void
    {
        $rules = new TextRules(replace: [['from' => 'EUR245', 'to' => '€245']], deny: ['Mugaritz']);
        self::assertSame('€245 per guest', $rules->apply('EUR245 per guest'));
        self::assertSame($rules->apply('EUR245 per guest'), $rules->apply($rules->apply('EUR245 per guest')));
        self::assertSame(['mugaritz'], array_map('strtolower', $rules->denied('After Mugaritz')));
        self::assertSame(['formgong.com/submit'], $rules->denied('https://formgong.com/submit'));
    }

    #[Test]
    public function serializedMarkupRendersLiterallyThroughFluid(): void
    {
        $element = self::element('<div class="a" data-x="{json}"><p>{name} ${a} {0}</p><!-- {c} --><script>var t = `${i}ms`; function f(){return}</script><style>.a{display}</style><svg viewBox="0 0 2 2"><path d="M0 0"/></svg></div>');
        $fluid = (new FluidSerializer())->serialize($element);
        self::assertStringNotContainsString('{name}', $fluid);
        self::assertStringNotContainsString('<!--', $fluid);
        self::assertStringContainsString('<![CDATA[var t = `${i}ms`; function f(){return}]]>', $fluid);
        self::assertStringContainsString('viewBox="0 0 2 2"', $fluid, 'SVG attribute case survives.');

        $view = new TemplateView();
        $view->getRenderingContext()->getTemplatePaths()->setTemplateSource($fluid);
        $html = (string)$view->render();
        $rendered = Query::one(\Dom\HTMLDocument::createFromString('<!doctype html><html><body>' . $html . '</body></html>', LIBXML_NOERROR), 'div');
        self::assertNotNull($rendered);
        self::assertSame('{name} ${a} {0}', $rendered->querySelector('p')?->textContent);
        self::assertSame('{json}', $rendered->getAttribute('data-x'));
        self::assertSame('var t = `${i}ms`; function f(){return}', $rendered->querySelector('script')?->textContent);
        self::assertSame('.a{display}', $rendered->querySelector('style')?->textContent);
    }

    #[Test]
    public function serializerHolesCarryRawFluid(): void
    {
        $element = self::element('<h1>Old</h1>');
        $serializer = new FluidSerializer();
        $element->textContent = $serializer->hole("{data -> f:render.text(field: 'header')}");
        self::assertSame("<h1>{data -> f:render.text(field: 'header')}</h1>", $serializer->serialize($element));
    }

    #[Test]
    public function cdataSplitsTerminatorsAndTripleBraces(): void
    {
        self::assertSame('<![CDATA[a]]]]><![CDATA[>b]]>', FluidSerializer::cdata('a]]>b'));
        self::assertSame('<![CDATA[x{{]]><![CDATA[{y}}}]]>', FluidSerializer::cdata('x{{{y}}}'));
    }

    #[Test]
    public function cssToolsKeepCommentsAndStrings(): void
    {
        $css = "/*! keep */\n@layer theme{a{b:c}}\n@layer utilities{.x{content:\"}\"}}\n@font-face{font-family:A;src:url(a.woff2)}\n.y{background:url('i.png')}";
        $dropped = CssTools::dropLayers($css, ['utilities']);
        self::assertStringContainsString('/*! keep */', $dropped);
        self::assertStringNotContainsString('.x{', $dropped);
        self::assertSame($dropped, CssTools::dropLayers($dropped, ['utilities']));
        self::assertSame(['@font-face{font-family:A;src:url(a.woff2)}'], CssTools::fontFaces($css));
        self::assertSame(['a.woff2', 'i.png'], CssTools::urls($css));
        $rewritten = CssTools::rewriteUrls($css, static fn(string $url): ?string => $url === 'i.png' ? '../Images/i.png' : null);
        self::assertStringContainsString('url("../Images/i.png")', $rewritten);
        self::assertSame($rewritten, CssTools::rewriteUrls($rewritten, static fn(string $url): ?string => $url === 'i.png' ? '../Images/i.png' : null));
        self::assertSame("@theme{--c:red}\n@custom-variant dark (&:where(.dark *));", implode("\n", CssTools::tailwindDirectives("@import \"tailwindcss\";\n@theme{--c:red}\n@custom-variant dark (&:where(.dark *));\n.a{b:c}")));
        self::assertSame('', CssTools::stripRemoteImports('@import url("https://fonts.googleapis.com/css2?family=X");'));
    }

    #[Test]
    public function mappingRejectsUnknownKeys(): void
    {
        $this->expectException(ImporterException::class);
        $this->expectExceptionMessageMatches('/unknown key\(s\) selec/');
        (new MappingLoader())->fromArray([
            'template' => 'demo',
            'rootUid' => 1,
            'sections' => ['hero' => ['selec' => 'section', 'archetype' => 'hero']],
        ], 'demo');
    }

    #[Test]
    public function mappingParsesShorthandsAndPageRoutes(): void
    {
        $mapping = (new MappingLoader())->fromArray([
            'template' => 'demo',
            'rootUid' => 9000,
            'sections' => ['hero' => ['select' => '#top', 'archetype' => 'hero', 'fields' => ['header' => 'h1', 'note' => ['value' => 'x']], 'items' => '.tags li']],
            'pages' => [['key' => 'home', 'route' => '/', 'title' => 'Home', 'content' => ['hero', ['section' => 'hero', 'key' => 'hero-2', 'variant' => 'page']]]],
        ], 'demo');
        self::assertSame('h1', $mapping->section('hero')->fields[0]->select);
        self::assertSame('x', $mapping->section('hero')->fields[1]->value);
        self::assertSame('webcon_items', $mapping->section('hero')->collections[0]->name);
        self::assertSame('webcon_templates_hero', $mapping->section('hero')->ctype);
        self::assertSame(['/' => 'home'], $mapping->routePages());
        self::assertSame('page', $mapping->pages[0]->content[1]->variant);
    }

    #[Test]
    public function mappingReadsTheElementLibraryOnePerCType(): void
    {
        $data = [
            'template' => 'demo',
            'rootUid' => 9000,
            'sections' => ['hero' => ['select' => '#top', 'archetype' => 'hero']],
            'pages' => [['key' => 'home', 'route' => '/', 'title' => 'Home']],
            'library' => [
                ['section' => 'hero', 'as' => ['fields' => ['header' => 'Library hero']]],
                ['key' => 'faq', 'ctype' => 'webcon_templates_faq', 'layout' => 10, 'fields' => ['header' => 'Questions']],
            ],
        ];
        $mapping = (new MappingLoader())->fromArray($data, 'demo');
        self::assertSame(['hero', 'faq'], array_map(static fn ($ref): string => $ref->key, $mapping->library));
        self::assertSame('hero', $mapping->library[0]->section);
        self::assertSame(10, $mapping->library[1]->overrides['layout']);

        $data['library'][] = ['key' => 'faq-2', 'ctype' => 'webcon_templates_faq'];
        $this->expectException(ImporterException::class);
        $this->expectExceptionMessageMatches('/second library record of webcon_templates_faq/');
        (new MappingLoader())->fromArray($data, 'demo');
    }
}
