<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Seeding;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

final class ReservedBlocksTest extends TestCase
{
    #[Test]
    public function blocksFollowTheContract(): void
    {
        self::assertSame(
            ['odera' => 7000, 'ombra' => 7010, 'quell' => 7020, 'fernlow' => 7030, 'atelier-ko' => 7040, 'parley' => 7050, 'ocra' => 7060, 'halftone' => 7070, 'quiet-pages' => 7080, 'yoga-fitness' => 7090],
            array_map(static fn (array $block): int => $block[1], ReservedBlocks::BLOCKS)
        );
    }

    #[Test]
    public function placeholdersAreAscendingWithTheSentinelLast(): void
    {
        $uids = ReservedBlocks::placeholderUids();
        $sorted = $uids;
        sort($sorted);
        self::assertSame($sorted, $uids);
        self::assertCount(31, $uids);
        self::assertSame(ReservedBlocks::SENTINEL_UID, end($uids));
        self::assertSame(7099, ReservedBlocks::SENTINEL_UID);
        foreach (ReservedBlocks::BLOCKS as [, $root]) {
            self::assertContains($root, $uids);
            self::assertContains($root + 1, $uids);
            self::assertContains($root + 2, $uids);
        }
    }

    #[Test]
    public function parentsComeBeforeTheirChildren(): void
    {
        $seen = [0 => true];
        foreach (ReservedBlocks::placeholders() as $placeholder) {
            self::assertArrayHasKey($placeholder['pid'], $seen, sprintf('pid of %d', $placeholder['uid']));
            $seen[$placeholder['uid']] = true;
        }
    }

    #[Test]
    public function placeholdersAreHiddenSystemPages(): void
    {
        $odera = ReservedBlocks::placeholderFor(7000);
        self::assertNotNull($odera);
        self::assertTrue($odera['isSiteRoot']);
        self::assertSame(0, $odera['pid']);
        self::assertSame(254, ReservedBlocks::placeholderFor(7002)['doktype'] ?? null);
        self::assertSame(7090, ReservedBlocks::placeholderFor(7091)['pid'] ?? null);
        self::assertNull(ReservedBlocks::placeholderFor(7003));
    }

    #[Test]
    public function spareUidsBelongToTheirBlockOnly(): void
    {
        self::assertTrue(ReservedBlocks::isSpareUidOf('odera', 7001));
        self::assertTrue(ReservedBlocks::isSpareUidOf('odera', 7009));
        self::assertFalse(ReservedBlocks::isSpareUidOf('odera', 7000));
        self::assertFalse(ReservedBlocks::isSpareUidOf('odera', 7010));
        self::assertFalse(ReservedBlocks::isSpareUidOf('unknown', 7001));
        self::assertTrue(ReservedBlocks::inRange(7099));
        self::assertFalse(ReservedBlocks::inRange(7100));
    }
}
