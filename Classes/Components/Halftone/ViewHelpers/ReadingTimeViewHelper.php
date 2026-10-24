<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Halftone\ViewHelpers;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Halftone's reading time of an article page, in whole minutes (at least 1): the words of the
 * page's text in the main column (core text/textmedia bodytext, colPos 0, default language)
 * at 200 a minute, the rate upstream's lib/content.ts uses. Computed, never stored, so a
 * story card and the article's own byline always agree with the text below.
 *
 * ```html
 *   <html xmlns:ht="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Halftone/ViewHelpers" …>
 *   {ht:readingTime(page: record.uid)} min
 * ```
 *
 * The page cache holds the result with the page; one query per page and request. Only live text
 * counts: workspace drafts keep the live pid, so without the workspace restriction an unpublished
 * edit would change the minutes on the live site. (A workspace preview counts the live text too.)
 */
final class ReadingTimeViewHelper extends AbstractViewHelper
{
    private const int WORDS_PER_MINUTE = 200;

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
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br />', '</p>', '</li>', '</h2>', '</h3>'], ' ', $html)), ENT_QUOTES | ENT_HTML5);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    private function countWords(int $page): int
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, 0));
        $rows = $queryBuilder
            ->select('bodytext')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($page, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('colPos', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('CType', $queryBuilder->createNamedParameter(['text', 'textmedia'], Connection::PARAM_STR_ARRAY)),
            )
            ->executeQuery()
            ->fetchFirstColumn();
        $words = 0;
        foreach ($rows as $bodytext) {
            $words += self::words(is_string($bodytext) ? $bodytext : '');
        }

        return $words;
    }
}
