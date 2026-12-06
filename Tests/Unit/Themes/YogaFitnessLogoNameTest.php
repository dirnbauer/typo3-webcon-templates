<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Themes;

use PHPUnit\Framework\TestCase;

/**
 * The logo link shows the word mark "yogafitness". Named by an aria-label
 * "Yoga Fitness home", its name did not contain the shown text (WCAG 2.5.3,
 * axe label-content-name-mismatch on 33 pages, found by a crawl of the lab's sites on 2026-12-05).
 */
final class YogaFitnessLogoNameTest extends TestCase
{
    public function testTheLogoLinkIsNamedByItsContent(): void
    {
        foreach (['SiteHeader', 'SiteFooter'] as $organism) {
            $html = (string)file_get_contents(dirname(__DIR__, 3) . '/Resources/Private/Themes/YogaFitness/Components/Organism/' . $organism . '/' . $organism . '.fluid.html');
            self::assertMatchesRegularExpression('#<a class="logo" href="\{homeLink\}">#', $html, $organism);
            self::assertStringContainsString('<span class="logo__word">{word}</span><span class="sr-only">', $html, $organism);
        }
    }
}
