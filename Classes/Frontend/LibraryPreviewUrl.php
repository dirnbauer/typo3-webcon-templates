<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Frontend;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;

/**
 * The element library preview URL of one record on one site:
 * <site base>?type=<elementLibrary.previewTypeNum>&elPreview=<uid>&cHash=…
 * (base set page type elementLibraryPreview, Architecture.md §7).
 *
 * Built exactly like Desiderio's PreviewUrlBuilder, which makes the URLs the
 * Visual Editor's "+" panel loads: the same parameters give the same page
 * cache entry, so what webcon-templates:library:warm-internal renders is what
 * the panel then reads. This extension does not depend on Desiderio, hence the
 * copy; keep the two in step (the lab check compares them, §7).
 */
final readonly class LibraryPreviewUrl
{
    public const int DEFAULT_TYPE_NUM = 1777200001;

    public function __construct(
        private CacheHashCalculator $cacheHashCalculator,
    ) {}

    public function build(Site $site, int $contentUid): string
    {
        $typeNum = $site->getSettings()->get('elementLibrary.previewTypeNum', self::DEFAULT_TYPE_NUM);
        $parameters = [
            'type' => is_numeric($typeNum) ? (int)$typeNum : self::DEFAULT_TYPE_NUM,
            'elPreview' => $contentUid,
        ];
        $cacheHash = $this->cacheHashCalculator->generateForParameters(
            http_build_query(['id' => $site->getRootPageId()] + $parameters, '', '&', PHP_QUERY_RFC3986)
        );
        if ($cacheHash !== '') {
            $parameters['cHash'] = $cacheHash;
        }

        return rtrim((string)$site->getBase(), '/') . '/?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }
}
