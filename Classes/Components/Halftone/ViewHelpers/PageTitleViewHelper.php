<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Halftone\ViewHelpers;

use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The navigation title (else the title) of a page by uid, as the visitor may see it (visibility
 * and language overlay through the frontend PageRepository); empty when it is not visible.
 * Halftone prints the desk a story was filed to beside it ("Transit · September 6, 2026") and
 * labels a story without a kicker of its own with that desk:
 *
 * ```html
 *   {ht:pageTitle(uid: record.pid)}
 * ```
 */
final class PageTitleViewHelper extends AbstractViewHelper
{
    /** @var array<int, string> per request */
    private static array $titles = [];

    public function initializeArguments(): void
    {
        $this->registerArgument('uid', 'int', 'Page uid', true);
    }

    public function render(): string
    {
        $uid = (int)$this->arguments['uid'];
        if ($uid <= 0) {
            return '';
        }
        if (!isset(self::$titles[$uid])) {
            $page = GeneralUtility::makeInstance(PageRepository::class)->getPage($uid);
            $title = trim((string)($page['nav_title'] ?? ''));
            self::$titles[$uid] = $title !== '' ? $title : (string)($page['title'] ?? '');
        }

        return self::$titles[$uid];
    }
}
