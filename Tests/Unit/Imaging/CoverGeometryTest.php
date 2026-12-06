<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Imaging;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Imaging\CoverGeometry;

/**
 * The arithmetic behind the cover slots (QA4, 2026-12-06: 153 template pages
 * were blurry because sizes described the box width while object-fit: cover
 * draws the photo by the box height).
 */
final class CoverGeometryTest extends TestCase
{
    #[Test]
    public function aFixedShapeIsCroppedAndNeverLargerThanTheSource(): void
    {
        // A 1536 x 1024 photo in a 4:5 arch: the widest 4:5 crop it holds is 819 x 1024.
        $candidates = CoverGeometry::croppedCandidates(1536, 1024, '4/5', 1600);
        self::assertSame([480, 800, 819], array_column($candidates, 'w'));
        self::assertSame(['480c', '800c', '819c'], array_column($candidates, 'width'));
        self::assertSame(['600c', '1000c', '1024c'], array_column($candidates, 'height'));
    }

    #[Test]
    public function theCropKeepsTheCssObjectPosition(): void
    {
        $candidates = CoverGeometry::croppedCandidates(1536, 1024, '1/1', 480, 100, -40);
        self::assertSame(['width' => '480c+100', 'height' => '480c-40', 'w' => 480, 'h' => 480], $candidates[0]);
    }

    #[Test]
    public function maxWidthLimitsTheLargestCandidate(): void
    {
        self::assertSame([480, 640], array_column(CoverGeometry::croppedCandidates(1536, 1024, '4/5', 640), 'w'));
    }

    #[Test]
    public function aViewportBoxAsksForTheWidthCoverDraws(): void
    {
        // Full-screen hero, 3:2 photo: on a screen narrower than 3:2 the height decides.
        self::assertSame('(max-aspect-ratio: 1500/1000) 150vh, 100vw', CoverGeometry::viewportCoverSizes(100, 100, 1536, 1024));
        self::assertSame('(max-aspect-ratio: 750/1000) 75vh, 100vw', CoverGeometry::viewportCoverSizes(100, 50, 1536, 1024));
    }

    #[Test]
    public function breakpointsAndShapesCombine(): void
    {
        self::assertSame(
            '(min-width: 768px) and (max-aspect-ratio: 1020/1000) 102vh, (min-width: 768px) 100vw, (max-aspect-ratio: 690/1000) 69vh, 100vw',
            CoverGeometry::viewportCoverSizesList('100vw 46vh; (min-width: 768px) 100vw 68vh', 1536, 1024),
        );
        self::assertSame(
            '(min-width: 1024px) and (max-aspect-ratio: 1500/1000) 150vh, (min-width: 1024px) 100vw, calc(92vw * 1.88)',
            CoverGeometry::viewportCoverSizesList('92vw 4/5; (min-width: 1024px) 100vw 100vh', 1536, 1024),
        );
    }

    #[Test]
    public function aBoxOfChangingShapeScalesSizesWithoutACrop(): void
    {
        self::assertSame('(min-width: 768px) calc(56vw * 1.31), calc(92vw * 1.31)', CoverGeometry::scaledSizes('(min-width: 768px) 56vw, 92vw', '8/7', 1536, 1024));
        // A box wider than the photo needs nothing more: width decides.
        self::assertSame('100vw', CoverGeometry::scaledSizes('100vw', '16/9', 1536, 1024));
    }

    #[Test]
    public function aPhotoIsDrawnNoLargerThanItsFileExceptAFullBleedBackground(): void
    {
        self::assertSame('max-inline-size:1200px;max-block-size:800px;margin-inline:auto', CoverGeometry::drawLimitStyle(1200, 800));
        self::assertSame('max-inline-size:1996px;max-block-size:1331px;margin-inline:auto', CoverGeometry::drawLimitStyle(1536, 1024, 1.3));
        self::assertSame('max-inline-size:1883px;max-block-size:1255px;margin-inline:auto', CoverGeometry::drawLimitStyle(1536, 1024, 1.3 / 1.06));
        self::assertSame('', CoverGeometry::drawLimitStyle(0, 0));
    }
}
