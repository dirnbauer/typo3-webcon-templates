<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Themes;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Fernlow's sun badge and Quell's wide image link took their names from an
 * aria-label that differed from the words on screen (axe
 * label-content-name-mismatch, WCAG 2.5.3). The rebuild is ours: their names
 * are visually hidden text inside the link, next to what is visible.
 */
final class LinkNamesMatchVisibleTextTest extends TestCase
{
    private const THEMES = __DIR__ . '/../../../Resources/Private/Themes/';

    #[Test]
    public function theFernlowBadgeIsNamedByItsContent(): void
    {
        $badge = (string)file_get_contents(self::THEMES . 'Fernlow/Components/Molecule/Badge/Badge.fluid.html');
        self::assertDoesNotMatchRegularExpression('/<a class="badge"[^>]*aria-label/', $badge);
        self::assertStringContainsString('<a class="badge" href="{href}"><span class="sr">', $badge);
    }

    #[Test]
    public function theQuellWideLinkIsNamedByItsContent(): void
    {
        $banner = (string)file_get_contents(self::THEMES . 'Quell/ContentElements/banner/frontend.fluid.html');
        self::assertDoesNotMatchRegularExpression('/<a class="wide-link"[^>]*aria-label/', $banner);
        self::assertStringContainsString('<span class="sr">{data.cta_label}</span>', $banner);
    }
}
