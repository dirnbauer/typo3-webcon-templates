<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\YogaFitness\ViewHelpers;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Reading time of a Yoga Fitness journal article in whole minutes (at least 1): the words of
 * the page's core text and textmedia elements (default language) at 220 a minute, the rate of
 * upstream's src/utils/format.ts. Computed, never stored, so the card on the journal and the
 * article's own head always agree with the text.
 *
 * ```html
 *   <html xmlns:yf="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/YogaFitness/ViewHelpers" …>
 *   {yf:readingTime(page: record.uid)}
 * ```
 *
 * The page cache keeps the result with the page; one query per article and request.
 */
final class ReadingTimeViewHelper extends AbstractViewHelper
{
    private const int WORDS_PER_MINUTE = 220;

    /** @var array<int, int> page uid => minutes, per request */
    private static array $minutes = [];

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

        return self::$minutes[$page] ??= self::fromWords($this->countWords($page));
    }

    public static function fromWords(int $words): int
    {
        return max(1, (int)round($words / self::WORDS_PER_MINUTE));
    }

    public static function words(string $html): int
    {
        $text = html_entity_decode(strip_tags((string)preg_replace('/<[^>]+>/', ' $0', $html)), ENT_QUOTES | ENT_HTML5);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    private function countWords(int $page): int
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $rows = $queryBuilder
            ->select('header', 'bodytext')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($page, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('CType', $queryBuilder->createNamedParameter(['text', 'textmedia'], Connection::PARAM_STR_ARRAY)),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $words = 0;
        foreach ($rows as $row) {
            foreach (['header', 'bodytext'] as $column) {
                $words += self::words(is_string($row[$column] ?? null) ? $row[$column] : '');
            }
        }

        return $words;
    }
}
