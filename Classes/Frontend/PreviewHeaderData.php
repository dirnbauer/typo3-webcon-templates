<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * The theme's `page.headerData` (font preloads, colour-scheme meta, favicon)
 * on the element library preview page (base set `elementLibraryPreview`,
 * Architecture.md section 7).
 *
 * The base set defines the preview PAGE, but a theme set's TypoScript comes
 * after it, so `headerData < page.headerData` there would copy only the base
 * set's (empty) header data. This USER object reads `page.headerData` from the
 * final TypoScript of the request instead and renders it, so a preview gets
 * the same head entries as a page of the template, whatever the theme adds.
 */
final class PreviewHeaderData
{
    private ?ContentObjectRenderer $cObj = null;

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /**
     * @param array<array-key, mixed> $conf
     */
    #[AsAllowedCallable]
    public function render(string $content, array $conf, ServerRequestInterface $request): string
    {
        $typoScript = $request->getAttribute('frontend.typoscript');
        if ($this->cObj === null || !$typoScript instanceof FrontendTypoScript) {
            return '';
        }
        $page = $typoScript->getSetupArray()['page.'] ?? null;
        $headerData = is_array($page) ? ($page['headerData.'] ?? null) : null;

        return is_array($headerData) ? $this->cObj->cObjGet($headerData, 'page.headerData.') : '';
    }
}
