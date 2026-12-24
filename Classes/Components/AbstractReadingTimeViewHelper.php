<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

abstract class AbstractReadingTimeViewHelper extends AbstractViewHelper
{
    /** @var \WeakMap<CacheDataCollectorInterface, array<class-string, array<int, int>>>|null */
    private static ?\WeakMap $minutes = null;

    public function initializeArguments(): void
    {
        $this->registerArgument('page', 'int', 'Uid of the article page', true);
    }

    public function render(): int
    {
        $page = (int)$this->arguments['page'];
        if ($page <= 0) {
            return 1;
        }
        $request = $this->renderingContext?->hasAttribute(ServerRequestInterface::class)
            ? $this->renderingContext->getAttribute(ServerRequestInterface::class) : null;
        $collector = $request instanceof ServerRequestInterface ? $request->getAttribute('frontend.cache.collector') : null;
        if (!$collector instanceof CacheDataCollectorInterface) {
            return static::fromWords($this->countWords($page));
        }

        // A story card depends on the article's text, even when it has none yet.
        $collector->addCacheTags(new CacheTag('pageId_' . $page));
        self::$minutes ??= new \WeakMap();
        self::$minutes[$collector] ??= [];

        return self::$minutes[$collector][static::class][$page] ??= static::fromWords($this->countWords($page));
    }

    abstract public static function fromWords(int $words): int;

    abstract protected function countWords(int $page): int;
}
