<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Themes;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use Webconsulting\WebconTemplates\Components\AbstractReadingTimeViewHelper;
use Webconsulting\WebconTemplates\Frontend\PageDependencies;

final class PageDependenciesTest extends TestCase
{
    public function testTagsEveryDirectoryBeforeResultsAreKnown(): void
    {
        $collector = new CacheDataCollector();
        $request = new ServerRequest()->withAttribute('frontend.cache.collector', $collector);
        $ids = '42, 17,42,0';
        self::assertSame($ids, (new PageDependencies())->collect($ids, [], $request));
        self::assertSame(['pageId_42', 'pageId_17'], array_column($collector->getCacheTags(), 'name'));
        self::assertSame($ids, (new PageDependencies())->collect($ids, [], new ServerRequest()));
    }

    public function testReadingTimeMemoIsScopedToTheRenderingRequest(): void
    {
        $helper = new class extends AbstractReadingTimeViewHelper {
            public int $calls = 0;

            protected function countWords(int $page): int
            {
                return ++$this->calls;
            }

            public static function fromWords(int $words): int
            {
                return $words;
            }
        };
        $helper->setArguments(['page' => 17]);
        foreach ([1, 2] as $expected) {
            $collector = new CacheDataCollector();
            $request = new ServerRequest()->withAttribute('frontend.cache.collector', $collector);
            $context = self::createStub(RenderingContextInterface::class);
            $context->method('hasAttribute')->willReturn(true);
            $context->method('getAttribute')->willReturnMap([[ServerRequestInterface::class, $request]]);
            $helper->setRenderingContext($context);
            self::assertSame([$expected, $expected], [$helper->render(), $helper->render()]);
            self::assertSame($expected, $helper->calls);
            self::assertSame(['pageId_17'], array_column($collector->getCacheTags(), 'name'));
        }
    }
}
