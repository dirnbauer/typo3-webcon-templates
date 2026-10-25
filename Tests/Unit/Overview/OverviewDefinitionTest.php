<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Overview;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Overview\OverviewDefinition;

final class OverviewDefinitionTest extends TestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file instanceof \SplFileInfo && $file->isDir() ? rmdir($file->getPathname()) : unlink((string)$file);
            }
            rmdir($this->root);
        }
    }

    #[Test]
    public function theShippedDefinitionLoadsWithEveryFixture(): void
    {
        $extension = dirname(__DIR__, 3);
        $definition = OverviewDefinition::load($extension);

        self::assertSame('desiderio', $definition->site);
        self::assertSame('/templates', $definition->page['slug']);
        $keys = $definition->keys();
        self::assertSame(array_values(array_unique($keys)), $keys);
        foreach (['hero', 'jump', 'templates', 'technical', 'faq'] as $key) {
            self::assertContains($key, $keys);
        }
        $files = 0;
        $walk = function (array $record) use (&$walk, &$files, $definition): void {
            foreach ($record['files'] as $specs) {
                foreach ($specs as $spec) {
                    self::assertStringStartsWith('EXT:webcon_templates/' . OverviewDefinition::FIXTURE_DIR . '/', $spec['src']);
                    self::assertFileExists($definition->fixturePath($spec['src']));
                    $files++;
                }
            }
            foreach ($record['collections'] as $items) {
                foreach ($items as $item) {
                    $walk($item);
                }
            }
        };
        foreach ($definition->content as $element) {
            $walk($element);
        }
        self::assertGreaterThanOrEqual(21, $files, 'contact sheet, ten homes, eight inner pages, Visual Editor shots');
    }

    #[Test]
    public function theTemplateCardsLinkEveryTemplateOnce(): void
    {
        $definition = OverviewDefinition::load(dirname(__DIR__, 3));
        $cards = [];
        foreach ($definition->content as $element) {
            if ($element['key'] === 'templates') {
                $cards = $element['collections']['desiderio_blogteasers_posts'] ?? [];
            }
        }
        $links = array_map(static fn(array $card): mixed => $card['fields']['link'] ?? null, $cards);
        self::assertSame(
            ['{{template:odera}}', '{{template:ombra}}', '{{template:quell}}', '{{template:fernlow}}', '{{template:atelier-ko}}', '{{template:parley}}', '{{template:ocra}}', '{{template:halftone}}', '{{template:quiet-pages}}', '{{template:yoga-fitness}}'],
            $links,
        );
    }

    #[Test]
    public function theFilmWaitsForItsManifest(): void
    {
        $this->fixtureExtension();
        $definition = OverviewDefinition::load($this->root);
        self::assertSame(['hero'], $definition->keys());
        self::assertStringContainsString('film manifest missing', implode("\n", $definition->notes()));

        mkdir($this->root . '/Resources/Private/Fixtures/Overview/film');
        file_put_contents($this->root . '/Resources/Private/Fixtures/Overview/film/templates-film-0123abcd.mp4', 'mp4');
        file_put_contents($this->root . '/Resources/Private/Fixtures/Overview/film/templates-film-poster-0123abcd.jpg', 'jpg');
        file_put_contents($this->root . '/' . OverviewDefinition::FILM_MANIFEST, json_encode([
            'mp4' => 'templates-film-0123abcd.mp4',
            'poster' => 'templates-film-poster-0123abcd.jpg',
            'duration' => 60,
            'alt' => 'The ten templates, one after another.',
        ]));

        $definition = OverviewDefinition::load($this->root);
        self::assertSame(['hero', 'film'], $definition->keys());
        $film = $definition->content[1];
        self::assertSame('EXT:webcon_templates/Resources/Private/Fixtures/Overview/film/templates-film-0123abcd.mp4', $film['files']['video_file'][0]['src']);
        self::assertSame('The ten templates, one after another.', $film['files']['video_file'][0]['alternative']);
        self::assertSame(1, $film['files']['video_file'][0]['autoplay']);
        self::assertSame('The ten templates, one after another.', $film['files']['poster'][0]['alternative'], 'posterAlt falls back to alt');
        self::assertSame([], $film['files']['captions_file'], 'the manifest has no vtt: the optional captions are left out');
    }

    #[Test]
    public function anAnchorMustPointAtAnElement(): void
    {
        $this->fixtureExtension(['link' => '{{anchor:nowhere}}']);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('{{anchor:nowhere}}: no element with this key');
        OverviewDefinition::load($this->root);
    }

    #[Test]
    public function twoFilesForOneGlobAreAnError(): void
    {
        $this->fixtureExtension();
        file_put_contents($this->root . '/Resources/Private/Fixtures/Overview/templates-hero-99999999.webp', 'b');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('2 files match templates-hero-*.webp');
        OverviewDefinition::load($this->root);
    }

    #[Test]
    public function placeholdersResolveOrStayPending(): void
    {
        $value = '<a href="{{anchor:tech}}">Tech</a> and {{template:odera}}';
        self::assertSame([['anchor', 'tech', '{{anchor:tech}}'], ['template', 'odera', '{{template:odera}}']], OverviewDefinition::placeholders($value));
        self::assertSame(
            '<a href="t3://page?uid=1#c2">Tech</a> and t3://page?uid=7000',
            OverviewDefinition::resolve($value, static fn(string $kind, string $argument): string => $kind === 'anchor' ? 't3://page?uid=1#c2' : 't3://page?uid=7000'),
        );
        self::assertNull(OverviewDefinition::resolve($value, static fn(string $kind): ?string => $kind === 'anchor' ? null : 'x'));
    }

    #[Test]
    public function theMarkerCarriesTheKey(): void
    {
        $definition = OverviewDefinition::load(dirname(__DIR__, 3));
        self::assertSame('tech-js', OverviewDefinition::keyFromMarker($definition->marker('tech-js')));
        self::assertNull(OverviewDefinition::keyFromMarker('Something an editor wrote'));
    }

    /**
     * A minimal extension folder: a hero with one fixture and the film slot.
     *
     * @param array<string, string> $heroFields
     */
    private function fixtureExtension(array $heroFields = []): void
    {
        $this->root = sys_get_temp_dir() . '/webcon-overview-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/Resources/Private/Data/Overview', 0777, true);
        mkdir($this->root . '/Resources/Private/Fixtures/Overview', 0777, true);
        file_put_contents($this->root . '/Resources/Private/Fixtures/Overview/templates-hero-0123abcd.webp', 'a');
        file_put_contents($this->root . '/' . OverviewDefinition::DATA_FILE, json_encode([
            'site' => 'desiderio',
            'page' => ['slug' => '/templates', 'parent' => '/features', 'fields' => ['title' => 'Templates']],
            'content' => [
                ['key' => 'hero', 'ctype' => 'desiderio_hero', 'fields' => ['header' => 'Ten templates'] + $heroFields, 'files' => ['hero_image' => [['src' => 'templates-hero-*.webp', 'alt' => 'Ten home pages']]]],
                [
                    'key' => 'film',
                    'ctype' => 'desiderio_featurevideo',
                    'slot' => true,
                    'fields' => ['header' => 'Film'],
                    'files' => [
                        'video_file' => [['src' => 'film:mp4', 'alt' => 'film:alt', 'autoplay' => 1]],
                        'poster' => [['src' => 'film:poster', 'alt' => 'film:posterAlt|alt']],
                        'captions_file' => [['src' => 'film:vtt', 'slot' => true]],
                    ],
                ],
            ],
        ]));
    }
}
