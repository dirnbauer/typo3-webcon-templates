<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Themes;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Demo content links nowhere outside the site to a placeholder domain (QA4,
 * 2026-12-06: Yoga Fitness linked "Website" to example.com on all 31 pages).
 * E-mail addresses on example.com stay: they are the fictional studios'
 * contact data and reach no one (RFC 2606).
 */
final class NoPlaceholderLinksTest extends TestCase
{
    #[Test]
    public function noTemplateSettingLinksToAPlaceholderDomain(): void
    {
        $files = glob(__DIR__ . '/../../../Configuration/Sets/*/settings.yaml') ?: [];
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('#https?://(www\.)?example\.(com|org|net)#i', (string)file_get_contents($file), basename(dirname($file)));
        }
    }
}
