<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Imaging;

/**
 * The image sizes a box with object-fit: cover needs.
 *
 * The templates take over upstream CSS that shows most photos with
 * object-fit: cover in a box of another shape than the photo: a 3:2 photo in a
 * 4:5 arch, a landscape hero filling a phone screen. `sizes` describes the
 * box's WIDTH, so the browser picks a file as wide as the box, and cover then
 * enlarges it to the box's height: 1.9 times in the Fernlow arches, 3.2 times
 * in the full-screen heroes on a phone. That is what made 153 template pages
 * blurry.
 *
 * Two answers, both pure arithmetic here and tested without TYPO3:
 *
 * - A box of a fixed shape (CSS aspect-ratio) gets every candidate cropped to
 *   that shape by TYPO3's processing ("800c" x "1000c"). The file then has the
 *   box's shape, `sizes` (the box width) is exact, and the CSS position of the
 *   photo is kept as the crop offset (-100 left/top … 100 right/bottom).
 * - A box sized by the viewport (100vw × 100vh, 100vw × 50vh) changes its shape
 *   with the screen, so it keeps the uncropped photo and gets a `sizes` that
 *   asks for the width cover will actually draw: the box height times the
 *   photo's aspect ratio wherever that is more than the box width.
 *
 * Never larger than the source: the largest candidate is the widest crop the
 * source (or the editor's crop area) holds.
 */
final class CoverGeometry
{
    /** @var list<int> */
    public const CANDIDATES = [480, 800, 1200, 1600, 2400];

    /**
     * @param string $aspect box width/height as "4/5", "16/10" or "1.6"
     * @param list<int> $candidates
     * @return list<array{width: string, height: string, w: int, h: int}> smallest first; the last one is the src
     */
    public static function croppedCandidates(
        int $sourceWidth,
        int $sourceHeight,
        string $aspect,
        int $maxWidth,
        int $offsetX = 0,
        int $offsetY = 0,
        array $candidates = self::CANDIDATES,
    ): array {
        $ratio = self::ratio($aspect);
        if ($ratio <= 0.0 || $sourceWidth <= 0 || $sourceHeight <= 0) {
            return [];
        }
        // The widest crop of this shape the source holds, and no wider than asked.
        $largest = (int)min($maxWidth, $sourceWidth, floor($sourceHeight * $ratio));
        if ($largest < 1) {
            return [];
        }
        $widths = array_values(array_filter($candidates, static fn(int $w): bool => $w < $largest));
        $widths[] = $largest;
        $x = self::offset($offsetX);
        $y = self::offset($offsetY);
        return array_map(static function (int $w) use ($ratio, $x, $y): array {
            $h = max(1, (int)round($w / $ratio));
            return ['width' => $w . 'c' . $x, 'height' => $h . 'c' . $y, 'w' => $w, 'h' => $h];
        }, $widths);
    }

    /**
     * `sizes` for a box of boxWidthVw × boxHeightVh under object-fit: cover:
     * the drawn width is max(box width, box height × photo ratio).
     */
    public static function viewportCoverSizes(float $boxWidthVw, float $boxHeightVh, int $sourceWidth, int $sourceHeight): string
    {
        if ($sourceWidth <= 0 || $sourceHeight <= 0 || $boxWidthVw <= 0 || $boxHeightVh <= 0) {
            return self::number($boxWidthVw) . 'vw';
        }
        $photo = $sourceWidth / $sourceHeight;
        // The height wins while the viewport is narrower than this ratio (width/height).
        $threshold = $boxHeightVh * $photo / $boxWidthVw;
        return sprintf(
            '(max-aspect-ratio: %d/1000) %svh, %svw',
            (int)round($threshold * 1000),
            self::number($boxHeightVh * $photo),
            self::number($boxWidthVw),
        );
    }

    /**
     * The same for a box whose viewport size changes at breakpoints:
     * "100vw 46vh; (min-width: 768px) 100vw 68vh". An entry may give a fixed
     * shape instead of a height ("92vw 4/5"). Later entries are the wider
     * breakpoints; they come first in `sizes`, where the first match wins.
     */
    public static function viewportCoverSizesList(string $boxes, int $sourceWidth, int $sourceHeight): string
    {
        $parts = [];
        foreach (array_reverse(array_filter(array_map('trim', explode(';', $boxes)))) as $box) {
            $media = '';
            if (preg_match('/^(\(.*\))\s+(.+)$/', $box, $m)) {
                $media = $m[1];
                $box = $m[2];
            }
            $tokens = preg_split('/\s+/', trim($box)) ?: [];
            $w = (float)str_replace('vw', '', $tokens[0] ?? '100');
            $second = $tokens[1] ?? '100vh';
            if (str_contains($second, '/')) {
                // "92vw 4/5": a box of a fixed shape whose width is a share of the viewport.
                $sizes = self::scaledSizes(self::number($w) . 'vw', $second, $sourceWidth, $sourceHeight);
            } else {
                $sizes = self::viewportCoverSizes($w, (float)str_replace('vh', '', $second), $sourceWidth, $sourceHeight);
            }
            if ($media === '') {
                $parts[] = $sizes;
                continue;
            }
            // "(max-aspect-ratio: …) Xvh, Yvw" under a breakpoint: both conditions joined.
            foreach (array_map('trim', explode(',', $sizes)) as $entry) {
                $parts[] = str_starts_with($entry, '(') ? $media . ' and ' . $entry : $media . ' ' . $entry;
            }
        }
        return implode(', ', $parts);
    }

    /**
     * `sizes` for a box whose shape changes at breakpoints (aspect-ratio 4/3 on
     * phones, 8/7 from md): no crop, which would change the composition, but
     * every length of `sizes` scaled by the factor cover needs in the TALLEST of
     * those shapes. A wider shape then gets a slightly larger file than it
     * needs, never a smaller one.
     */
    public static function scaledSizes(string $sizes, string $tallestBox, int $sourceWidth, int $sourceHeight): string
    {
        $box = self::ratio($tallestBox);
        if ($box <= 0.0 || $sourceWidth <= 0 || $sourceHeight <= 0) {
            return $sizes;
        }
        $factor = round(max(1.0, ($sourceWidth / $sourceHeight) / $box), 2);
        if ($factor <= 1.0) {
            return $sizes;
        }
        $entries = [];
        foreach (self::splitSizes($sizes) as $entry) {
            // The length is the last token; a media condition may precede it.
            if (preg_match('/^(\(.*\)\s+)?(.+)$/s', $entry, $m) === 1) {
                $entries[] = $m[1] . 'calc(' . trim($m[2]) . ' * ' . self::number($factor) . ')';
            }
        }
        return implode(', ', $entries);
    }

    /**
     * @return list<string>
     */
    private static function splitSizes(string $sizes): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        for ($i = 0, $n = strlen($sizes); $i < $n; $i++) {
            $c = $sizes[$i];
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $parts[] = trim(substr($sizes, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $parts[] = trim(substr($sizes, $start));
        return array_values(array_filter($parts, static fn(string $p): bool => $p !== ''));
    }

    /**
     * The most a photo may be drawn: its file's width (and the height that
     * goes with it), times $factor. A full-bleed background may go to 1.3
     * times its file on screens wider than the file (the upstream templates
     * ship no larger sources, Documentation/Images.md); anything else to 1.
     * The img is centred within that limit (margin: auto), so a wider box
     * shows its own background beside the photo instead of a blurred one.
     */
    public static function drawLimitStyle(int $fileWidth, int $fileHeight, float $factor = 1.0): string
    {
        if ($fileWidth <= 0 || $fileHeight <= 0) {
            return '';
        }

        return sprintf(
            'max-inline-size:%dpx;max-block-size:%dpx;margin-inline:auto',
            (int)floor($fileWidth * $factor),
            (int)floor($fileHeight * $factor),
        );
    }

    public static function ratio(string $aspect): float
    {
        $aspect = trim($aspect);
        if (preg_match('#^(\d+(?:\.\d+)?)\s*[/:]\s*(\d+(?:\.\d+)?)$#', $aspect, $m)) {
            return (float)$m[2] > 0 ? (float)$m[1] / (float)$m[2] : 0.0;
        }
        return is_numeric($aspect) ? (float)$aspect : 0.0;
    }

    private static function offset(int $offset): string
    {
        $offset = max(-100, min(100, $offset));
        return $offset === 0 ? '' : ($offset > 0 ? '+' . $offset : (string)$offset);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
