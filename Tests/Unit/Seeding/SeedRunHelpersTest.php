<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\Run\SeedRun;

final class SeedRunHelpersTest extends TestCase
{
    #[Test]
    public function newIdsAreStableAndFreeOfUnderscores(): void
    {
        // DataHandler's remap stack splits a NEW id with an underscore into "<table>_<uid>":
        // inline children and file references named NEW_… were never attached (seen in the lab).
        $id = SeedRun::newId('_scratch|rec:home/hero/webcon_items/0');
        self::assertMatchesRegularExpression('/^NEW[0-9a-f]{24}$/', $id);
        self::assertStringNotContainsString('_', $id);
        self::assertSame($id, SeedRun::newId('_scratch|rec:home/hero/webcon_items/0'));
        self::assertNotSame($id, SeedRun::newId('_scratch|rec:home/hero/webcon_items/1'));
    }

    #[Test]
    public function normaliseIgnoresWhitespaceTheRteTransformationChanges(): void
    {
        self::assertSame(SeedRun::normalise("<p>One</p>\n<p>Two  words</p>"), SeedRun::normalise('<p>One</p><p>Two words</p>'));
        self::assertSame('7', SeedRun::normalise(7));
        self::assertSame('', SeedRun::normalise(null));
        self::assertNotSame(SeedRun::normalise('<p>One</p>'), SeedRun::normalise('<p>One!</p>'));
    }
}
