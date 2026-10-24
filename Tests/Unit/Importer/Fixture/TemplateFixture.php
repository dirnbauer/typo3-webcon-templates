<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Importer\Fixture;

use Webconsulting\WebconTemplates\Importer\Asset\AssetManifest;
use Webconsulting\WebconTemplates\Importer\Css\ScopeMap;
use Webconsulting\WebconTemplates\Importer\Filter\FilterContext;
use Webconsulting\WebconTemplates\Importer\Filter\ImportDocument;
use Webconsulting\WebconTemplates\Importer\ImportOptions;
use Webconsulting\WebconTemplates\Importer\ImportReport;
use Webconsulting\WebconTemplates\Importer\Mapping\MappingLoader;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;
use Webconsulting\WebconTemplates\Importer\Template\ArchetypeCatalog;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;
use Webconsulting\WebconTemplates\Importer\Template\TemplateDefinition;

/**
 * A throwaway extension root with one harvested template ("demo") in the
 * system temp dir: upstream.json, a snapshot (routes, pages, assets) and an
 * assets.yaml — enough to run every filter for real.
 */
final class TemplateFixture
{
    public const string PAGE = <<<'HTML'
        <!doctype html>
        <html lang="en">
        <head>
        <title>Demo</title>
        <meta name="description" content="A demo studio.">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Demo">
        <link rel="stylesheet" href="/_astro/site.Ab12Cd34.css">
        <style>.hero{background:url(img/texture.png)}.a{display}</style>
        <script type="module" src="/_astro/page.Zz99Yy88.js"></script>
        </head>
        <body>
        <header class="hdr" data-astro-cid-abcd1234><a class="logo" href="/" data-astro-prefetch>Demo</a>
          <nav aria-label="Main"><a href="/about/">About</a><a href="#book">Book</a></nav></header>
        <main>
          <!-- {name} in a comment -->
          <section class="hero" id="top" data-astro-cid-abcd1234>
            <p class="eyebrow">Studio</p>
            <h1><span>Smiles,</span><span>planned <em>by hand</em></span></h1>
            <p class="lead">Two doctors. Say "hello" — it's {free}.</p>
            <p class="where">27 Calloway Wharf<br>Port Averly</p>
            <img src="img/hero.png" alt="A quiet room" width="40" height="20">
            <a class="cta" href="#book">Book a visit<svg viewBox="0 0 2 2"><path d="M0 0h2"/></svg></a>
            <ul class="tags"><li><a href="/about/">One room</a></li><li><a href="/about/">No rush</a></li></ul>
            <p class="static">Open {daily} — see ${hours}</p>
          </section>
          <astro-island uid="x" component-url="/_astro/Counter.js"><p class="island">Island text</p></astro-island>
          <section class="faq" id="faq">
            <h2>Questions</h2>
            <details><summary>Is it free?<i aria-hidden="true"></i></summary><p>It costs $95.</p></details>
            <details><summary>Insurance?</summary><p>We are not tied to any insurer.</p></details>
          </section>
          <form action="https://formgong.com/submit"><input type="hidden" name="access_key" value="fk_your_access_key"><input name="name"></form>
        </main>
        <footer class="ft"><p class="copy">© Demo</p></footer>
        <script>document.documentElement.classList.add("js"); var t = `${a}`;</script>
        </body>
        </html>
        HTML;

    public const string CSS = '@layer theme{:root{--x:1}}@layer utilities{.p-1{padding:1px}}.nav-link[data-astro-cid-abcd1234]{color:red}@font-face{font-family:Demo;src:url(./demo.Q1w2E3r4.woff2) format("woff2")}';

    /**
     * @param array<string, mixed> $mappingOverrides top-level mapping keys to replace
     */
    public static function create(array $mappingOverrides = [], bool $writeTemplates = false, bool $dryRun = true): FixtureRun
    {
        $root = sys_get_temp_dir() . '/webcon-templates-test-' . bin2hex(random_bytes(6));
        $dir = $root . '/Build/Templates/demo';
        $snapshot = $dir . '/snapshot';
        self::put($dir . '/upstream.json', json_encode([
            'slug' => 'demo', 'theme' => 'Demo', 'family' => 'xoco-astro', 'repo' => 'https://github.com/example/demo',
            'ref' => 'v1.0.0', 'commit' => str_repeat('a', 40), 'licence' => 'MIT', 'outputDir' => 'dist',
            'routes' => 'all', 'siteOrigins' => ['https://demo.example.com'],
        ], JSON_THROW_ON_ERROR));
        self::put($dir . '/upstream.lock.json', json_encode(['commit' => str_repeat('a', 40), 'copyright' => 'Copyright (c) 2026 Example'], JSON_THROW_ON_ERROR));
        self::put($snapshot . '/pages/index.html', self::PAGE);
        self::put($snapshot . '/pages/about/index.html', '<!doctype html><html><head><title>About</title></head><body><main><h1>About</h1></main></body></html>');
        self::put($snapshot . '/routes.json', json_encode(['routes' => [
            ['route' => '/', 'file' => 'pages/index.html', 'title' => 'Demo'],
            ['route' => '/about/', 'file' => 'pages/about/index.html', 'title' => 'About'],
        ]], JSON_THROW_ON_ERROR));
        $files = [
            'assets/img/hero.png' => self::png(40, 20, [200, 120, 80]),
            'assets/img/texture.png' => self::png(4, 4, [10, 10, 10]),
            'assets/_astro/site.Ab12Cd34.css' => self::CSS,
            'assets/_astro/demo.Q1w2E3r4.woff2' => 'wOF2-fake-font',
        ];
        $manifest = [];
        foreach ($files as $path => $bytes) {
            self::put($snapshot . '/' . $path, $bytes);
            $manifest[$path] = ['sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes), 'kind' => str_ends_with($path, '.css') ? 'css' : (str_ends_with($path, '.woff2') ? 'font' : 'image'), 'referencedBy' => ['/']];
        }
        self::put($snapshot . '/assets.json', json_encode(['files' => $manifest, 'aliases' => [], 'external' => [], 'skipped' => []], JSON_THROW_ON_ERROR));
        $assetsYaml = [
            'defaults' => ['author' => 'Example', 'licence' => 'MIT', 'licenceUrl' => 'https://example.com/LICENSE', 'origin' => 'example/demo@aaaaaaa'],
            'assets' => [
                ['source' => 'assets/img/hero.png', 'sha256' => hash('sha256', $files['assets/img/hero.png']), 'kind' => 'content', 'role' => 'hero', 'alt' => 'A quiet room'],
                ['source' => 'assets/img/texture.png', 'sha256' => hash('sha256', $files['assets/img/texture.png']), 'kind' => 'chrome'],
                ['source' => 'assets/_astro/demo.Q1w2E3r4.woff2', 'sha256' => hash('sha256', $files['assets/_astro/demo.Q1w2E3r4.woff2']), 'kind' => 'font', 'licence' => 'OFL-1.1'],
            ],
        ];

        $mapping = array_replace([
            'schema' => 1,
            'template' => 'demo',
            'route' => '/',
            'rootUid' => 9000,
            'websiteTitle' => 'Demo',
            'links' => ['anchors' => ['#book' => '{{page:home}}#book']],
            'layout' => ['header' => 'body > header.hdr', 'footer' => 'body > footer.ft'],
            'labels' => ['footer.copy' => 'footer .copy', 'footer.year' => ['source' => '© {year} {siteName}']],
            'sections' => [
                'hero' => [
                    'select' => 'section#top',
                    'archetype' => 'hero',
                    'header_layout' => 1,
                    'fields' => [
                        'eyebrow' => '.eyebrow',
                        'header' => ['select' => 'h1', 'lines' => true, 'accent' => true],
                        'lead' => '.lead',
                        'address' => ['select' => '.where', 'multiline' => true],
                        'cta_label' => 'a.cta',
                        'cta_link' => ['select' => 'a.cta', 'attr' => 'href'],
                    ],
                    'files' => ['image' => 'img'],
                    'items' => ['select' => '.tags a', 'fields' => ['title' => ':scope', 'link' => ['select' => ':scope', 'attr' => 'href']]],
                ],
                'faq' => [
                    'select' => 'section#faq',
                    'archetype' => 'faq',
                    'fields' => ['header' => 'h2'],
                    'items' => ['select' => 'details', 'fields' => ['title' => 'summary', 'text' => 'p']],
                ],
            ],
            'pages' => [
                ['key' => 'home', 'route' => '/', 'title' => 'Demo', 'slug' => '/', 'description' => ['select' => 'meta[name="description"]', 'attr' => 'content'], 'content' => ['hero', 'faq'],
                    'children' => [['key' => 'about', 'route' => '/about/', 'title' => 'About', 'slug' => '/about', 'content' => [['key' => 'credits', 'ctype' => 'text', 'generate' => 'imageCredits', 'fields' => ['header' => 'Credits']]]]]],
            ],
        ], $mappingOverrides);

        return new FixtureRun($root, $mapping, $assetsYaml, $writeTemplates, $dryRun);
    }

    public static function put(string $file, string $content): void
    {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, $content);
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     * @param array{int<0, 255>, int<0, 255>, int<0, 255>} $rgb
     */
    public static function png(int $width, int $height, array $rgb): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new \RuntimeException('GD unavailable', 1792200001);
        }
        $colour = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
        imagefill($image, 0, 0, $colour === false ? 0 : $colour);
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    public static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /**
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $assetsYaml
     */
    public static function context(string $root, array $mapping, array $assetsYaml, ImportOptions $options, ?ImportReport $report = null): FilterContext
    {
        $template = TemplateDefinition::load($root, 'demo');
        $snapshot = new Snapshot($template);
        $documents = [];
        foreach (array_keys($snapshot->routes()) as $route) {
            $documents[] = $snapshot->document($route);
        }

        return new FilterContext(
            $template,
            $snapshot,
            (new MappingLoader())->fromArray($mapping, 'demo'),
            AssetManifest::fromArray($assetsYaml),
            ArchetypeCatalog::load(dirname(__DIR__, 4) . '/Build/Data/archetypes.json'),
            ScopeMap::build($documents),
            new OutputWriter($root, $template->templateDir() . '/import.lock.json', $options->force),
            $report ?? new ImportReport(),
            $options,
        );
    }

    public static function document(FilterContext $context): ImportDocument
    {
        return ImportDocument::fromSnapshot($context->snapshot);
    }
}
