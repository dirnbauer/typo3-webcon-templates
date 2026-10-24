<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\Filter\AssetsFilter;
use Webconsulting\WebconTemplates\Importer\Filter\CssFilter;
use Webconsulting\WebconTemplates\Importer\Filter\FluidFilter;
use Webconsulting\WebconTemplates\Importer\Filter\LabelsFilter;
use Webconsulting\WebconTemplates\Importer\Filter\LinksFilter;
use Webconsulting\WebconTemplates\Importer\Filter\ScopeFilter;
use Webconsulting\WebconTemplates\Importer\Filter\StripFilter;
use Webconsulting\WebconTemplates\Importer\Filter\TextFilter;
use Webconsulting\WebconTemplates\Importer\ImportOptions;
use Webconsulting\WebconTemplates\Importer\ImportReport;
use Webconsulting\WebconTemplates\Importer\ImportRunner;
use Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture\FixtureRun;
use Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture\TemplateFixture;

/**
 * What each filter of contract §6 does, on the fixture template.
 */
final class FilterBehaviourTest extends TestCase
{
    private ?FixtureRun $fixture = null;

    protected function setUp(): void
    {
        $this->fixture = TemplateFixture::create(writeTemplates: true);
    }

    protected function tearDown(): void
    {
        $this->fixture?->cleanUp();
        $this->fixture = null;
    }

    private function fixture(): FixtureRun
    {
        return $this->fixture ?? throw new \LogicException('setUp() did not run.', 1792200002);
    }

    #[Test]
    public function stripRemovesTheFrameworkRuntimeAndThirdParties(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        (new StripFilter())->apply($document, $context);
        $html = $document->document('/')->saveHtml();

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('fonts.googleapis.com', $html);
        self::assertStringNotContainsString('astro-island', $html);
        self::assertStringContainsString('Island text', $html, 'SSR children of an island stay.');
        self::assertStringNotContainsString('fk_your_access_key', $html);
        self::assertStringNotContainsString('formgong.com/submit', $html);
        self::assertStringNotContainsString('data-astro-prefetch', $html);
        self::assertStringContainsString('/_astro/site.Ab12Cd34.css', $html, 'Local stylesheets stay for the css filter.');
    }

    #[Test]
    public function scopeRenamesAstroIdsInHtmlAndCss(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        (new ScopeFilter())->apply($document, $context);
        $html = $document->document('/')->saveHtml();
        self::assertStringNotContainsString('data-astro-cid-', $html);
        self::assertStringContainsString('data-tpl-hdr', $html, 'Named after the first class of the first carrier.');
        self::assertSame('.nav-link[data-tpl-hdr]{color:red}', $context->scope->renameCss('.nav-link[data-astro-cid-abcd1234]{color:red}'));
    }

    #[Test]
    public function assetsWritesWebpFixturesAndPublicChrome(): void
    {
        $context = TemplateFixture::context($this->fixture()->root, $this->fixture()->mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: false));
        $document = TemplateFixture::document($context);
        (new AssetsFilter())->apply($document, $context);
        $plan = $context->writer->plan();

        $fixture = array_values(array_filter(array_keys($plan), static fn(string $p): bool => str_starts_with($p, 'Resources/Private/Fixtures/Demo/demo-hero-')));
        self::assertCount(1, $fixture);
        self::assertMatchesRegularExpression('#^Resources/Private/Fixtures/Demo/demo-hero-[0-9a-f]{8}\.webp$#', $fixture[0]);
        self::assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer((string)$context->writer->planned($fixture[0])));
        self::assertArrayHasKey('Resources/Public/Themes/Demo/Images/texture.png', $plan, 'CSS background → public chrome');
        self::assertArrayHasKey('Resources/Public/Themes/Demo/Fonts/demo.woff2', $plan, 'Astro hash stripped from the font name');

        $img = Query::one($document->document('/'), 'section#top img');
        self::assertNotNull($img);
        self::assertStringStartsWith('EXT:webcon_templates/Resources/Private/Fixtures/Demo/demo-hero-', (string)$img->getAttribute('src'));
        self::assertSame('assets/img/hero.png', $img->getAttribute('data-webcon-source'));
    }

    #[Test]
    public function assetsFailsTheLicenceGateForAnUnlistedFile(): void
    {
        $assets = $this->fixture()->assetsYaml;
        $assets['assets'] = array_slice($assets['assets'], 1);
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $this->fixture()->mapping, $assets, new ImportOptions('demo', dryRun: true), $report);
        (new AssetsFilter())->apply(TemplateFixture::document($context), $context);
        self::assertStringContainsString('assets/img/hero.png has no row in assets.yaml', implode("\n", $report->errors()['assets'] ?? []));
    }

    #[Test]
    public function linksBecomePagePlaceholders(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        (new LinksFilter())->apply($document, $context);
        $hrefs = array_map(static fn(\Dom\Element $a): string => (string)$a->getAttribute('href'), Query::all($document->document('/'), 'a[href]'));
        self::assertContains('{{page:about}}', $hrefs);
        self::assertContains('{{page:home}}#book', $hrefs);
        self::assertContains('{{page:home}}', $hrefs, 'The logo link to / belongs to the home page.');
    }

    #[Test]
    public function textBuildsTheSiteDefinition(): void
    {
        $report = new ImportReport();
        $context = $this->fixture()->context($report);
        $document = TemplateFixture::document($context);
        (new TextFilter())->apply($document, $context);
        self::assertSame([], $report->errors(), (string)json_encode($report->errors()));

        $site = $document->siteData;
        self::assertSame('demo', $site['slug']);
        self::assertSame(9000, $site['rootUid']);
        /** @var array<string, mixed> $home */
        $home = $site['pages'][0];
        self::assertSame('A demo studio.', $home['description']);
        $hero = $home['content'][0];
        self::assertSame('webcon_templates_hero', $hero['ctype']);
        self::assertSame(1, $hero['header_layout']);
        self::assertSame('Smiles,|planned *by hand*', $hero['fields']['header']);
        self::assertSame('Two doctors. Say “hello” — it’s {free}.', $hero['fields']['lead'], 'Curly quotes; braces stay data (the seeder writes them to the database).');
        self::assertSame("27 Calloway Wharf\nPort Averly", $hero['fields']['address']);
        self::assertSame('{{page:home}}#book', $hero['fields']['cta_link']);
        self::assertSame('Book a visit', $hero['fields']['cta_label']);
        self::assertSame('A quiet room', $hero['files']['image'][0]['alt']);
        self::assertStringStartsWith('EXT:webcon_templates/Resources/Private/Fixtures/Demo/demo-hero-', $hero['files']['image'][0]['src']);
        self::assertSame([['fields' => ['title' => 'One room', 'link' => '{{page:about}}']], ['fields' => ['title' => 'No rush', 'link' => '{{page:about}}']]], $hero['collections']['webcon_items']);
        $faq = $home['content'][1];
        self::assertSame('Is it free?', $faq['collections']['webcon_items'][0]['fields']['title']);
        $credits = $home['children'][0]['content'][0];
        self::assertSame(
            '<p>The image: <strong>Example</strong>, <a href="https://example.com/LICENSE">MIT</a>.</p><ul><li>A quiet room</li></ul>',
            $credits['fields']['bodytext'],
            'The shared credit is stated once; a text entry lists the images below it.'
        );
    }

    #[Test]
    public function parallelItemFieldsAndLiteralPageFields(): void
    {
        $mapping = $this->fixture()->mapping;
        $mapping['sections']['hero']['items']['fields']['kicker'] = ['select' => 'h1 > span', 'parallel' => true];
        $mapping['pages'][0]['children'][] = ['key' => 'faq-link', 'title' => 'FAQ', 'slug' => '/faq', 'doktype' => 3, 'fields' => ['link' => '#faq'], 'content' => []];
        $mapping['links']['anchors']['#faq'] = '{{page:home}}#faq';
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        $document = TemplateFixture::document($context);
        (new TextFilter())->apply($document, $context);
        self::assertSame([], $report->errors(), (string)json_encode($report->errors()));
        $items = $document->siteData['pages'][0]['content'][0]['collections']['webcon_items'];
        self::assertSame(['Smiles,', 'planned by hand'], array_map(static fn (array $item): string => $item['fields']['kicker'], $items), 'the n-th match in the section feeds the n-th item');
        $link = $document->siteData['pages'][0]['children'][1];
        self::assertSame(3, $link['doktype']);
        self::assertSame(['link' => '{{page:home}}#faq'], $link['fields'], 'link fields resolve like content links');
    }

    #[Test]
    public function imageCreditsOnATextmediaEntryBecomeCaptionedThumbnails(): void
    {
        $mapping = $this->fixture()->mapping;
        $mapping['pages'][0]['children'][0]['content'][0]['ctype'] = 'textmedia';
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        $document = TemplateFixture::document($context);
        (new TextFilter())->apply($document, $context);
        self::assertSame([], $report->errors(), (string)json_encode($report->errors()));
        $credits = $document->siteData['pages'][0]['children'][0]['content'][0];
        self::assertSame('<p>The image: <strong>Example</strong>, <a href="https://example.com/LICENSE">MIT</a>.</p>', $credits['fields']['bodytext']);
        self::assertCount(1, $credits['files']['assets']);
        self::assertSame('', $credits['files']['assets'][0]['alt'], 'The caption describes the thumbnail.');
        self::assertSame('A quiet room', $credits['files']['assets'][0]['description']);
        self::assertStringStartsWith('EXT:webcon_templates/Resources/Private/Fixtures/Demo/demo-hero-', $credits['files']['assets'][0]['src']);
    }

    #[Test]
    public function textWarnsAboutItemFieldsTheArchetypeFormDoesNotShow(): void
    {
        // The fixture maps FAQ answers to `text`; the faq item form shows title, content, category.
        $report = new ImportReport();
        $context = $this->fixture()->context($report);
        (new TextFilter())->apply(TemplateFixture::document($context), $context);
        $warnings = implode("\n", $report->warnings()['text'] ?? []);
        self::assertStringContainsString('the faq item form does not show "text"', $warnings);
        self::assertStringNotContainsString('the hero item form does not show', $warnings, 'title and link are in the hero item form.');

        $mapping = $this->fixture()->mapping;
        $mapping['sections']['faq']['items']['fields'] = ['title' => 'summary', 'content' => ['select' => 'p', 'html' => true]];
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        $document = TemplateFixture::document($context);
        (new TextFilter())->apply($document, $context);
        self::assertStringNotContainsString('item form does not show', implode("\n", $report->warnings()['text'] ?? []));
        self::assertSame('<p>It costs $95.</p>', $document->siteData['pages'][0]['content'][1]['collections']['webcon_items'][0]['fields']['content']);
    }

    #[Test]
    public function textFailsLoudlyOnAStaleSelector(): void
    {
        $mapping = $this->fixture()->mapping;
        $mapping['sections']['faq']['fields']['header'] = 'h2.gone';
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        (new TextFilter())->apply(TemplateFixture::document($context), $context);
        self::assertStringContainsString('selector "h2.gone" matches nothing (stale anchor)', implode("\n", $report->errors()['text'] ?? []));
    }

    #[Test]
    public function textScrubsDeniedIdentities(): void
    {
        $mapping = $this->fixture()->mapping;
        $mapping['text'] = ['deny' => ['Calloway']];
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        (new TextFilter())->apply(TemplateFixture::document($context), $context);
        self::assertStringContainsString('contains denied "Calloway"', implode("\n", $report->errors()['text'] ?? []));
    }

    #[Test]
    public function labelsWriteXliff20WithIcuSources(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        (new LabelsFilter())->apply($document, $context);
        $xliff = (string)$context->writer->planned('Resources/Private/Language/Themes/demo.xlf');
        self::assertStringContainsString('<xliff version="2.0" xmlns="urn:oasis:names:tc:xliff:document:2.0" srcLang="en">', $xliff);
        self::assertStringContainsString('<unit id="footer.year">', $xliff);
        self::assertStringContainsString('<source>© {year} {siteName}</source>', $xliff);
        self::assertSame('© Demo', $document->labels['footer.copy']);
    }

    #[Test]
    public function cssKeepsUpstreamRulesAndRewritesUrls(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        (new CssFilter())->apply($document, $context);
        $css = $document->css['Resources/Public/Themes/Demo/Css/theme.css'];
        self::assertStringContainsString('.hero{background:url("../Images/texture.png")}', $css);
        self::assertStringContainsString('.nav-link[data-tpl-hdr]{color:red}', $css);
        self::assertStringContainsString('url("../Fonts/demo.woff2")', $css);
        self::assertStringContainsString('@layer utilities{.p-1{padding:1px}}', $css, 'plain themes keep every layer');
    }

    #[Test]
    public function tailwindThemesDropTheUtilitiesLayerAndGetAnEntry(): void
    {
        $mapping = $this->fixture()->mapping;
        $mapping['css'] = ['mode' => 'tailwind'];
        $report = new ImportReport();
        $context = TemplateFixture::context($this->fixture()->root, $mapping, $this->fixture()->assetsYaml, new ImportOptions('demo', dryRun: true), $report);
        $document = TemplateFixture::document($context);
        (new CssFilter())->apply($document, $context);
        $generated = $document->css['Resources/Private/Themes/Demo/Css/upstream.generated.css'];
        self::assertStringNotContainsString('.p-1{padding:1px}', $generated);
        self::assertStringContainsString('@layer theme{:root{--x:1}}', $generated);
        $entry = $document->css['Resources/Private/Themes/Demo/Css/tailwind.css'];
        self::assertStringContainsString('@import "tailwindcss/utilities.css" layer(utilities) source(none);', $entry);
        self::assertStringContainsString('@source "../../../Data/Sites/demo.json";', $entry);
        self::assertArrayNotHasKey('Resources/Public/Themes/Demo/Css/theme.css', $document->css, 'npm run build:css compiles it');
    }

    #[Test]
    public function fluidDraftsAreBraceSafeAndHaveHoles(): void
    {
        $context = $this->fixture()->context();
        $document = TemplateFixture::document($context);
        foreach (ImportRunner::filters() as $filter) {
            if (in_array($filter->id(), ['strip', 'scope', 'assets', 'links', 'fluid'], true)) {
                $filter->apply($document, $context);
            }
        }
        $draft = $document->drafts['Resources/Private/Themes/Demo/ContentElements/hero/frontend.fluid.html'] ?? '';
        self::assertStringContainsString("{data -> f:render.text(field: 'header')}", $draft);
        self::assertStringContainsString('Open &#123;daily&#125; — see $&#123;hours&#125;', $draft, 'Static braces are escaped.');
        self::assertStringContainsString('<f:for each="{data.webcon_items}" as="item" iteration="itemIterator"><li>', $draft, 'The <li> wrapper repeats, not the <a>.');
        self::assertStringContainsString('href="{f:uri.typolink(parameter: data.cta_link.url)}"', $draft);
        self::assertStringContainsString('<svg viewBox="0 0 2 2"><path d="M0 0h2"/></svg>', $draft, 'Decorative icons survive a text hole.');
        self::assertStringContainsString('<f:image image="{file}" alt="{file.alternative}"', $draft);
        self::assertStringNotContainsString('data-webcon-source', $draft);
        self::assertArrayHasKey('Resources/Private/Themes/Demo/Components/Organism/SiteHeader/SiteHeader.fluid.html', $document->drafts);
        self::assertStringNotContainsString('<!--', $document->document('/')->saveHtml(), 'Comments are dropped (Fluid evaluates them).');
    }
}
