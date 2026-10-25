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
    public function placeholdersAreAscendingWithTheLastFormDataFolderLast(): void
    {
        $uids = ReservedBlocks::placeholderUids();
        $sorted = $uids;
        sort($sorted);
        self::assertSame($sorted, $uids);
        self::assertCount(31 + 10 + 1 + 10, $uids);
        self::assertSame(7929, end($uids), 'the highest uid comes last, so AUTO_INCREMENT ends past the reservation');
        self::assertSame(7099, ReservedBlocks::SENTINEL_UID);
        self::assertSame(array_values(array_filter($uids, static fn (int $uid): bool => $uid <= 7099)), array_slice($uids, 0, 31));
        foreach (ReservedBlocks::BLOCKS as [, $root]) {
            self::assertContains($root, $uids);
            self::assertContains($root + 1, $uids);
            self::assertContains($root + 2, $uids);
        }
    }

    #[Test]
    public function libraryAndFormDataFoldersFollowTheRegistryOrder(): void
    {
        self::assertSame(7900, ReservedBlocks::libraryUid('odera'));
        self::assertSame(7901, ReservedBlocks::libraryUid('ombra'));
        self::assertSame(7909, ReservedBlocks::libraryUid('yoga-fitness'));
        self::assertNull(ReservedBlocks::libraryUid('unknown'));
        self::assertSame(7920, ReservedBlocks::formDataUid('odera'));
        self::assertSame(7928, ReservedBlocks::formDataUid('quiet-pages'));
        self::assertSame(7929, ReservedBlocks::formDataUid('yoga-fitness'));
        self::assertSame(range(7920, 7929), array_values(ReservedBlocks::formDataUids()));
        foreach (ReservedBlocks::BLOCKS as $slug => [, $root]) {
            $library = ReservedBlocks::placeholderFor((int)ReservedBlocks::libraryUid($slug));
            $formData = ReservedBlocks::placeholderFor((int)ReservedBlocks::formDataUid($slug));
            self::assertSame([$root, 254, ReservedBlocks::ROLE_LIBRARY, true], [$library['pid'] ?? null, $library['doktype'] ?? null, $library['role'] ?? null, $library['hidden'] ?? null]);
            self::assertSame([$root, 254, ReservedBlocks::ROLE_FORM_DATA, true], [$formData['pid'] ?? null, $formData['doktype'] ?? null, $formData['role'] ?? null, $formData['hidden'] ?? null]);
        }
    }

    #[Test]
    public function theDividerIsAVisibleRootLevelSpacer(): void
    {
        $divider = ReservedBlocks::placeholderFor(ReservedBlocks::DIVIDER_UID);
        self::assertNotNull($divider);
        self::assertSame(7910, $divider['uid']);
        self::assertSame(0, $divider['pid']);
        self::assertSame(199, $divider['doktype']);
        self::assertSame('Templates', $divider['title']);
        self::assertFalse($divider['hidden']);
        self::assertFalse($divider['isSiteRoot']);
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
        self::assertTrue(ReservedBlocks::inFolderRange(7900));
        self::assertTrue(ReservedBlocks::inFolderRange(7929));
        self::assertFalse(ReservedBlocks::inFolderRange(7930));
        self::assertSame([[7000, 7099], [7900, 7929]], ReservedBlocks::guardedRanges());
    }
}
