<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/** Tag the source pages before a menu or query applies filters and limits. */
final class PageDependencies
{
    /** @param array<string, mixed> $conf */
    #[AsAllowedCallable]
    public function collect(string $content, array $conf, ServerRequestInterface $request): string
    {
        $ids = array_filter(GeneralUtility::intExplode(',', $content, true), static fn(int $id): bool => $id > 0);
        $depth = is_numeric($conf['recursive'] ?? null) ? (int)$conf['recursive'] : 0;
        if ($depth > 0 && $ids !== []) {
            // Expand pidInList once, using the same API as ContentObjectRenderer.
            $ids = GeneralUtility::makeInstance(PageRepository::class)->getPageIdsRecursive(array_values($ids), $depth);
            $content = implode(',', $ids);
        }
        $collector = $request->getAttribute('frontend.cache.collector');
        if ($collector instanceof CacheDataCollectorInterface) {
            foreach ($ids as $id) {
                $collector->addCacheTags(new CacheTag('pageId_' . $id));
            }
        }

        return $content;
    }
}
