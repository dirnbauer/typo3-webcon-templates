<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Configuration\Event\AfterFlexFormDataStructureIdentifierInitializedEvent;
use TYPO3\CMS\Core\Configuration\Event\AfterFlexFormDataStructureParsedEvent;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\MathUtility;
use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * The form guard (Architecture.md §3): the Form element of a site offers only
 * the definitions that belong to it.
 *
 * Template form definitions are form_definition records in the template's
 * "Form data" folder (7920-7929). core's form listener fills the
 * `settings.persistenceIdentifier` select with every definition the backend
 * user may read, install-wide; this listener (running right after it) keeps
 *
 *   - on a template site: the definitions in that template's folder,
 *   - on any other site: everything except template definitions,
 *
 * plus the empty item and the value the element already has (never hide a
 * selection). Page TSconfig cannot do this: a definition's identifier is its
 * record uid, which differs per installation. The site is resolved from the
 * content element's page and travels in the data structure identifier.
 */
final class TemplateFormGuard
{
    /** Key in the flexform data structure identifier: the site's form data folder, 0 = not a template site. */
    public const string IDENTIFIER_KEY = 'webcon-templates-form-folder';

    private const string FIELD = 'settings.persistenceIdentifier';

    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly ConnectionPool $connectionPool,
    ) {}

    #[AsEventListener('webcon-templates/form-guard-identifier', after: 'form-framework/modify-data-structure-identifier')]
    public function addSiteToIdentifier(AfterFlexFormDataStructureIdentifierInitializedEvent $event): void
    {
        $row = $event->getRow();
        if ($event->getTableName() !== 'tt_content' || $event->getFieldName() !== 'pi_flexform' || ($row['CType'] ?? '') !== 'form_formframework') {
            return;
        }
        $identifier = $event->getIdentifier();
        $identifier[self::IDENTIFIER_KEY] = (string)$this->formFolderOfPage(MathUtility::canBeInterpretedAsInteger($row['pid'] ?? null) ? (int)$row['pid'] : 0);
        $event->setIdentifier($identifier);
    }

    #[AsEventListener('webcon-templates/form-guard', after: 'form-framework/modify-data-structure')]
    public function filterDefinitions(AfterFlexFormDataStructureParsedEvent $event): void
    {
        $identifier = $event->getIdentifier();
        if (!isset($identifier[self::IDENTIFIER_KEY], $identifier['ext-form-persistenceIdentifier'])) {
            return;
        }
        $dataStructure = $event->getDataStructure();
        $items = $dataStructure['sheets']['sDEF']['ROOT']['el'][self::FIELD]['config']['items'] ?? null;
        if (!is_array($items)) {
            return;
        }
        $folder = (int)$identifier[self::IDENTIFIER_KEY];
        $selected = (string)$identifier['ext-form-persistenceIdentifier'];
        $values = array_map(static fn (mixed $item): string => is_array($item) && is_scalar($item['value'] ?? null) ? (string)$item['value'] : '', $items);
        $pids = $this->definitionPids(array_values(array_filter($values, MathUtility::canBeInterpretedAsInteger(...))));

        $kept = [];
        foreach ($items as $index => $item) {
            if (self::offers($values[$index] ?? '', $selected, $folder, $pids)) {
                $kept[] = $item;
            }
        }
        $dataStructure['sheets']['sDEF']['ROOT']['el'][self::FIELD]['config']['items'] = $kept;
        $event->setDataStructure($dataStructure);
    }

    /**
     * @param array<int, int> $pids form_definition uid => pid
     */
    public static function offers(string $value, string $selected, int $folder, array $pids): bool
    {
        if ($value === '' || $value === $selected) {
            return true;
        }
        if (MathUtility::canBeInterpretedAsInteger($value)) {
            $pid = $pids[(int)$value] ?? 0;
            if (in_array($pid, ReservedBlocks::formDataUids(), true)) {
                return $pid === $folder;
            }

            return $folder === 0;
        }
        // File definitions: the template YAML is the seed source, never offered; other
        // extensions' definitions belong to the other sites.
        if (str_starts_with($value, 'EXT:webcon_templates/')) {
            return false;
        }

        return $folder === 0;
    }

    private function formFolderOfPage(int $pageId): int
    {
        if ($pageId <= 0) {
            return 0;
        }
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return 0;
        }
        $slug = $site->getSettings()->get('webconTemplates.theme.slug', '');

        return is_string($slug) && $slug !== '' ? (ReservedBlocks::formDataUid($slug) ?? 0) : 0;
    }

    /**
     * @param list<string> $uids
     * @return array<int, int> uid => pid
     */
    private function definitionPids(array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('form_definition');
        $rows = $queryBuilder
            ->select('uid', 'pid')
            ->from('form_definition')
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter(array_map('intval', $uids), Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
        $pids = [];
        foreach ($rows as $row) {
            $pids[(int)$row['uid']] = (int)$row['pid'];
        }

        return $pids;
    }
}
