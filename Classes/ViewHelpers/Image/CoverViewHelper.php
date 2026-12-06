<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Image;

use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use Webconsulting\WebconTemplates\Imaging\CoverGeometry;

/**
 * Candidates for a photo drawn with object-fit: cover (see CoverGeometry).
 *
 * With `aspect` (the box's fixed shape, "4/5"), every candidate is cropped to
 * that shape; the result holds `srcset` and the crop strings `width` and
 * `height` of the largest one, for f:image's src:
 *
 * ```html
 *   <f:variable name="set" value="{tpl:image.cover(image: image, aspect: '4/5', maxWidth: 1200)}" />
 *   <f:image image="{image}" width="{set.width}" height="{set.height}" srcset="{set.srcset}" sizes="{sizes}" />
 * ```
 *
 * With `viewport` ("100vw 100vh": the box's size in viewport units) the photo
 * is not cropped and the result's `sizes` asks for the width cover draws.
 * The editor's crop area (cropVariant "default") is respected in both cases.
 */
final class CoverViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'object', 'File or file reference', true);
        $this->registerArgument('aspect', 'string', 'Box shape width/height, e.g. "4/5"; crops every candidate to it', false, '');
        $this->registerArgument('viewport', 'string', 'Box size in viewport units, e.g. "100vw 46vh; (min-width: 768px) 100vw 68vh"; returns a cover-aware sizes', false, '');
        $this->registerArgument('box', 'string', 'The tallest shape of a box whose shape changes at breakpoints, e.g. "8/7"; returns sizes scaled for cover, no crop', false, '');
        $this->registerArgument('sizes', 'string', 'The sizes to scale (with box)', false, '');
        $this->registerArgument('maxWidth', 'int', 'Widest candidate', false, 1600);
        $this->registerArgument('offsetX', 'int', 'Crop position, -100 (left) … 100 (right), as the CSS object-position', false, 0);
        $this->registerArgument('offsetY', 'int', 'Crop position, -100 (top) … 100 (bottom)', false, 0);
    }

    /**
     * @return array{srcset: string, width: string, height: string, sizes: string}
     */
    public function render(): array
    {
        $image = $this->arguments['image'];
        $result = ['srcset' => '', 'width' => '', 'height' => '', 'sizes' => ''];
        if (!$image instanceof FileInterface && !$image instanceof ExtbaseFileReference) {
            return $result;
        }
        $imageService = GeneralUtility::makeInstance(ImageService::class);
        $file = $imageService->getImage('', $image, false);
        $cropString = $file->hasProperty('crop') ? (string)$file->getProperty('crop') : '';
        $cropArea = CropVariantCollection::create($cropString)->getCropArea('default');
        $crop = $cropArea->isEmpty() ? null : $cropArea->makeAbsoluteBasedOnFile($file);
        $sourceWidth = (int)($crop?->getWidth() ?? $file->getProperty('width'));
        $sourceHeight = (int)($crop?->getHeight() ?? $file->getProperty('height'));

        if ((string)$this->arguments['box'] !== '') {
            $result['sizes'] = CoverGeometry::scaledSizes((string)$this->arguments['sizes'], (string)$this->arguments['box'], $sourceWidth, $sourceHeight);
            return $result;
        }
        if ((string)$this->arguments['viewport'] !== '') {
            $result['sizes'] = CoverGeometry::viewportCoverSizesList((string)$this->arguments['viewport'], $sourceWidth, $sourceHeight);
            return $result;
        }

        $candidates = CoverGeometry::croppedCandidates(
            $sourceWidth,
            $sourceHeight,
            (string)$this->arguments['aspect'],
            (int)$this->arguments['maxWidth'],
            (int)$this->arguments['offsetX'],
            (int)$this->arguments['offsetY'],
        );
        if ($candidates === []) {
            return $result;
        }
        $parts = [];
        foreach ($candidates as $candidate) {
            $processed = $imageService->applyProcessingInstructions($file, [
                'width' => $candidate['width'],
                'height' => $candidate['height'],
                'crop' => $crop,
            ]);
            $parts[] = $imageService->getImageUri($processed) . ' ' . $candidate['w'] . 'w';
        }
        $largest = $candidates[array_key_last($candidates)];
        return ['srcset' => implode(', ', $parts), 'width' => $largest['width'], 'height' => $largest['height'], 'sizes' => ''];
    }
}
