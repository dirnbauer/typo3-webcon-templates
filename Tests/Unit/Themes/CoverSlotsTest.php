<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Themes;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every slot a crawl of the lab's sites on 2026-12-05 found blurry or stretched states the
 * shape its photo is drawn in (aspect, box or viewport on the Picture/Photo
 * atom), so the file is fetched as wide as object-fit: cover draws it; and
 * Parley's and Ombra's stretched pictures keep their proportions.
 */
final class CoverSlotsTest extends TestCase
{
    private const THEMES = __DIR__ . '/../../../Resources/Private/Themes/';

    /** @return array<string, array{string, string}> file => a fragment the slot's call must contain */
    public static function slots(): array
    {
        return [
            'Fernlow arch (page head)' => ['Fernlow/Components/Organism/PageHead/PageHead.fluid.html', 'class="ph pg-arch" priority="{true}" maxWidth="1200" sizes="(min-width: 961px) 32vw, 80vw" aspect="4/5"'],
            'Fernlow page card' => ['Fernlow/Components/Molecule/PageCard/PageCard.fluid.html', 'aspect="4/5"'],
            'Fernlow text arch' => ['Fernlow/CoreContent/Templates/Textmedia.fluid.html', 'class="ph txt-arch rv" reveal="{true}" maxWidth="1200" sizes="(min-width: 961px) 24vw, 92vw" aspect="4/5"'],
            'Fernlow hero' => ['Fernlow/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh"'],
            'Atelier Kō page head' => ['AtelierKo/Components/Organism/PageHead/PageHead.fluid.html', 'viewport="100vw 50vh; (min-width: 768px) 100vw 72vh"'],
            'Atelier Kō article head' => ['AtelierKo/Components/Organism/ArticleHead/ArticleHead.fluid.html', 'viewport="100vw 46vh; (min-width: 768px) 100vw 68vh"'],
            'Atelier Kō hero (two shapes)' => ['AtelierKo/ContentElements/hero/frontend.fluid.html', 'box="8/7"'],
            'Halftone plate' => ['Halftone/Components/Organism/Plate/Plate.fluid.html', 'viewport="100vw 4/5; (min-width: 640px) 100vw 13/10"'],
            'Ocra piece' => ['Ocra/Components/Molecule/Piece/Piece.fluid.html', 'box="4/5"'],
            'Ocra split' => ['Ocra/Components/Organism/PageSplit/PageSplit.fluid.html', 'box="4/5"'],
            'Odera hero' => ['Odera/ContentElements/hero/frontend.fluid.html', 'viewport="92vw 4/5; (min-width: 1024px) 100vw 100vh"'],
            'Odera banner' => ['Odera/ContentElements/banner/frontend.fluid.html', 'viewport="100vw 86.4vh; (min-width: 768px) 100vw 129.6vh"'],
            'Odera page media' => ['Odera/Components/Organism/PageHead/PageHead.fluid.html', 'viewport="92vw 4/5; (min-width: 1024px) 92vw 78vh"'],
            'Ombra hero' => ['Ombra/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh"'],
            'Ombra interior' => ['Ombra/ContentElements/banner/frontend.fluid.html', 'viewport="100vw 70vh"'],
            'Ombra frame' => ['Ombra/Components/Atom/Frame/Frame.fluid.html', 'box="{box}"'],
            'Parley waitlist' => ['Parley/Templates/Pages/WebconParleyBare.fluid.html', 'viewport="50vw 100vh"'],
            'Quell hero' => ['Quell/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh"'],
            'Quiet Pages hero' => ['QuietPages/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh"'],
            'Yoga Fitness hero' => ['YogaFitness/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh"'],
            'Quell hero, zoomed by upstream CSS' => ['Quell/ContentElements/hero/frontend.fluid.html', 'viewport="100vw 100vh" zoom="1.06"'],
            'Yoga Fitness call to action, a background' => ['YogaFitness/ContentElements/cta/frontend.fluid.html', 'class="cta__bg" bleed="{true}"'],
            'Parley call to action, a background' => ['Parley/ContentElements/cta/frontend.fluid.html', 'class="cta__bg" bleed="{true}"'],
            'Yoga Fitness page hero' => ['YogaFitness/Components/Organism/PageHero/PageHero.fluid.html', "viewport=\"{f:if(condition: full, then: '100vw 100vh', else: '100vw 62vh')}\""],
        ];
    }

    #[Test]
    public function everyPictureAtomHandsTheShapeToTheCoverViewHelper(): void
    {
        $atoms = glob(self::THEMES . '*/Components/Atom/Picture/Picture.fluid.html') ?: [];
        self::assertCount(10, $atoms);
        foreach ($atoms as $atom) {
            $source = (string)file_get_contents($atom);
            foreach (['name="aspect"', 'name="viewport"', 'name="box"', 'tpl:image.cover(image: image, aspect: aspect', 'tpl:image.cover(image: image, viewport: viewport)', 'tpl:image.cover(image: image, box: box, sizes: sizes)', 'width="{width}" height="{height}" style="{drawLimit}"', 'tpl:image.drawLimit(image: image, aspect: aspect, bleed: isBleed, maxWidth: largest'] as $needle) {
                self::assertStringContainsString($needle, $source, basename(dirname($atom, 4)) . ' Picture atom');
            }
        }
    }

    #[Test]
    public function theSlotsTheCrawlFoundDeclareTheirShape(): void
    {
        foreach (self::slots() as $name => [$file, $fragment]) {
            self::assertStringContainsString($fragment, (string)file_get_contents(self::THEMES . $file), $name);
        }
    }

    #[Test]
    public function stretchedPicturesKeepTheirProportions(): void
    {
        $parley = (string)file_get_contents(self::THEMES . 'Parley/Css/overrides.css');
        self::assertMatchesRegularExpression('/\.cta__bg, \.hero__img \{ object-fit: cover; \}/', $parley);
        $ombra = (string)file_get_contents(self::THEMES . 'Ombra/Css/overrides.css');
        self::assertStringContainsString('.reservation-bg { height: auto; }', $ombra);
        $built = (string)file_get_contents(self::THEMES . '../../Public/Themes/Parley/Css/theme.css');
        self::assertStringContainsString('.cta__bg, .hero__img { object-fit: cover; }', $built, 'theme.css rebuilt (npm run build:css -- parley)');
    }
}
