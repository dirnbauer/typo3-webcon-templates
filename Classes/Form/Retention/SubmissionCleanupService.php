<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Retention;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use Webconsulting\WebconTemplates\Form\Finisher\StoreSubmissionFinisher;
use Webconsulting\WebconTemplates\Form\Model\CleanupResult;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;

/**
 * Deletes stored form submissions for good (Architecture.md §3, retention):
 * every row of webcon_templates_submission in the given storage folders that
 * was created before the cutoff, plus the rows an editor already deleted
 * (soft-deleted personal data has no reason to wait). One service for the
 * scheduler task and `webcon-templates:forms:cleanup`.
 *
 * A plain SQL delete on purpose: the table has no relations, files,
 * translations or workspace versions, so DataHandler would only add a
 * sys_history copy of each deleted row, i.e. keep the personal data that the
 * deletion removes. Idempotent: a second run finds nothing.
 */
#[Autoconfigure(public: true)]
final readonly class SubmissionCleanupService
{
    private const string TABLE = StoreSubmissionFinisher::TABLE;

    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
        private LoggerInterface $logger,
    ) {}

    public function cleanup(StoragePidList $pids, RetentionPeriod $period, bool $dryRun, ?\DateTimeImmutable $now = null): CleanupResult
    {
        $now ??= $this->now();
        $cutoff = $period->cutoff($now);
        $expired = $this->count($pids, $cutoff, false);
        $deletedByEditors = $this->count($pids, $cutoff, true);

        $removed = 0;
        if (!$dryRun && $expired + $deletedByEditors > 0) {
            $queryBuilder = $this->queryBuilder();
            $removed = (int)$queryBuilder
                ->delete(self::TABLE)
                ->where(
                    $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pids->pids, Connection::PARAM_INT_ARRAY)),
                    $queryBuilder->expr()->or(
                        $queryBuilder->expr()->lt('crdate', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), Connection::PARAM_INT)),
                        $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
                    ),
                )
                ->executeStatement();
        }

        $result = new CleanupResult($pids, $period, $cutoff, $expired, $deletedByEditors, $removed, $dryRun);
        $this->logger->info($result->summary(), [
            'pids' => $pids->toString(),
            'cutoff' => $cutoff->getTimestamp(),
            'expired' => $expired,
            'deletedByEditors' => $deletedByEditors,
            'removed' => $removed,
            'dryRun' => $dryRun,
        ]);

        return $result;
    }

    /**
     * Rows created before the cutoff (any state), or younger rows already
     * soft-deleted ($deletedOnly).
     */
    private function count(StoragePidList $pids, \DateTimeImmutable $cutoff, bool $deletedOnly): int
    {
        $queryBuilder = $this->queryBuilder();
        $queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pids->pids, Connection::PARAM_INT_ARRAY)));
        if ($deletedOnly) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->gte('crdate', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
            );
        } else {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->lt('crdate', $queryBuilder->createNamedParameter($cutoff->getTimestamp(), Connection::PARAM_INT)),
            );
        }

        return (int)$queryBuilder->executeQuery()->fetchOne();
    }

    private function queryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        // Deleted rows are part of the purge: no restriction may hide them.
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder;
    }

    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');

        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
