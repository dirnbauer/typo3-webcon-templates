<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Raster → WebP within the budget of contract §6: longest edge ≤ 2400 px,
 * file ≤ 350 KB. Imagick first (strips metadata), GD as fallback. A WebP that
 * is already within budget is shipped byte-identical (no generation loss).
 */
final class ImageConverter
{
    public const int MAX_EDGE = 2400;
    public const int MAX_BYTES = 358400;
    private const array QUALITIES = [82, 76, 70, 64, 58];

    public function __construct(
        private readonly int $maxEdge = self::MAX_EDGE,
        private readonly int $maxBytes = self::MAX_BYTES,
    ) {}

    public function engine(): string
    {
        if (class_exists(\Imagick::class) && in_array('WEBP', \Imagick::queryFormats('WEBP'), true)) {
            return 'imagick';
        }
        if (function_exists('imagewebp')) {
            return 'gd';
        }

        return 'none';
    }

    /**
     * @return array{bytes: string, width: int, height: int, reencoded: bool}
     */
    public function toWebp(string $file): array
    {
        $size = @getimagesize($file);
        if ($size === false) {
            throw new ImporterException(sprintf('%s is not a readable image.', $file), 1792100801);
        }
        [$width, $height] = [$size[0], $size[1]];
        $original = (string)file_get_contents($file);
        if ($size['mime'] === 'image/webp' && max($width, $height) <= $this->maxEdge && strlen($original) <= $this->maxBytes) {
            return ['bytes' => $original, 'width' => $width, 'height' => $height, 'reencoded' => false];
        }

        return match ($this->engine()) {
            'imagick' => $this->imagick($file, $width, $height),
            'gd' => $this->gd($file, $width, $height),
            default => throw new ImporterException('Neither Imagick nor GD with WebP support is available (run the importer in ddev).', 1792100802),
        };
    }

    /**
     * @return array{bytes: string, width: int, height: int, reencoded: bool}
     */
    private function imagick(string $file, int $width, int $height): array
    {
        $scale = min(1.0, $this->maxEdge / max($width, $height));
        for ($attempt = 0; $attempt < 6; $attempt++) {
            foreach (self::QUALITIES as $quality) {
                $image = new \Imagick($file);
                $image->setIteratorIndex(0);
                $image->stripImage();
                $w = max(1, (int)round($width * $scale));
                $h = max(1, (int)round($height * $scale));
                if ($w !== $width || $h !== $height) {
                    $image->resizeImage($w, $h, \Imagick::FILTER_LANCZOS, 1.0);
                }
                $image->setImageFormat('webp');
                $image->setOption('webp:method', '6');
                $image->setImageCompressionQuality($quality);
                $bytes = $image->getImageBlob();
                $image->clear();
                if (strlen($bytes) <= $this->maxBytes) {
                    return ['bytes' => $bytes, 'width' => $w, 'height' => $h, 'reencoded' => true];
                }
            }
            $scale *= 0.85;
        }
        throw new ImporterException(sprintf('%s does not fit %d KB even at %d px.', $file, intdiv($this->maxBytes, 1024), (int)($this->maxEdge * $scale)), 1792100803);
    }

    /**
     * @return array{bytes: string, width: int, height: int, reencoded: bool}
     */
    private function gd(string $file, int $width, int $height): array
    {
        $source = @imagecreatefromstring((string)file_get_contents($file));
        if ($source === false) {
            throw new ImporterException(sprintf('GD cannot read %s.', $file), 1792100804);
        }
        $scale = min(1.0, $this->maxEdge / max($width, $height));
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $w = max(1, (int)round($width * $scale));
            $h = max(1, (int)round($height * $scale));
            $canvas = $source;
            if ($w !== $width || $h !== $height) {
                $scaled = imagescale($source, $w, $h, IMG_BICUBIC);
                if ($scaled === false) {
                    throw new ImporterException(sprintf('GD cannot scale %s.', $file), 1792100805);
                }
                $canvas = $scaled;
            }
            foreach (self::QUALITIES as $quality) {
                ob_start();
                imagewebp($canvas, null, $quality);
                $bytes = (string)ob_get_clean();
                if (strlen($bytes) <= $this->maxBytes) {
                    return ['bytes' => $bytes, 'width' => $w, 'height' => $h, 'reencoded' => true];
                }
            }
            $scale *= 0.85;
        }
        throw new ImporterException(sprintf('%s does not fit %d KB.', $file, intdiv($this->maxBytes, 1024)), 1792100806);
    }
}
