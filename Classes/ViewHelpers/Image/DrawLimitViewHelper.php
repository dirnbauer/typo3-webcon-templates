<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\ViewHelpers\Image;

use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use Webconsulting\WebconTemplates\Imaging\CoverGeometry;

/**
 * The inline style that keeps a photo from being drawn larger than its file
 * (CoverGeometry::drawLimitStyle()): the file is the source, or the editor's
 * crop of it, or the crop to `aspect` the Picture atom requests. `bleed`
 * allows a full-bleed background 1.3 times its file.
 *
 * ```html
 *   <f:image … style="{tpl:image.drawLimit(image: image, aspect: aspect, bleed: 1)}" />
 * ```
 */
final class DrawLimitViewHelper extends AbstractViewHelper
{
    public const BLEED_FACTOR = 1.3;

    public function initializeArguments(): void
    {
        $this->registerArgument('image', 'object', 'File or file reference', true);
        $this->registerArgument('aspect', 'string', 'The crop the atom requests ("4/5"), if any', false, '');
        $this->registerArgument('bleed', 'bool', 'A full-bleed background photo', false, false);
        $this->registerArgument('maxWidth', 'int', 'The widest file the atom offers (0: the source)', false, 0);
        $this->registerArgument('zoom', 'float', 'A CSS scale the template draws the img with (Quell\'s hero: 1.06); the limit leaves room for it', false, 1.0);
    }

    public function render(): string
    {
        $image = $this->arguments['image'];
        if (!$image instanceof FileInterface && !$image instanceof ExtbaseFileReference) {
            return '';
        }
        $file = GeneralUtility::makeInstance(ImageService::class)->getImage('', $image, false);
        $cropString = $file->hasProperty('crop') ? (string)$file->getProperty('crop') : '';
        $cropArea = CropVariantCollection::create($cropString)->getCropArea('default');
        $crop = $cropArea->isEmpty() ? null : $cropArea->makeAbsoluteBasedOnFile($file);
        $width = (int)($crop?->getWidth() ?? $file->getProperty('width'));
        $height = (int)($crop?->getHeight() ?? $file->getProperty('height'));
        $maxWidth = (int)$this->arguments['maxWidth'] > 0 ? (int)$this->arguments['maxWidth'] : PHP_INT_MAX;
        if ((string)$this->arguments['aspect'] !== '') {
            $candidates = CoverGeometry::croppedCandidates($width, $height, (string)$this->arguments['aspect'], $maxWidth);
            $largest = $candidates[array_key_last($candidates)] ?? null;
            if ($largest !== null) {
                [$width, $height] = [$largest['w'], $largest['h']];
            }
        } elseif ($width > $maxWidth) {
            // The widest file offered is a scaled copy of the source.
            [$width, $height] = [$maxWidth, (int)round($height * $maxWidth / $width)];
        }

        $zoom = max(1.0, (float)$this->arguments['zoom']);

        return CoverGeometry::drawLimitStyle($width, $height, ((bool)$this->arguments['bleed'] ? self::BLEED_FACTOR : 1.0) / $zoom);
    }
}
